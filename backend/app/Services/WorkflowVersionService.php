<?php

namespace App\Services;

use App\Contracts\WorkflowVersionRepositoryInterface;
use App\Contracts\WorkflowVersionServiceInterface;
use App\Models\AuditLog;
use App\Models\ApprovalRoute;
use App\Models\Department;
use App\Models\LookupValue;
use App\Models\OfficerResponsibilityDefinition;
use App\Models\OfficerWorkAllocation;
use App\Models\RequestFormField;
use App\Models\RequestFormSchemaVersion;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleCondition;
use App\Models\WorkflowVersion;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use App\Support\Workflow\WorkflowConditionOperatorRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WorkflowVersionService implements WorkflowVersionServiceInterface
{
    public function __construct(
        private readonly WorkflowVersionRepositoryInterface $workflowVersionRepository
    ) {}

    public function getVersions(int $workflowId): Collection
    {
        return $this->workflowVersionRepository->getByWorkflow($workflowId);
    }

    public function availableFormSchemaVersions(Workflow $workflow): Collection
    {
        $this->assertFormSchemaPinConfiguration();

        $schemaValidator = app(RequestFormSchemaSubmissionValidator::class);

        return RequestFormSchemaVersion::query()
            ->where('status', RequestFormSchemaVersion::STATUS_PUBLISHED)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->whereHas('schema', fn ($query) => $query->where(
                'request_type_id',
                $workflow->request_type_id
            ))
            ->with('schema', 'fields.options')
            ->orderByDesc('version_number')
            ->get()
            ->filter(fn (RequestFormSchemaVersion $version): bool => $schemaValidator
                ->isUsable($version))
            ->values();
    }

    public function pinFormSchemaVersion(
        Workflow $workflow,
        WorkflowVersion $version,
        int $schemaVersionId,
        User $actor,
        ?string $ipAddress = null
    ): WorkflowVersion {
        return DB::transaction(function () use (
            $workflow,
            $version,
            $schemaVersionId,
            $actor,
            $ipAddress
        ): WorkflowVersion {
            $this->assertFormSchemaPinConfiguration();

            if (! Schema::hasTable('workflow_instances')) {
                throw ValidationException::withMessages([
                    'version' => 'Workflow usage cannot be checked because workflow instance records are unavailable; the schema pin was not changed.',
                ]);
            }

            $lockedWorkflow = Workflow::query()
                ->lockForUpdate()
                ->findOrFail($workflow->id);
            $lockedVersion = WorkflowVersion::query()
                ->where('workflow_id', $lockedWorkflow->id)
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedVersion->status_id !== (int) $this->findVersionStatus('DRAFT')->id) {
                throw ValidationException::withMessages([
                    'version' => 'The Form Schema Version pin cannot be changed after this Workflow Version is published.',
                ]);
            }

            if ($lockedVersion->instances()->exists()) {
                throw ValidationException::withMessages([
                    'version' => 'The Form Schema Version pin cannot be changed because this Workflow Version has already been used by a submitted request.',
                ]);
            }

            $schemaVersion = RequestFormSchemaVersion::query()
                ->with('schema', 'fields.options')
                ->find($schemaVersionId);

            if (! $schemaVersion) {
                throw ValidationException::withMessages([
                    'request_form_schema_version_id' => 'Choose an existing Published Form Schema Version.',
                ]);
            }

            if (
                $schemaVersion->status !== RequestFormSchemaVersion::STATUS_PUBLISHED
                || ! $schemaVersion->published_at
                || $schemaVersion->published_at->isFuture()
            ) {
                throw ValidationException::withMessages([
                    'request_form_schema_version_id' => 'The selected Form Schema Version must be Published and effective now.',
                ]);
            }

            if (
                (int) $schemaVersion->schema?->request_type_id
                !== (int) $lockedWorkflow->request_type_id
            ) {
                throw ValidationException::withMessages([
                    'request_form_schema_version_id' => 'The selected Form Schema Version belongs to a different Request Type than this Workflow.',
                ]);
            }

            if (! app(RequestFormSchemaSubmissionValidator::class)->isUsable($schemaVersion)) {
                throw ValidationException::withMessages([
                    'request_form_schema_version_id' => 'The selected Published Form Schema Version has invalid configuration or no usable input fields.',
                ]);
            }

            $previousSchemaVersionId = $lockedVersion->request_form_schema_version_id;
            if ((int) $previousSchemaVersionId === $schemaVersionId) {
                return $lockedVersion->fresh([
                    'status',
                    'requestFormSchemaVersion.schema',
                ]);
            }

            $lockedVersion->request_form_schema_version_id = $schemaVersion->id;
            $lockedVersion->save();

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'UPDATE',
                'module' => 'Workflow Version Management',
                'description' => sprintf(
                    'Pinned Form Schema Version %d to workflow version %d for workflow %s (previous pin: %s).',
                    $schemaVersion->version_number,
                    $lockedVersion->version_number,
                    $lockedWorkflow->workflow_name,
                    $previousSchemaVersionId === null ? 'none' : (string) $previousSchemaVersionId
                ),
                'target_type' => WorkflowVersion::class,
                'target_id' => $lockedVersion->id,
                'ip_address' => $ipAddress,
            ]);

            return $lockedVersion->fresh([
                'status',
                'requestFormSchemaVersion.schema',
            ]);
        });
    }

    public function createVersion(
        Workflow $workflow,
        User $actor,
        ?string $ipAddress = null
    ): WorkflowVersion {
        return DB::transaction(function () use ($workflow, $actor, $ipAddress) {
            $workflow = Workflow::query()
                ->lockForUpdate()
                ->findOrFail($workflow->id);

            if ($workflow->status?->value_code === 'ARCHIVED') {
                throw ValidationException::withMessages([
                    'workflow' => 'A new version cannot be created for an archived workflow.',
                ]);
            }

            $draftStatus = LookupValue::query()
                ->whereHas('category', function ($query) {
                    $query->where('category_code', 'WORKFLOW_VERSION_STATUS');
                })
                ->where('value_code', 'DRAFT')
                ->where('is_active', true)
                ->firstOrFail();

            $publishedStatusId = LookupValue::query()
                ->whereHas('category', function ($query) {
                    $query->where('category_code', 'WORKFLOW_VERSION_STATUS');
                })
                ->where('value_code', 'PUBLISHED')
                ->where('is_active', true)
                ->value('id');

            $sourceRelations = [
                'steps',
                'rules.conditions',
            ];
            if (Schema::hasTable('approval_routes')) {
                $sourceRelations[] = 'approvalRoutes';
            }
            if (Schema::hasTable('workflow_condition_groups')) {
                $sourceRelations[] = 'rules.conditionGroups.conditions';
            }

            $sourceVersion = $publishedStatusId
                ? WorkflowVersion::query()
                    ->where('workflow_id', $workflow->id)
                    ->where('status_id', $publishedStatusId)
                    ->with($sourceRelations)
                    ->orderByDesc('version_number')
                    ->lockForUpdate()
                    ->first()
                : null;

            if (
                $sourceVersion
                && $sourceVersion->rules->isNotEmpty()
                && ! Schema::hasIndex(
                    'workflow_rules',
                    ['workflow_rule_set_id', 'workflow_version_id', 'priority'],
                    'unique'
                )
            ) {
                throw ValidationException::withMessages([
                    'version' => 'Workflow rules cannot be copied until version-scoped rule priorities are enabled.',
                ]);
            }

            $nextVersionNumber = ((int) WorkflowVersion::query()
                ->where('workflow_id', $workflow->id)
                ->max('version_number')) + 1;

            $versionData = [
                'version_number' => $nextVersionNumber,
                'status_id' => $draftStatus->id,
                'created_by' => $actor->id,
            ];

            if (Schema::hasColumn('workflow_versions', 'source_workflow_version_id')) {
                $versionData['source_workflow_version_id'] = $sourceVersion?->id;
            }

            $version = $workflow->versions()->create($versionData);

            $schemaConfiguration = [
                Schema::hasTable('request_form_schemas'),
                Schema::hasTable('request_form_schema_versions'),
                Schema::hasTable('request_form_fields'),
                Schema::hasTable('request_form_field_options'),
                Schema::hasColumn('workflow_versions', 'request_form_schema_version_id'),
            ];
            $hasSchemaConfiguration = in_array(true, $schemaConfiguration, true);
            if (
                $hasSchemaConfiguration
                && in_array(false, $schemaConfiguration, true)
            ) {
                throw ValidationException::withMessages([
                    'version' => 'The Form Schema Version configuration is incomplete; a Workflow Version cannot be created until the schema is reconciled.',
                ]);
            }

            if ($hasSchemaConfiguration) {
                $schemaVersions = RequestFormSchemaVersion::query()
                    ->where('status', RequestFormSchemaVersion::STATUS_PUBLISHED)
                    ->whereNotNull('published_at')
                    ->where('published_at', '<=', now())
                    ->whereHas('schema', function ($query) use ($workflow): void {
                        $query->where('request_type_id', $workflow->request_type_id);
                    })
                    ->with('fields.options')
                    ->orderByDesc('version_number')
                    ->get();
                $schemaValidator = app(RequestFormSchemaSubmissionValidator::class);
                $schemaVersion = $schemaVersions->first(
                    fn (RequestFormSchemaVersion $candidate): bool => $schemaValidator
                        ->isUsable($candidate)
                );

                $version->request_form_schema_version_id = $schemaVersion?->id;
                $version->save();
            }

            if ($sourceVersion) {
                $this->copyConfiguration($sourceVersion, $version, $actor);
            }

            if (Schema::hasTable('approval_routes') && $version->approvalRoutes()->doesntExist()) {
                $this->createDefaultRoute($version);
            }

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'CREATE',
                'module' => 'Workflow Version Management',
                'description' => $sourceVersion
                    ? "Created workflow version {$nextVersionNumber} from version {$sourceVersion->version_number} for workflow {$workflow->workflow_name}."
                    : "Created workflow version {$nextVersionNumber} for workflow {$workflow->workflow_name}.",
                'target_type' => WorkflowVersion::class,
                'target_id' => $version->id,
                'ip_address' => $ipAddress,
            ]);

            return $version->load('status', 'creator');
        });
    }

    private function copyConfiguration(
        WorkflowVersion $source,
        WorkflowVersion $target,
        User $actor
    ): void {
        $supportsTargetVersion = Schema::hasColumn(
            'workflow_rules',
            'target_workflow_version_id'
        );
        $supportsEligibilityRole = Schema::hasColumn(
            'workflow_steps',
            'eligibility_role_id'
        );
        $supportsEligibilityDepartment = Schema::hasColumn(
            'workflow_steps',
            'eligibility_department_id'
        );
        $supportsRoutes = Schema::hasTable('approval_routes')
            && Schema::hasColumn('workflow_steps', 'approval_route_id');
        $supportsRouteOrder = Schema::hasColumn('workflow_steps', 'route_step_order');
        $supportsRouteTargets = Schema::hasColumn(
            'workflow_rules',
            'target_approval_route_id'
        );
        $supportsConditionGroups = Schema::hasTable('workflow_condition_groups')
            && Schema::hasColumn('workflow_rule_conditions', 'condition_group_id');
        $supportsConditionFields = Schema::hasColumn(
            'workflow_rule_conditions',
            'request_form_field_id'
        );
        $routeIds = [];

        if ($supportsRoutes) {
            foreach ($source->approvalRoutes->sortBy('id') as $route) {
                $copiedRoute = $target->approvalRoutes()->create([
                    'route_key' => $route->route_key,
                    'route_name' => $route->route_name,
                    'is_default' => $route->is_default,
                    'is_active' => $route->is_active,
                ]);
                $routeIds[(int) $route->id] = (int) $copiedRoute->id;
            }
        }

        if ($supportsRoutes && $routeIds === []) {
            $defaultRoute = $this->createDefaultRoute($target);
            $routeIds[0] = (int) $defaultRoute->id;
        }

        $targetDefaultRoute = $supportsRoutes
            ? $target->approvalRoutes()->where('is_default', true)->first()
            : null;

        foreach ($source->steps->sortBy('step_order') as $step) {
            $stepData = [
                'step_order' => $step->step_order,
                'step_name' => $step->step_name,
                'assignee_type' => $step->assignee_type,
                'assigned_role_id' => $step->assigned_role_id,
                'assigned_user_id' => $step->assigned_user_id,
            ];

            if ($supportsEligibilityRole) {
                $stepData['eligibility_role_id'] = $step->eligibility_role_id;
            }

            if ($supportsEligibilityDepartment) {
                $stepData['eligibility_department_id'] = $step->eligibility_department_id;
            }

            if ($supportsRoutes) {
                $mappedRouteId = $routeIds[(int) $step->approval_route_id]
                    ?? $routeIds[0]
                    ?? $targetDefaultRoute?->id;
                $stepData['approval_route_id'] = $mappedRouteId;
            }

            if ($supportsRouteOrder) {
                $stepData['route_step_order'] = $step->route_step_order
                    ?? $step->step_order;
            }

            $target->steps()->create($stepData);
        }

        foreach ($source->rules->sortBy('priority') as $rule) {
            $ruleData = [
                'workflow_rule_set_id' => $rule->workflow_rule_set_id,
                'rule_name' => $rule->rule_name,
                'priority' => $rule->priority,
                'is_active' => $rule->is_active,
                'created_by' => $actor->id,
            ];

            if ($supportsTargetVersion) {
                $targetVersionId = $rule->target_workflow_version_id;

                if (
                    $targetVersionId !== null
                    && (int) $targetVersionId === (int) $source->id
                ) {
                    $targetVersionId = $target->id;
                }

                $ruleData['target_workflow_version_id'] = $targetVersionId;
            }

            if ($supportsRouteTargets) {
                $ruleData['target_approval_route_id'] = $routeIds[
                    (int) $rule->target_approval_route_id
                ] ?? $targetDefaultRoute?->id;
            }

            $copiedRule = $target->rules()->create($ruleData);

            $groupIds = [];
            if ($supportsConditionGroups) {
                foreach ($rule->conditionGroups->sortBy('group_order') as $group) {
                    $copiedGroup = $copiedRule->conditionGroups()->create([
                        'group_order' => $group->group_order,
                    ]);
                    $groupIds[(int) $group->id] = (int) $copiedGroup->id;
                }

                if ($groupIds === [] && $rule->conditions->isNotEmpty()) {
                    $group = $copiedRule->conditionGroups()->create([
                        'group_order' => 1,
                    ]);
                    $groupIds[0] = (int) $group->id;
                }
            }

            foreach ($rule->conditions->sortBy('condition_order') as $condition) {
                $conditionData = [
                    'condition_order' => $condition->condition_order,
                    'field_key' => $condition->field_key,
                    'operator' => $condition->operator,
                    'condition_value' => $condition->condition_value,
                    'condition_value_to' => $condition->condition_value_to,
                ];
                if (Schema::hasColumn('workflow_rule_conditions', 'condition_values')) {
                    $conditionData['condition_values'] = $condition->condition_values;
                }

                if ($supportsConditionGroups) {
                    $conditionData['condition_group_id'] = $groupIds[
                        (int) $condition->condition_group_id
                    ] ?? $groupIds[0] ?? null;
                }

                if ($supportsConditionFields) {
                    $conditionData['request_form_field_id'] = $this->conditionFieldIdForVersion(
                        $target,
                        $condition->field_key
                    );
                }

                $copiedRule->conditions()->create($conditionData);
            }
        }
    }

    private function conditionFieldIdForVersion(
        WorkflowVersion $version,
        string $fieldKey
    ): ?int {
        if (! $version->request_form_schema_version_id) {
            return null;
        }

        $field = RequestFormField::query()
            ->where('request_form_schema_version_id', $version->request_form_schema_version_id)
            ->where('field_key', $fieldKey)
            ->first();

        if (
            ! $field
            || app(WorkflowConditionOperatorRegistry::class)->typeForField($field) === null
        ) {
            return null;
        }

        return (int) $field->id;
    }

    private function createDefaultRoute(WorkflowVersion $version): ApprovalRoute
    {
        return $version->approvalRoutes()->create([
            'route_key' => 'default',
            'route_name' => 'Default Route',
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    public function publishVersion(
        WorkflowVersion $version,
        User $actor,
        ?string $ipAddress = null
    ): WorkflowVersion {
        return DB::transaction(function () use ($version, $actor, $ipAddress) {
            $candidate = WorkflowVersion::query()->findOrFail($version->id);
            $workflow = Workflow::query()
                ->lockForUpdate()
                ->with('status.category')
                ->findOrFail($candidate->workflow_id);
            $requestType = RequestType::query()
                ->lockForUpdate()
                ->find($workflow->request_type_id);

            if (! $requestType) {
                throw ValidationException::withMessages([
                    'workflow' => 'The Workflow must belong to an existing Request Type.',
                ]);
            }

            $version = WorkflowVersion::query()
                ->where('workflow_id', $workflow->id)
                ->whereKey($candidate->id)
                ->lockForUpdate()
                ->with('status')
                ->firstOrFail();

            $draftStatus = $this->findVersionStatus('DRAFT');

            if ((int) $version->status_id !== (int) $draftStatus->id) {
                throw ValidationException::withMessages([
                    'version' => 'Only draft workflow versions can be published.',
                ]);
            }

            if (
                $workflow->status?->category?->category_code !== 'WORKFLOW_STATUS'
                || ! in_array(
                    $workflow->status->value_code,
                    ['DRAFT', 'ACTIVE', 'INACTIVE'],
                    true
                )
            ) {
                throw ValidationException::withMessages([
                    'workflow' => 'The Workflow status is invalid or archived.',
                ]);
            }

            $publishedStatus = $this->findVersionStatus('PUBLISHED');
            $supersededStatus = $this->findVersionStatus('SUPERSEDED');

            $previouslyPublished = WorkflowVersion::query()
                ->where('workflow_id', $workflow->id)
                ->where('status_id', $publishedStatus->id)
                ->lockForUpdate()
                ->get();

            $this->validatePublishReadiness($workflow, $version, $requestType);
            $ruleSets = $this->lockRuleSetsForRequestType((int) $requestType->id);
            if ($ruleSets->count() !== 1 || ! (bool) $ruleSets->first()->is_active) {
                throw ValidationException::withMessages([
                    'version' => 'An active Workflow Rule Set is required for this Request Type before publishing.',
                ]);
            }
            $this->assertNoOtherPublishedWorkflow(
                $workflow,
                (int) $requestType->id,
                (int) $publishedStatus->id
            );
            $activePublications = $this->lockActivePublications(
                $workflow,
                $previouslyPublished
            );
            $this->validateDefaultVersionPointers($workflow, $ruleSets);

            $publishedAt = now();

            foreach ($previouslyPublished as $previousVersion) {
                $updates = ['status_id' => $supersededStatus->id];

                if (Schema::hasColumn('workflow_versions', 'configuration_locked_at')) {
                    $updates['configuration_locked_at'] = $publishedAt;
                }

                $previousVersion->forceFill($updates)->save();
            }

            $versionUpdates = [
                'status_id' => $publishedStatus->id,
                'activated_at' => $publishedAt,
            ];

            if (Schema::hasColumn('workflow_versions', 'published_by')) {
                $versionUpdates['published_by'] = $actor->id;
            }

            if (Schema::hasColumn('workflow_versions', 'configuration_locked_at')) {
                $versionUpdates['configuration_locked_at'] = $publishedAt;
            }

            $version->forceFill($versionUpdates)->save();

            if (
                Schema::hasTable('workflow_rule_sets')
                && Schema::hasColumn('workflow_rule_sets', 'request_type_id')
                && Schema::hasColumn('workflow_rule_sets', 'default_workflow_version_id')
            ) {
                DB::table('workflow_rule_sets')
                    ->where('request_type_id', $requestType->id)
                    ->update(['default_workflow_version_id' => $version->id]);
            }

            $this->recordPublication(
                $workflow,
                $version,
                $actor,
                $publishedAt,
                $activePublications
            );

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'PUBLISH',
                'module' => 'Workflow Version Management',
                'description' => "Published workflow version {$version->version_number} for workflow {$workflow->workflow_name}.",
                'target_type' => WorkflowVersion::class,
                'target_id' => $version->id,
                'ip_address' => $ipAddress,
            ]);

            return $version->fresh(['status', 'creator', 'workflow']);
        });
    }

    private function findVersionStatus(string $statusCode): LookupValue
    {
        $status = LookupValue::query()
            ->whereHas('category', function ($query) {
                $query->where('category_code', 'WORKFLOW_VERSION_STATUS');
            })
            ->where('value_code', $statusCode)
            ->where('is_active', true)
            ->first();

        if (! $status) {
            throw ValidationException::withMessages([
                'version' => "The active {$statusCode} workflow version status is not configured.",
            ]);
        }

        return $status;
    }

    private function assertFormSchemaPinConfiguration(): void
    {
        $schemaConfiguration = [
            Schema::hasTable('request_form_schemas'),
            Schema::hasTable('request_form_schema_versions'),
            Schema::hasTable('request_form_fields'),
            Schema::hasTable('request_form_field_options'),
            Schema::hasColumn('workflow_versions', 'request_form_schema_version_id'),
        ];

        if (in_array(false, $schemaConfiguration, true)) {
            throw ValidationException::withMessages([
                'version' => 'Form Schema Version pinning is unavailable because its required database schema is incomplete.',
            ]);
        }
    }

    public function preflightPublishReadiness(
        Workflow $workflow,
        WorkflowVersion $version,
        RequestType $requestType
    ): array {
        try {
            $this->validatePublishReadiness($workflow, $version, $requestType, false);
        } catch (ValidationException $exception) {
            return collect($exception->errors())->flatten()->all();
        }

        return [];
    }

    private function validatePublishReadiness(
        Workflow $workflow,
        WorkflowVersion $version,
        RequestType $requestType,
        bool $lockRows = true
    ): void {
        if ((int) $workflow->request_type_id !== (int) $requestType->id) {
            throw ValidationException::withMessages([
                'workflow' => 'The Workflow and Request Type do not match.',
            ]);
        }

        $schemaConfiguration = [
            Schema::hasTable('request_form_schemas'),
            Schema::hasTable('request_form_schema_versions'),
            Schema::hasTable('request_form_fields'),
            Schema::hasTable('request_form_field_options'),
            Schema::hasColumn('workflow_versions', 'request_form_schema_version_id'),
        ];
        $hasSchemaConfiguration = in_array(true, $schemaConfiguration, true);

        if (
            $hasSchemaConfiguration
            && in_array(false, $schemaConfiguration, true)
        ) {
            throw ValidationException::withMessages([
                'version' => 'The Form Schema Version configuration is incomplete; publishing is blocked until the schema is reconciled.',
            ]);
        }

        if ($hasSchemaConfiguration) {
            if (! $version->request_form_schema_version_id) {
                throw ValidationException::withMessages([
                    'version' => 'No Form Schema Version is pinned to this Workflow Version. Select a Published Form Schema Version before publishing.',
                ]);
            }

            $schemaVersion = RequestFormSchemaVersion::query()
                ->with('schema', 'fields.options')
                ->find($version->request_form_schema_version_id);

            if (! $schemaVersion) {
                throw ValidationException::withMessages([
                    'version' => 'The pinned Form Schema Version no longer exists. Select an available Published Form Schema Version before publishing.',
                ]);
            }

            if (
                $schemaVersion->status !== RequestFormSchemaVersion::STATUS_PUBLISHED
                || ! $schemaVersion->published_at
                || $schemaVersion->published_at->isFuture()
            ) {
                throw ValidationException::withMessages([
                    'version' => 'The pinned Form Schema Version is not currently Published. Select a Published Form Schema Version before publishing.',
                ]);
            }

            if (
                (int) $schemaVersion->schema?->request_type_id
                !== (int) $requestType->id
            ) {
                throw ValidationException::withMessages([
                    'version' => 'The pinned Form Schema Version belongs to a different Request Type than this Workflow.',
                ]);
            }

            if (! app(RequestFormSchemaSubmissionValidator::class)->isUsable($schemaVersion)) {
                throw ValidationException::withMessages([
                    'version' => 'The pinned Published Form Schema Version has invalid configuration or no usable input fields.',
                ]);
            }
        }

        $routeConfiguration = [
            Schema::hasTable('approval_routes'),
            Schema::hasTable('workflow_condition_groups'),
            Schema::hasColumn('workflow_steps', 'approval_route_id'),
            Schema::hasColumn('workflow_steps', 'route_step_order'),
            Schema::hasColumn('workflow_rules', 'target_approval_route_id'),
            Schema::hasColumn('workflow_rule_conditions', 'condition_group_id'),
            Schema::hasColumn('workflow_rule_conditions', 'request_form_field_id'),
        ];
        $hasRouteConfiguration = Schema::hasTable('approval_routes')
            || Schema::hasTable('workflow_condition_groups')
            || Schema::hasColumn('workflow_rules', 'target_approval_route_id')
            || Schema::hasColumn('workflow_rule_conditions', 'condition_group_id')
            || Schema::hasColumn('workflow_rule_conditions', 'request_form_field_id');

        if (
            $hasRouteConfiguration
            && in_array(false, $routeConfiguration, true)
        ) {
            throw ValidationException::withMessages([
                'version' => 'The Approval Route configuration is incomplete; publishing is blocked until the schema is reconciled.',
            ]);
        }

        $routes = collect();
        if ($hasRouteConfiguration) {
            $routeQuery = $version->approvalRoutes()->orderBy('id');
            if ($lockRows) {
                $routeQuery->lockForUpdate();
            }
            $routes = $routeQuery->get();
            $routeKeys = [];
            foreach ($routes as $route) {
                $routeKey = (string) $route->route_key;
                $normalizedRouteKey = mb_strtolower($routeKey);
                if (
                    trim($routeKey) === ''
                    || mb_strlen($routeKey) > 80
                    || trim((string) $route->route_name) === ''
                    || mb_strlen(trim((string) $route->route_name)) > 150
                    || isset($routeKeys[$normalizedRouteKey])
                ) {
                    throw ValidationException::withMessages([
                        'version' => 'Approval Route identities and names must be valid and unique within the Workflow Version.',
                    ]);
                }

                $routeKeys[$normalizedRouteKey] = true;
            }

            $defaults = $routes->where('is_default', true);
            if (
                $routes->isEmpty()
                || $defaults->count() !== 1
                || ! $defaults->first()->is_active
            ) {
                throw ValidationException::withMessages([
                    'version' => 'Exactly one active default Approval Route is required before publishing.',
                ]);
            }

            $routeIds = $routes->pluck('id')->all();
            if (
                DB::table('workflow_steps')
                    ->whereIn('approval_route_id', $routeIds)
                    ->where('workflow_version_id', '!=', $version->id)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'version' => 'An Approval Route is referenced by a Workflow Step from another Workflow Version.',
                ]);
            }

            foreach ($routes->where('is_active', true) as $route) {
                $routeStepQuery = $version->steps()
                    ->where('approval_route_id', $route->id)
                    ->orderBy('route_step_order');
                if ($lockRows) {
                    $routeStepQuery->lockForUpdate();
                }
                $routeSteps = $routeStepQuery->get();
                if ($routeSteps->isEmpty()) {
                    throw ValidationException::withMessages([
                        'version' => "Active Approval Route [{$route->route_name}] must contain at least one Workflow Step.",
                    ]);
                }
                foreach ($routeSteps as $index => $routeStep) {
                    if ((int) $routeStep->route_step_order !== $index + 1) {
                        throw ValidationException::withMessages([
                            'version' => "Steps for Approval Route [{$route->route_name}] must be ordered continuously from 1.",
                        ]);
                    }
                }
            }
        }

        $stepQuery = $version->steps()->orderBy('step_order');
        if ($lockRows) {
            $stepQuery->lockForUpdate();
        }
        $steps = $stepQuery->get();

        if ($steps->isEmpty()) {
            throw ValidationException::withMessages([
                'version' => 'At least one usable approval step is required before publishing.',
            ]);
        }

        foreach ($steps as $index => $step) {
            if (
                (int) $step->step_order !== $index + 1
                || trim((string) $step->step_name) === ''
                || mb_strlen(trim((string) $step->step_name)) > 150
            ) {
                throw ValidationException::withMessages([
                    'version' => 'Approval steps must have a name and a continuous order starting at 1.',
                ]);
            }

            if (
                Schema::hasTable('approval_routes')
                && Schema::hasColumn('workflow_steps', 'approval_route_id')
                && (
                    $step->approval_route_id === null
                    || ! $version->approvalRoutes()
                        ->whereKey($step->approval_route_id)
                        ->exists()
                )
            ) {
                throw ValidationException::withMessages([
                    'version' => "Approval step {$step->step_order} must belong to a route in this Workflow Version.",
                ]);
            }

            $hasRole = $step->assigned_role_id !== null
                && Role::query()
                    ->when(
                        Schema::hasColumn('roles', 'is_active'),
                        fn ($query) => $query->where('is_active', true)
                    )
                    ->whereKey($step->assigned_role_id)
                    ->exists();
            $hasUser = $step->assigned_user_id !== null
                && User::query()->whereKey($step->assigned_user_id)->exists();

            if (
                ($step->assignee_type === 'ROLE'
                    && (! $hasRole || $step->assigned_user_id !== null))
                || ($step->assignee_type === 'USER'
                    && (! $hasUser || $step->assigned_role_id !== null))
                || ! in_array($step->assignee_type, ['ROLE', 'USER'], true)
            ) {
                throw ValidationException::withMessages([
                    'version' => "Approval step {$step->step_order} has an invalid assignee configuration.",
                ]);
            }

            if ($step->assignee_type === 'USER') {
                $eligibilityRole = $step->eligibility_role_id === null
                    ? null
                    : Role::query()
                        ->where('is_active', true)
                        ->find($step->eligibility_role_id);
                $eligibilityDepartment = $step->eligibility_department_id === null
                    ? null
                    : Department::query()
                        ->where('is_active', true)
                        ->find($step->eligibility_department_id);

                if (
                    ! $eligibilityRole
                    || ! $eligibilityDepartment
                    || ! app(WorkflowStepAssigneeEligibility::class)
                        ->eligibleUsersQuery($eligibilityRole, $eligibilityDepartment)
                        ->whereKey($step->assigned_user_id)
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'version' => "Direct-user approval step {$step->step_order} must have an active assignee and saved role and department eligibility restrictions.",
                    ]);
                }
            }
        }

        $ruleRelations = ['ruleSet', 'conditions'];
        if (Schema::hasColumn('workflow_rule_conditions', 'request_form_field_id')) {
            $ruleRelations[] = 'conditions.requestFormField.options';
        }
        if (Schema::hasTable('workflow_condition_groups')) {
            $ruleRelations[] = 'conditionGroups.conditions';
            if (Schema::hasColumn('workflow_rule_conditions', 'request_form_field_id')) {
                $ruleRelations[] = 'conditionGroups.conditions.requestFormField.options';
            }
        }
        if ($hasRouteConfiguration) {
            $ruleRelations[] = 'targetApprovalRoute';
        }

        $ruleQuery = WorkflowRule::query()
            ->where('workflow_version_id', $version->id)
            ->with($ruleRelations)
            ->orderBy('priority');
        if ($lockRows) {
            $ruleQuery->lockForUpdate();
        }
        $rules = $ruleQuery->get();
        $usedPriorities = [];
        $fieldRegistry = new WorkflowConditionFieldRegistry;

        foreach ($rules as $rule) {
            if (
                ! $rule->ruleSet
                || (int) $rule->ruleSet->request_type_id !== (int) $requestType->id
                || trim((string) $rule->rule_name) === ''
                || (int) $rule->priority < 1
            ) {
                throw ValidationException::withMessages([
                    'version' => 'Every workflow rule must have a name, positive priority, and a Rule Set for this Request Type.',
                ]);
            }

            $priorityKey = $rule->workflow_rule_set_id.':'.$rule->priority;

            if (isset($usedPriorities[$priorityKey])) {
                throw ValidationException::withMessages([
                    'version' => 'Workflow rule priorities must be unique within this version and Rule Set.',
                ]);
            }

            $usedPriorities[$priorityKey] = true;

            if (! $rule->is_active) {
                continue;
            }

            if (
                $hasRouteConfiguration
                && (
                    ! $rule->targetApprovalRoute
                    || (int) $rule->targetApprovalRoute->workflow_version_id !== (int) $version->id
                    || ! $rule->targetApprovalRoute->is_active
                )
            ) {
                throw ValidationException::withMessages([
                    'version' => "Active rule [{$rule->rule_name}] must target an active Approval Route in this Workflow Version.",
                ]);
            }

            $groups = $hasRouteConfiguration
                ? $rule->conditionGroups
                : collect();
            if ($hasRouteConfiguration) {
                if ($groups->isEmpty()) {
                    throw ValidationException::withMessages([
                        'version' => "Active rule [{$rule->rule_name}] must have at least one Condition Group.",
                    ]);
                }

                foreach ($groups->values() as $index => $group) {
                    if (
                        (int) $group->workflow_rule_id !== (int) $rule->id
                        || (int) $group->group_order !== $index + 1
                        || $group->conditions->isEmpty()
                    ) {
                        throw ValidationException::withMessages([
                            'version' => "Condition Groups in active rule [{$rule->rule_name}] must belong to that rule, contain conditions, and use continuous ordering from 1.",
                        ]);
                    }

                    foreach ($group->conditions as $condition) {
                        if (
                            (int) $condition->workflow_rule_id !== (int) $rule->id
                            || (int) $condition->condition_group_id !== (int) $group->id
                        ) {
                            throw ValidationException::withMessages([
                                'version' => "Active rule [{$rule->rule_name}] contains a condition linked to another rule or group.",
                            ]);
                        }
                    }
                }

                $groupConditionIds = $groups
                    ->flatMap(fn ($group) => $group->conditions)
                    ->pluck('id')
                    ->sort()
                    ->values()
                    ->all();
                $ruleConditionIds = $rule->conditions
                    ->pluck('id')
                    ->sort()
                    ->values()
                    ->all();
                if ($groupConditionIds !== $ruleConditionIds) {
                    throw ValidationException::withMessages([
                        'version' => "Every condition in active rule [{$rule->rule_name}] must belong to one of its Condition Groups.",
                    ]);
                }
                $conditions = $groups->flatMap(fn ($group) => $group->conditions);
            } else {
                $conditions = $rule->conditions;
            }

            if ($conditions->isEmpty()) {
                throw ValidationException::withMessages([
                    'version' => "Active rule [{$rule->rule_name}] must have at least one condition group.",
                ]);
            }

            $orderedConditions = $rule->conditions
                ->sortBy('condition_order')
                ->values();
            foreach ($orderedConditions as $index => $condition) {
                if ((int) $condition->condition_order !== $index + 1) {
                    throw ValidationException::withMessages([
                        'version' => "Conditions in active rule [{$rule->rule_name}] must use continuous ordering from 1.",
                    ]);
                }
            }

            foreach ($conditions as $condition) {
                if (! $this->isValidRuleCondition($condition, $version, $requestType->type_name, $fieldRegistry)) {
                    throw ValidationException::withMessages([
                        'version' => "Active rule [{$rule->rule_name}] contains an invalid condition.",
                    ]);
                }
            }
        }

        if (
            $requestType->type_name === 'Leave Request'
            && $rules->flatMap(fn (WorkflowRule $rule) => $rule->conditions)
                ->contains(fn (WorkflowRuleCondition $condition): bool =>
                    $condition->field_key === 'requester_role')
        ) {
            $this->validateLeaveRequesterRoleRoutes($version, $rules);
        }
    }

    private function validateLeaveRequesterRoleRoutes(
        WorkflowVersion $version,
        Collection $rules
    ): void {
        $activeRules = $rules->where('is_active', true)->values();
        if ($activeRules->count() !== 6) {
            throw ValidationException::withMessages([
                'version' => 'Role-based Leave routing requires exactly six active, disjoint approval rules.',
            ]);
        }

        $rulesByRole = [];
        foreach ($activeRules as $rule) {
            $groups = $rule->conditionGroups;
            if ($groups->count() !== 1 || (int) $groups->first()->group_order !== 1) {
                throw ValidationException::withMessages([
                    'version' => 'Each Leave routing rule must use one condition group so role and duration conditions cannot overlap through OR groups.',
                ]);
            }

            $conditions = $groups->first()->conditions;
            $roleConditions = $conditions->where('field_key', 'requester_role')->values();
            if (
                $roleConditions->count() !== 1
                || $roleConditions->first()->request_form_field_id !== null
            ) {
                throw ValidationException::withMessages([
                    'version' => "Active Leave rule [{$rule->rule_name}] must have exactly one Requester Role condition.",
                ]);
            }

            $roleName = (string) $roleConditions->first()->condition_value;
            if (
                ! in_array($roleName, [
                    'Employee/Requester',
                    'Department Manager',
                    'HR Officer',
                    'Finance Officer',
                    'IT Officer',
                ], true)
            ) {
                throw ValidationException::withMessages([
                    'version' => 'Leave routing must have one mutually exclusive rule for each supported requester role.',
                ]);
            }

            $expectedConditions = $roleName === 'Employee/Requester' ? 2 : 1;
            if ($conditions->count() !== $expectedConditions) {
                throw ValidationException::withMessages([
                    'version' => "Active Leave rule [{$rule->rule_name}] contains unexpected conditions that could overlap another route.",
                ]);
            }

            $durationCondition = null;
            if ($roleName === 'Employee/Requester') {
                $durationConditions = $conditions
                    ->where('field_key', 'duration_days')
                    ->values();
                if ($durationConditions->count() !== 1) {
                    throw ValidationException::withMessages([
                        'version' => 'Employee Leave routes must be separated by exactly one computed calendar-day duration condition.',
                    ]);
                }
                $durationCondition = $durationConditions->first();
                $durationField = $durationCondition->requestFormField;
                $validShortDuration = $durationCondition->operator === 'BETWEEN'
                    && (string) $durationCondition->condition_value === '1'
                    && (string) $durationCondition->condition_value_to === '3';
                $validLongDuration = $durationCondition->operator === 'GREATER_THAN'
                    && (string) $durationCondition->condition_value === '3'
                    && ($durationCondition->condition_value_to === null
                        || $durationCondition->condition_value_to === '');
                if (
                    ! $durationField
                    || $durationField->source !== 'COMPUTED'
                    || $durationField->calculator_key !== 'date_duration_days'
                    || (! $validShortDuration && ! $validLongDuration)
                ) {
                    throw ValidationException::withMessages([
                        'version' => 'Employee Leave duration routes must be inclusive 1–3 days and greater than 3 days.',
                    ]);
                }
            }

            $ruleKey = $roleName === 'Employee/Requester'
                ? 'Employee/Requester/'.$durationCondition->operator
                : $roleName;
            if (isset($rulesByRole[$ruleKey])) {
                throw ValidationException::withMessages([
                    'version' => 'Leave routing must have exactly one mutually exclusive rule for each requester role and employee duration band.',
                ]);
            }

            $route = $rule->targetApprovalRoute;
            if (! $route || $route->is_default) {
                throw ValidationException::withMessages([
                    'version' => "Active Leave rule [{$rule->rule_name}] must target its own custom Approval Route.",
                ]);
            }

            $expectedRoles = match ($roleName) {
                'Employee/Requester' => $validShortDuration
                    ? ['Department Manager']
                    : ['Department Manager', 'HR Officer'],
                'Department Manager', 'HR Officer', 'Finance Officer', 'IT Officer' => ['Final Approver'],
            };
            $steps = DB::table('workflow_steps as steps')
                ->leftJoin('roles as assigned_roles', 'assigned_roles.id', '=', 'steps.assigned_role_id')
                ->where('steps.workflow_version_id', $version->id)
                ->where('steps.approval_route_id', $route->id)
                ->orderBy('steps.route_step_order')
                ->get([
                    'steps.assignee_type',
                    'steps.officer_responsibility_id',
                    'assigned_roles.role_name',
                ]);
            if (
                $steps->pluck('role_name')->all() !== $expectedRoles
                || $steps->contains(fn ($step): bool => $step->assignee_type !== 'ROLE')
            ) {
                throw ValidationException::withMessages([
                    'version' => "Custom Leave route [{$route->route_name}] must contain exactly: ".implode(' → ', $expectedRoles).'.',
                ]);
            }

            if (in_array('HR Officer', $expectedRoles, true)) {
                $hrStep = $steps->last();
                $hrRoleId = Role::query()
                    ->where('role_name', 'HR Officer')
                    ->value('id');
                $responsibilityId = $hrStep->officer_responsibility_id;
                $responsibility = $responsibilityId === null
                    ? null
                    : OfficerResponsibilityDefinition::query()
                        ->whereKey($responsibilityId)
                        ->where('code', 'HR_LEAVE')
                        ->where('officer_role_id', $hrRoleId)
                        ->where('is_active', true)
                        ->whereHas('requestTypes', fn ($query) => $query
                            ->whereKey($version->workflow->request_type_id)
                            ->where('type_name', 'Leave Request')
                            ->where('is_active', true))
                        ->first();
                if (! $responsibility) {
                    throw ValidationException::withMessages([
                        'version' => 'The Employee Long Leave route must use an active HR Officer responsibility scoped to Leave Request.',
                    ]);
                }

                $hrRole = Role::query()
                    ->whereKey($hrRoleId)
                    ->where('is_active', true)
                    ->first();
                $hrDepartments = Department::query()
                    ->where('department_name', 'Human Resources')
                    ->where('officer_role_id', $hrRoleId)
                    ->where('is_active', true)
                    ->get();
                $activeStatusId = DB::table('lookup_values')
                    ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
                    ->where('lookup_categories.category_code', 'MANAGER_ASSIGNMENT_STATUS')
                    ->where('lookup_categories.is_active', true)
                    ->where('lookup_values.value_code', 'ACTIVE')
                    ->where('lookup_values.is_active', true)
                    ->value('lookup_values.id');
                $allocationDepartment = $hrDepartments->count() === 1
                    ? $hrDepartments->first()
                    : null;
                $primaryAllocations = $activeStatusId === null || ! $allocationDepartment
                    ? collect()
                    : OfficerWorkAllocation::query()
                        ->where('responsibility_id', $responsibility->id)
                        ->where('officer_role_id', $hrRoleId)
                        ->where('designation', 'PRIMARY')
                        ->where('status_id', $activeStatusId)
                        ->whereNull('revoked_at')
                        ->where('effective_start_at', '<=', now())
                        ->where(function ($query): void {
                            $query->whereNull('effective_end_at')
                                ->orWhere('effective_end_at', '>', now());
                        })
                        ->whereHas('scopes', fn ($query) => $query
                            ->where('department_id', $allocationDepartment->id)
                            ->where('request_type_id', $version->workflow->request_type_id))
                        ->with([
                            'responsibility.requestTypes',
                            'officer.accountStatus.category',
                            'scopes.department',
                            'scopes.requestType',
                        ])
                        ->get();
                $validPrimaryAllocation = $primaryAllocations->count() === 1
                    && $hrRole !== null
                    && app(OfficerActingAuthorityResolver::class)
                        ->allocationScopeDepartmentIdForRequest(
                            $primaryAllocations->first(),
                            $hrRole,
                            (int) $responsibility->id,
                            (int) $allocationDepartment->id,
                            (int) $version->workflow->request_type_id
                        ) === (int) $allocationDepartment->id;
                if (! $validPrimaryAllocation) {
                    throw ValidationException::withMessages([
                        'version' => 'The HR Leave responsibility must have exactly one valid active Primary allocation in the active Human Resources department before publishing.',
                    ]);
                }
            }

            $rulesByRole[$ruleKey] = [
                'route_id' => (int) $route->id,
                'duration_type' => $durationCondition?->operator,
            ];
        }

        $requiredRuleKeys = [
            'Employee/Requester/BETWEEN',
            'Employee/Requester/GREATER_THAN',
            'Department Manager',
            'HR Officer',
            'Finance Officer',
            'IT Officer',
        ];
        if (
            array_diff($requiredRuleKeys, array_keys($rulesByRole)) !== []
            || collect($rulesByRole)->pluck('route_id')->unique()->count() !== 6
        ) {
            throw ValidationException::withMessages([
                'version' => 'Role-based Leave routing must cover every requester role and employee duration band with distinct custom routes.',
            ]);
        }

    }

    private function isValidRuleCondition(
        WorkflowRuleCondition $condition,
        WorkflowVersion $version,
        string $requestTypeName,
        WorkflowConditionFieldRegistry $fieldRegistry
    ): bool {
        if (
            $requestTypeName === 'Leave Request'
            && $condition->field_key === 'requester_role'
            && $condition->request_form_field_id === null
        ) {
            return $condition->operator === 'EQUALS'
                && in_array(
                    (string) $condition->condition_value,
                    [
                        'Employee/Requester',
                        'Department Manager',
                        'HR Officer',
                        'Finance Officer',
                        'IT Officer',
                    ],
                    true
                )
                && ($condition->condition_value_to === null || $condition->condition_value_to === '')
                && ($condition->condition_values === null || $condition->condition_values === []);
        }

        if ($version->request_form_schema_version_id !== null) {
            $field = $condition->requestFormField;
            if (
                ! $field
                || (int) $field->request_form_schema_version_id
                    !== (int) $version->request_form_schema_version_id
                || $field->field_key !== $condition->field_key
            ) {
                return false;
            }

            try {
                if ($condition->operator !== strtoupper((string) $condition->operator)) {
                    return false;
                }

                app(WorkflowConditionDefinitionValidator::class)->validate($field, [
                    'operator' => $condition->operator,
                    'condition_value' => $condition->condition_value,
                    'condition_value_to' => $condition->condition_value_to,
                    'condition_values' => $condition->condition_values,
                ]);

                return true;
            } catch (ValidationException) {
                return false;
            }
        }

        $field = $fieldRegistry->getField($requestTypeName, $condition->field_key);

        if (! $field) {
            return false;
        }

        if ($condition->operator !== strtoupper((string) $condition->operator)) {
            return false;
        }

        try {
            app(WorkflowConditionDefinitionValidator::class)->validateLegacy(
                $field['type'],
                [
                    'operator' => $condition->operator,
                    'condition_value' => $condition->condition_value,
                    'condition_value_to' => $condition->condition_value_to,
                    'condition_values' => $condition->condition_values,
                ]
            );

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    private function lockRuleSetsForRequestType(int $requestTypeId): Collection
    {
        if (
            ! Schema::hasTable('workflow_rule_sets')
            || ! Schema::hasColumn('workflow_rule_sets', 'request_type_id')
            || ! Schema::hasColumn('workflow_rule_sets', 'default_workflow_version_id')
            || ! Schema::hasColumn('workflow_rule_sets', 'is_active')
        ) {
            return collect();
        }

        return DB::table('workflow_rule_sets')
            ->where('request_type_id', $requestTypeId)
            ->lockForUpdate()
            ->get();
    }

    private function validateDefaultVersionPointers(
        Workflow $workflow,
        Collection $ruleSets
    ): void {
        foreach ($ruleSets as $ruleSet) {
            if ($ruleSet->default_workflow_version_id === null) {
                continue;
            }

            $defaultVersion = WorkflowVersion::query()
                ->lockForUpdate()
                ->find($ruleSet->default_workflow_version_id);

            if (
                ! $defaultVersion
                || (int) $defaultVersion->workflow_id !== (int) $workflow->id
            ) {
                throw ValidationException::withMessages([
                    'version' => 'The Request Type default points to another Workflow; publishing would change that Workflow routing.',
                ]);
            }
        }
    }

    private function assertNoOtherPublishedWorkflow(
        Workflow $workflow,
        int $requestTypeId,
        int $publishedStatusId
    ): void {
        $otherPublished = WorkflowVersion::query()
            ->where('status_id', $publishedStatusId)
            ->where('workflow_id', '!=', $workflow->id)
            ->whereHas('workflow', function ($query) use ($requestTypeId) {
                $query->where('request_type_id', $requestTypeId);
            })
            ->exists();

        if ($otherPublished) {
            throw ValidationException::withMessages([
                'version' => 'Another Workflow for this Request Type is already Published. It must be resolved before changing the shared default.',
            ]);
        }
    }

    private function lockActivePublications(
        Workflow $workflow,
        Collection $previouslyPublished
    ): Collection {
        if (! Schema::hasTable('workflow_publications')) {
            return collect();
        }

        foreach ([
            'id',
            'request_type_id',
            'workflow_id',
            'workflow_version_id',
            'published_by',
            'published_at',
            'superseded_at',
            'active_request_type_id',
        ] as $column) {
            if (! Schema::hasColumn('workflow_publications', $column)) {
                throw ValidationException::withMessages([
                    'version' => 'The workflow publication table is incomplete; publishing is blocked until its schema is reconciled.',
                ]);
            }
        }

        if (! Schema::hasIndex(
            'workflow_publications',
            ['active_request_type_id'],
            'unique'
        )) {
            throw ValidationException::withMessages([
                'version' => 'The workflow publication table is missing its active Request Type uniqueness constraint.',
            ]);
        }

        $activePublications = DB::table('workflow_publications')
            ->where('request_type_id', $workflow->request_type_id)
            ->whereNull('superseded_at')
            ->lockForUpdate()
            ->get();

        if ($activePublications->count() > 1) {
            throw ValidationException::withMessages([
                'version' => 'Multiple active publications exist for this Request Type; publishing is blocked until they are reconciled.',
            ]);
        }

        foreach ($activePublications as $publication) {
            if ((int) $publication->workflow_id !== (int) $workflow->id) {
                throw ValidationException::withMessages([
                    'version' => 'Another Workflow is actively Published for this Request Type.',
                ]);
            }

            if (! $previouslyPublished->contains(
                fn (WorkflowVersion $previousVersion): bool => (int) $previousVersion->id === (int) $publication->workflow_version_id
            )) {
                throw ValidationException::withMessages([
                    'version' => 'The active publication does not match a Published version of this Workflow.',
                ]);
            }
        }

        return $activePublications;
    }

    private function recordPublication(
        Workflow $workflow,
        WorkflowVersion $version,
        User $actor,
        Carbon $publishedAt,
        Collection $activePublications
    ): void {
        if (! Schema::hasTable('workflow_publications')) {
            return;
        }

        foreach ($activePublications as $publication) {
            DB::table('workflow_publications')
                ->where('id', $publication->id)
                ->whereNull('superseded_at')
                ->update(['superseded_at' => $publishedAt]);
        }

        DB::table('workflow_publications')->insert([
            'request_type_id' => $workflow->request_type_id,
            'workflow_id' => $workflow->id,
            'workflow_version_id' => $version->id,
            'published_by' => $actor->id,
            'published_at' => $publishedAt,
            'superseded_at' => null,
        ]);
    }
}
