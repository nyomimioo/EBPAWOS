<?php

namespace App\Services;

use App\Contracts\WorkflowVersionRepositoryInterface;
use App\Contracts\WorkflowVersionServiceInterface;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\LookupValue;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleCondition;
use App\Models\WorkflowVersion;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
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

            $sourceVersion = $publishedStatusId
                ? WorkflowVersion::query()
                    ->where('workflow_id', $workflow->id)
                    ->where('status_id', $publishedStatusId)
                    ->with(['steps', 'rules.conditions'])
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

            if ($sourceVersion) {
                $this->copyConfiguration($sourceVersion, $version, $actor);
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

            $copiedRule = $target->rules()->create($ruleData);

            foreach ($rule->conditions->sortBy('condition_order') as $condition) {
                $copiedRule->conditions()->create([
                    'condition_order' => $condition->condition_order,
                    'field_key' => $condition->field_key,
                    'operator' => $condition->operator,
                    'condition_value' => $condition->condition_value,
                    'condition_value_to' => $condition->condition_value_to,
                ]);
            }
        }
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

    private function validatePublishReadiness(
        Workflow $workflow,
        WorkflowVersion $version,
        RequestType $requestType
    ): void {
        if ((int) $workflow->request_type_id !== (int) $requestType->id) {
            throw ValidationException::withMessages([
                'workflow' => 'The Workflow and Request Type do not match.',
            ]);
        }

        $steps = $version->steps()
            ->orderBy('step_order')
            ->lockForUpdate()
            ->get();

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

            $hasRole = $step->assigned_role_id !== null
                && Role::query()->whereKey($step->assigned_role_id)->exists();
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

        $rules = WorkflowRule::query()
            ->where('workflow_version_id', $version->id)
            ->with(['ruleSet', 'conditions'])
            ->orderBy('priority')
            ->lockForUpdate()
            ->get();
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

            if ($rule->conditions->isEmpty()) {
                throw ValidationException::withMessages([
                    'version' => "Active rule [{$rule->rule_name}] must have at least one condition.",
                ]);
            }

            foreach ($rule->conditions as $condition) {
                if (! $this->isValidRuleCondition($condition, $requestType->type_name, $fieldRegistry)) {
                    throw ValidationException::withMessages([
                        'version' => "Active rule [{$rule->rule_name}] contains an invalid condition.",
                    ]);
                }
            }
        }
    }

    private function isValidRuleCondition(
        WorkflowRuleCondition $condition,
        string $requestTypeName,
        WorkflowConditionFieldRegistry $fieldRegistry
    ): bool {
        $field = $fieldRegistry->getField($requestTypeName, $condition->field_key);

        if (! $field) {
            return false;
        }

        $operator = strtoupper((string) $condition->operator);
        $allowedOperators = $fieldRegistry->getOperatorsForField(
            $requestTypeName,
            $condition->field_key
        );

        if (
            $operator !== $condition->operator
            || ! array_key_exists($operator, $allowedOperators)
        ) {
            return false;
        }

        $valueRules = match ($field['type']) {
            'string' => ['required', 'string', 'max:255'],
            'integer' => ['required', 'integer'],
            'decimal' => ['required', 'numeric'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            default => ['required', 'string', 'max:255'],
        };
        $isBetween = $operator === 'BETWEEN';

        if (! $isBetween && $condition->condition_value_to !== null) {
            return false;
        }

        $validator = Validator::make([
            'condition_value' => $condition->condition_value,
            'condition_value_to' => $condition->condition_value_to,
        ], [
            'condition_value' => $valueRules,
            'condition_value_to' => $isBetween
                ? ['required', ...array_slice($valueRules, 1)]
                : ['nullable'],
        ]);

        if ($validator->fails()) {
            return false;
        }

        if (! $isBetween) {
            return true;
        }

        $first = (string) $condition->condition_value;
        $second = (string) $condition->condition_value_to;

        return match ($field['type']) {
            'integer', 'decimal' => (float) $first <= (float) $second,
            'date', 'time' => strcmp($first, $second) <= 0,
            default => true,
        };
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
