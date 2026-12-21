<?php

namespace App\Console\Commands;

use App\Models\RequestFormSchemaVersion;
use App\Models\Department;
use App\Models\RequestType;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\RequestFormSchemaSubmissionValidator;
use App\Services\WorkflowStepAssigneeResolver;
use App\Services\WorkflowVersionService;
use App\Support\Workflow\WorkflowMigration100PreflightPlanner;
use App\Support\Workflow\WorkflowMigration100RecoveryPlanner;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class WorkflowMigration100Preflight extends Command
{
    private const CONNECTION = 'phase2c_preflight';

    private const DATABASE = 'ebpawos_phase2c_preflight';

    private const USERNAME = 'phase2c_preflight_ro';

    protected $signature = 'workflow:migration-100-preflight';

    protected $description = 'Read-only Migration 100 preflight; requires a loopback-only, read-only isolated database connection.';

    public function handle(): int
    {
        $config = config('database.connections.'.self::CONNECTION);
        if (
            ! is_array($config)
            || ($config['driver'] ?? null) !== 'mysql'
            || ($config['database'] ?? null) !== self::DATABASE
            || ($config['username'] ?? null) !== self::USERNAME
            || ! in_array(
                strtolower((string) ($config['host'] ?? '')),
                ['localhost', '127.0.0.1', '::1'],
                true
            )
            || ! empty($config['url'])
            || ! empty($config['read'])
            || ! empty($config['write'])
            || ! empty($config['unix_socket'])
            || app()->environment('production')
        ) {
            $this->components->error(
                'Refusing to connect. Configure phase2c_preflight for the loopback-only disposable MySQL database ebpawos_phase2c_preflight with the phase2c_preflight_ro account, and use a non-production environment.'
            );

            return self::FAILURE;
        }

        $connection = DB::connection(self::CONNECTION);
        if ($connection->getDatabaseName() !== self::DATABASE) {
            $this->components->error('The configured preflight connection resolved to an unexpected database.');

            return self::FAILURE;
        }

        $previousDefault = DB::getDefaultConnection();
        DB::setDefaultConnection(self::CONNECTION);

        try {
            return $this->runReadOnlyAudit($connection);
        } finally {
            DB::setDefaultConnection($previousDefault);
        }
    }

    private function runReadOnlyAudit(Connection $connection): int
    {
        try {
            $this->assertPrerequisites($connection);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $planner = new WorkflowMigration100RecoveryPlanner;
        $schemaVersions = $this->schemaVersionRows($connection);
        $workflowVersions = $this->workflowVersionRows($connection);
        $versionPinColumnExists = $connection->getSchemaBuilder()
            ->hasColumn('workflow_versions', 'request_form_schema_version_id');

        $versionRows = [];
        $pinDecisions = [];
        foreach ($workflowVersions as $version) {
            $requests = $connection->table('workflow_instances as instances')
                ->leftJoin('requests', 'requests.id', '=', 'instances.request_id')
                ->where('instances.workflow_version_id', $version->id)
                ->orderBy('instances.id')
                ->get([
                    'requests.id as request_id',
                    'requests.request_type_id',
                    'requests.request_form_schema_version_id',
                    'requests.submitted_at',
                ])
                ->map(static fn (object $row): array => [
                    'request_exists' => $row->request_id !== null,
                    'request_type_id' => $row->request_type_id,
                    'request_form_schema_version_id' => $row->request_form_schema_version_id,
                    'submitted_at' => $row->submitted_at,
                ])
                ->all();

            $existingPin = $versionPinColumnExists
                && $version->request_form_schema_version_id !== null
                ? (int) $version->request_form_schema_version_id
                : null;
            $decision = $planner->schemaPinDecision(
                $version->request_type_id === null ? null : (int) $version->request_type_id,
                $existingPin,
                $requests,
                $schemaVersions
            );
            $pinDecisions[(int) $version->id] = $decision;

            $versionRows[] = [
                $version->id,
                $version->request_type_id,
                $decision['safe'] ? (string) $decision['schema_version_id'] : 'UNPINNED',
                $decision['reason'],
            ];
        }

        $this->table(
            ['Workflow Version', 'Request Type', 'Proposed Pin', 'Pin Decision'],
            $versionRows
        );

        $this->reportInvalidStepOrders($connection);
        $this->reportRouteConflicts($connection, $planner, $workflowVersions);
        $this->reportConditionGroupConflicts($connection, $planner);

        $readinessRows = $this->activeWorkflowReadiness(
            $connection,
            $pinDecisions,
            $schemaVersions
        );
        if ($readinessRows !== []) {
            $this->table(
                ['Workflow', 'Request Type', 'Workflow Version', 'Classification', 'Reasons'],
                $readinessRows
            );
        }

        if (array_filter(
            $readinessRows,
            static fn (array $row): bool => $row[3] !== 'ELIGIBLE FOR NEW SUBMISSIONS'
        ) !== []) {
            $this->components->error(
                'One or more Active Workflows are blocked or require a data audit; do not treat this preflight as deployment approval.'
            );
            return self::FAILURE;
        }

        $this->components->info(
            'Preflight completed with read-only queries and publication validation. Review every reported pin decision and conflict before deployment.'
        );

        return self::SUCCESS;
    }

    private function activeWorkflowReadiness(
        Connection $connection,
        array $pinDecisions,
        array $schemaVersions
    ): array {
        $planner = new WorkflowMigration100PreflightPlanner;
        $routeSchemaReady = $this->routeSchemaIsComplete($connection);
        $departmentSchema = $connection->getSchemaBuilder();
        $activeDepartments = $departmentSchema->hasTable('departments')
            && $departmentSchema->hasColumn('departments', 'id')
            && $departmentSchema->hasColumn('departments', 'is_active')
            ? Department::on(self::CONNECTION)
                ->where('is_active', true)
                ->orderBy('id')
                ->get()
            : collect();
        $activeWorkflows = $connection->table('workflows as workflows')
            ->leftJoin('request_types as request_types', 'request_types.id', '=', 'workflows.request_type_id')
            ->join('lookup_values as workflow_status', 'workflow_status.id', '=', 'workflows.status_id')
            ->join('lookup_categories as workflow_category', function ($join): void {
                $join->on('workflow_category.id', '=', 'workflow_status.category_id')
                    ->where('workflow_category.category_code', '=', 'WORKFLOW_STATUS');
            })
            ->where('workflow_status.value_code', 'ACTIVE')
            ->orderBy('workflows.id')
            ->get([
                'workflows.id',
                'workflows.workflow_name',
                'workflows.request_type_id',
                'request_types.is_active as request_type_active',
            ]);

        $rows = [];
        foreach ($activeWorkflows as $activeWorkflow) {
            $findings = [];
            $addFinding = static function (string $category, string $reason) use (&$findings): void {
                $findings[] = ['category' => $category, 'reason' => $reason];
            };

            if (! $activeWorkflow->request_type_active) {
                $addFinding(
                    'invalid_workflow_version',
                    'The Active Workflow belongs to an inactive Request Type.'
                );
            }

            $requestType = RequestType::on(self::CONNECTION)
                ->find($activeWorkflow->request_type_id);
            $workflow = Workflow::on(self::CONNECTION)
                ->with('status.category')
                ->find($activeWorkflow->id);
            if (! $requestType || ! $workflow) {
                $addFinding(
                    'invalid_workflow_version',
                    'The Workflow or Request Type record is missing.'
                );
                $rows[] = $this->readinessRow($activeWorkflow, null, $planner, $findings);
                continue;
            }

            $ruleSets = $connection->table('workflow_rule_sets')
                ->where('request_type_id', $requestType->id)
                ->orderBy('id')
                ->get();
            $activeRuleSets = $ruleSets->where('is_active', true)->values();
            if (
                $activeRuleSets->count() !== 1
                || $activeRuleSets->first()->default_workflow_version_id === null
            ) {
                $addFinding(
                    'invalid_workflow_version',
                    'Exactly one active Rule Set with a default Workflow Version is required for the Request Type.'
                );
                $rows[] = $this->readinessRow($activeWorkflow, null, $planner, $findings);
                continue;
            }

            $pointedVersionIds = $ruleSets
                ->pluck('default_workflow_version_id')
                ->filter()
                ->unique()
                ->values();
            $pointedVersions = $pointedVersionIds->isEmpty()
                ? collect()
                : $connection->table('workflow_versions')
                    ->whereIn('id', $pointedVersionIds)
                    ->get(['id', 'workflow_id'])
                    ->keyBy('id');
            foreach ($ruleSets as $ruleSet) {
                if ($ruleSet->default_workflow_version_id === null) {
                    continue;
                }
                $pointedVersion = $pointedVersions->get($ruleSet->default_workflow_version_id);
                if (
                    ! $pointedVersion
                    || (int) $pointedVersion->workflow_id !== (int) $workflow->id
                ) {
                    $addFinding(
                        'invalid_workflow_version',
                        "Rule Set {$ruleSet->id} points to a missing Workflow Version or another Workflow."
                    );
                }
            }

            $defaultVersionId = (int) $activeRuleSets->first()->default_workflow_version_id;
            $version = WorkflowVersion::on(self::CONNECTION)
                ->with(['status.category', 'workflow.status.category'])
                ->find($defaultVersionId);
            if (
                ! $version
                || (int) $version->workflow_id !== (int) $workflow->id
                || (int) $version->workflow?->request_type_id !== (int) $requestType->id
                || $version->status?->value_code !== 'PUBLISHED'
                || $version->status?->category?->category_code !== 'WORKFLOW_VERSION_STATUS'
                || $version->workflow?->status?->value_code !== 'ACTIVE'
                || $version->workflow?->status?->category?->category_code !== 'WORKFLOW_STATUS'
            ) {
                $addFinding(
                    'invalid_workflow_version',
                    'The Rule Set default does not resolve to a Published Workflow Version belonging to this Active Workflow and Request Type.'
                );
                $rows[] = $this->readinessRow(
                    $activeWorkflow,
                    $version,
                    $planner,
                    $findings
                );
                continue;
            }

            $publishedCount = $connection->table('workflow_versions as versions')
                ->join('lookup_values as version_status', 'version_status.id', '=', 'versions.status_id')
                ->join('lookup_categories as version_category', function ($join): void {
                    $join->on('version_category.id', '=', 'version_status.category_id')
                        ->where('version_category.category_code', '=', 'WORKFLOW_VERSION_STATUS');
                })
                ->where('versions.workflow_id', $workflow->id)
                ->where('version_status.value_code', 'PUBLISHED')
                ->count();
            $otherPublishedWorkflowExists = $connection->table('workflow_versions as versions')
                ->join('workflows as other_workflows', 'other_workflows.id', '=', 'versions.workflow_id')
                ->join('lookup_values as version_status', 'version_status.id', '=', 'versions.status_id')
                ->join('lookup_categories as version_category', function ($join): void {
                    $join->on('version_category.id', '=', 'version_status.category_id')
                        ->where('version_category.category_code', '=', 'WORKFLOW_VERSION_STATUS');
                })
                ->where('other_workflows.request_type_id', $requestType->id)
                ->where('other_workflows.id', '!=', $workflow->id)
                ->where('version_status.value_code', 'PUBLISHED')
                ->exists();
            if ($publishedCount !== 1 || $otherPublishedWorkflowExists) {
                $addFinding(
                    'invalid_workflow_version',
                    'Multiple Published Workflow Versions or another Published Workflow exist for this Request Type.'
                );
            }

            $versionId = (int) $version->id;
            $versionPinExists = $connection->getSchemaBuilder()
                ->hasColumn('workflow_versions', 'request_form_schema_version_id');
            $existingPinId = $versionPinExists
                ? $version->request_form_schema_version_id
                : null;
            $pinDecision = $pinDecisions[$versionId] ?? null;
            $schemaVersionId = $existingPinId !== null
                ? (int) $existingPinId
                : (($pinDecision['safe'] ?? false)
                    ? (int) $pinDecision['schema_version_id']
                    : null);

            if ($schemaVersionId === null) {
                $reason = $pinDecision['reason'] ?? 'schema_pin_column_missing';
                $category = in_array($reason, [
                    'no_workflow_instances',
                    'missing_request_schema_pin',
                    'schema_pin_column_missing',
                ], true) ? 'missing_schema_pin' : 'invalid_schema';
                $addFinding($category, "No safe schema pin is available ({$reason}).");
            } else {
                $schemaVersion = $schemaVersions[$schemaVersionId] ?? null;
                if (
                    $schemaVersion === null
                    || (int) ($schemaVersion['request_type_id'] ?? 0) !== (int) $requestType->id
                    || strtoupper((string) ($schemaVersion['status'] ?? '')) !== 'PUBLISHED'
                    || ! $this->schemaIsUsable($schemaVersionId, (int) $requestType->id)
                ) {
                    $addFinding(
                        'invalid_schema',
                        "Form Schema Version {$schemaVersionId} is missing, unusable, unpublished, or belongs to another Request Type."
                    );
                } elseif (
                    $existingPinId !== null
                    && ! ($pinDecision['safe'] ?? false)
                ) {
                    $addFinding(
                        'invalid_schema',
                        'The existing Workflow Version pin cannot be validated against every associated Request: '
                            .($pinDecision['reason'] ?? 'unknown association conflict').'.'
                    );
                } else {
                    $version->setAttribute('request_form_schema_version_id', $schemaVersionId);
                }
            }

            if (! $routeSchemaReady) {
                $addFinding(
                    'requires_data_audit',
                    'Migration 100 route/group schema is incomplete or absent, so final route and condition readiness cannot be verified.'
                );
            } elseif (! $this->publicationSchemaIsComplete($connection)) {
                $addFinding(
                    'requires_data_audit',
                    'Required workflow, schema, role, or condition columns are unavailable for publication validation.'
                );
            } else {
                $publicationIssues = app(WorkflowVersionService::class)
                    ->preflightPublishReadiness($workflow, $version, $requestType);
                foreach ($publicationIssues as $issue) {
                    $addFinding(
                        $planner->categoryForPublishIssue($issue),
                        $issue
                    );
                }
            }

            $this->checkCurrentApproverAvailability(
                $connection,
                $version,
                $activeDepartments,
                $planner,
                $findings
            );
            $rows[] = $this->readinessRow(
                $activeWorkflow,
                $version,
                $planner,
                $findings
            );
        }

        return $rows;
    }

    private function checkCurrentApproverAvailability(
        Connection $connection,
        WorkflowVersion $version,
        $activeDepartments,
        WorkflowMigration100PreflightPlanner $planner,
        array &$findings
    ): void {
        if ($activeDepartments->isEmpty()) {
            $finding = $planner->assignmentFinding(
                false,
                false,
                'No active Requester departments are available to evaluate current approver assignments.'
            );
            if ($finding !== null) {
                $findings[] = $finding;
            }

            return;
        }

        if (! $this->approverAuditSchemaIsAvailable($connection, $version)) {
            $finding = $planner->assignmentFinding(
                false,
                false,
                'Required role, user, or Primary/Acting assignment data is unavailable for eligibility checks.'
            );
            if ($finding !== null) {
                $findings[] = $finding;
            }

            return;
        }

        $resolver = app(WorkflowStepAssigneeResolver::class);
        foreach ($version->steps as $step) {
            foreach ($activeDepartments as $department) {
                $requester = new User;
                $requester->setConnection(self::CONNECTION);
                $requester->id = 0;
                $requester->department_id = $department->id;

                try {
                    $resolver->resolve($step, $requester, false);
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $messages) {
                        foreach ($messages as $message) {
                            $finding = $planner->assignmentFinding(
                                true,
                                false,
                                "Step {$step->id}, department {$department->id}: {$message}"
                            );
                            if ($finding !== null) {
                                $findings[] = $finding;
                            }
                        }
                    }
                }
            }
        }
    }

    private function routeSchemaIsComplete(Connection $connection): bool
    {
        $schema = $connection->getSchemaBuilder();
        foreach ([
            'approval_routes' => [
                'id',
                'workflow_version_id',
                'route_key',
                'route_name',
                'is_default',
                'is_active',
            ],
            'workflow_condition_groups' => [
                'id',
                'workflow_rule_id',
                'group_order',
            ],
        ] as $table => $columns) {
            if (! $schema->hasTable($table)) {
                return false;
            }
            foreach ($columns as $column) {
                if (! $schema->hasColumn($table, $column)) {
                    return false;
                }
            }
        }

        foreach ([
            ['workflow_steps', 'approval_route_id'],
            ['workflow_steps', 'route_step_order'],
            ['workflow_rules', 'target_approval_route_id'],
            ['workflow_rule_conditions', 'condition_group_id'],
            ['workflow_rule_conditions', 'request_form_field_id'],
        ] as [$table, $column]) {
            if (! $schema->hasColumn($table, $column)) {
                return false;
            }
        }

        return true;
    }

    private function publicationSchemaIsComplete(Connection $connection): bool
    {
        $schema = $connection->getSchemaBuilder();
        $requiredColumns = [
            'workflow_versions' => [
                'workflow_id',
                'status_id',
                'request_form_schema_version_id',
            ],
            'workflow_steps' => [
                'workflow_version_id',
                'step_order',
                'step_name',
                'assignee_type',
                'assigned_role_id',
                'assigned_user_id',
                'eligibility_role_id',
                'eligibility_department_id',
                'approval_route_id',
                'route_step_order',
            ],
            'workflow_rules' => [
                'workflow_version_id',
                'workflow_rule_set_id',
                'rule_name',
                'priority',
                'is_active',
                'target_approval_route_id',
            ],
            'workflow_rule_conditions' => [
                'workflow_rule_id',
                'condition_order',
                'field_key',
                'operator',
                'condition_value',
                'condition_value_to',
                'condition_group_id',
                'request_form_field_id',
            ],
            'workflow_rule_sets' => [
                'request_type_id',
                'default_workflow_version_id',
                'is_active',
            ],
            'roles' => ['id', 'role_name', 'is_active'],
            'users' => ['id', 'department_id', 'account_status_id'],
            'departments' => ['id', 'is_active'],
            'request_form_schemas' => ['id', 'request_type_id'],
            'request_form_schema_versions' => [
                'id',
                'request_form_schema_id',
                'status',
                'published_at',
            ],
            'request_form_fields' => [
                'id',
                'request_form_schema_version_id',
                'field_key',
                'field_type',
                'sort_order',
                'source',
                'is_required',
                'is_conditionable',
                'validation_config',
            ],
            'request_form_field_options' => [
                'request_form_field_id',
                'option_value',
                'sort_order',
                'is_active',
            ],
        ];

        foreach ($requiredColumns as $table => $columns) {
            if (! $schema->hasTable($table)) {
                return false;
            }
            foreach ($columns as $column) {
                if (! $schema->hasColumn($table, $column)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function readinessRow(
        object $workflow,
        ?WorkflowVersion $version,
        WorkflowMigration100PreflightPlanner $planner,
        array $findings
    ): array {
        $reasons = array_values(array_unique(array_column($findings, 'reason')));

        return [
            $workflow->workflow_name,
            $workflow->request_type_id,
            $version?->id ?? 'UNAVAILABLE',
            $planner->classification($findings),
            $reasons === [] ? 'Publication and current approver checks passed.' : implode(' | ', $reasons),
        ];
    }

    private function approverAuditSchemaIsAvailable(
        Connection $connection,
        WorkflowVersion $version
    ): bool {
        $schema = $connection->getSchemaBuilder();
        foreach (['roles', 'users', 'role_user', 'departments', 'lookup_values', 'lookup_categories'] as $table) {
            if (! $schema->hasTable($table)) {
                return false;
            }
        }
        foreach ([
            'workflow_steps' => [
                'id',
                'workflow_version_id',
                'step_order',
                'assignee_type',
                'assigned_role_id',
                'eligibility_role_id',
            ],
        ] as $table => $columns) {
            if (! $schema->hasTable($table)) {
                return false;
            }
            foreach ($columns as $column) {
                if (! $schema->hasColumn($table, $column)) {
                    return false;
                }
            }
        }
        foreach ([
            'roles' => ['id', 'role_name', 'is_active'],
            'users' => ['id', 'department_id', 'account_status_id'],
            'role_user' => ['role_id', 'user_id'],
            'departments' => ['id', 'is_active'],
            'lookup_values' => ['id', 'category_id', 'value_code', 'is_active'],
            'lookup_categories' => ['id', 'category_code', 'is_active'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                if (! $schema->hasColumn($table, $column)) {
                    return false;
                }
            }
        }

        foreach ($version->steps as $step) {
            $role = $step->assignee_type === 'USER'
                ? $step->eligibilityRole
                : $step->assignedRole;
            if (! $role) {
                continue;
            }
            if ($role->role_name === 'Department Manager' && ! $schema->hasTable('department_manager_assignments')) {
                return false;
            }
            if ($role->role_name === 'Department Manager') {
                foreach ([
                    'department_id',
                    'user_id',
                    'assignment_type',
                    'status_id',
                    'start_date',
                    'end_date',
                ] as $column) {
                    if (! $schema->hasColumn('department_manager_assignments', $column)) {
                        return false;
                    }
                }
            }
            if (
                in_array($role->role_name, ['HR Officer', 'Finance Officer', 'IT Officer'], true)
                && (
                    ! $schema->hasTable('officer_responsibilities')
                    || ! $schema->hasTable('officer_acting_assignments')
                )
            ) {
                return false;
            }
            if (in_array($role->role_name, ['HR Officer', 'Finance Officer', 'IT Officer'], true)) {
                foreach ([
                    'officer_responsibilities' => [
                        'department_id',
                        'officer_role_id',
                        'primary_officer_id',
                    ],
                    'officer_acting_assignments' => [
                        'department_id',
                        'officer_role_id',
                        'original_officer_id',
                        'acting_officer_id',
                        'status_id',
                        'effective_start_at',
                        'effective_end_at',
                    ],
                ] as $table => $columns) {
                    foreach ($columns as $column) {
                        if (! $schema->hasColumn($table, $column)) {
                            return false;
                        }
                    }
                }
            }
        }

        return true;
    }

    private function assertPrerequisites(Connection $connection): void
    {
        $schema = $connection->getSchemaBuilder();
        foreach ([
            'workflow_versions',
            'workflows',
            'workflow_instances',
            'requests',
            'workflow_steps',
            'workflow_rules',
            'workflow_rule_conditions',
            'workflow_rule_sets',
            'request_form_schema_versions',
            'request_form_schemas',
            'request_types',
            'lookup_values',
            'lookup_categories',
        ] as $table) {
            if (! $schema->hasTable($table)) {
                throw new RuntimeException(
                    "Preflight requires {$table}; apply prerequisite schema migrations to the isolated database first."
                );
            }
        }

        if (! $schema->hasColumn('requests', 'request_form_schema_version_id')) {
            throw new RuntimeException(
                'Preflight requires migration 090 on the isolated database; no database changes were made.'
            );
        }
    }

    private function schemaVersionRows(Connection $connection): array
    {
        return $connection->table('request_form_schema_versions as versions')
            ->join(
                'request_form_schemas as schemas',
                'schemas.id',
                '=',
                'versions.request_form_schema_id'
            )
            ->get([
                'versions.id',
                'versions.status',
                'versions.published_at',
                'schemas.request_type_id',
            ])
            ->mapWithKeys(static fn (object $row): array => [
                (int) $row->id => (array) $row,
            ])
            ->all();
    }

    private function workflowVersionRows(Connection $connection): array
    {
        $schemaPinExists = $connection->getSchemaBuilder()
            ->hasColumn('workflow_versions', 'request_form_schema_version_id');
        $query = $connection->table('workflow_versions as versions')
            ->leftJoin('workflows', 'workflows.id', '=', 'versions.workflow_id')
            ->leftJoin('request_types', 'request_types.id', '=', 'workflows.request_type_id')
            ->orderBy('versions.id');

        $columns = [
            'versions.id',
            'versions.workflow_id',
            'workflows.request_type_id',
            'request_types.is_active as request_type_active',
        ];
        if ($schemaPinExists) {
            $columns[] = 'versions.request_form_schema_version_id';
        } else {
            $columns[] = DB::raw('NULL as request_form_schema_version_id');
        }

        return $query->get($columns)->all();
    }

    private function schemaIsUsable(int $schemaVersionId, int $requestTypeId): bool
    {
        $version = RequestFormSchemaVersion::on(self::CONNECTION)
            ->whereKey($schemaVersionId)
            ->with(['schema', 'fields.options'])
            ->first();

        return $version !== null
            && $version->status === RequestFormSchemaVersion::STATUS_PUBLISHED
            && $version->published_at !== null
            && ! $version->published_at->isFuture()
            && (int) $version->schema?->request_type_id === $requestTypeId
            && app(RequestFormSchemaSubmissionValidator::class)->isUsable($version);
    }

    private function reportInvalidStepOrders(Connection $connection): void
    {
        $invalid = $connection->table('workflow_steps')
            ->where('step_order', '<=', 0)
            ->orderBy('workflow_version_id')
            ->orderBy('id')
            ->get(['id', 'workflow_version_id', 'step_order'])
            ->map(static fn (object $step): array => [
                $step->workflow_version_id,
                $step->id,
                $step->step_order,
            ])
            ->all();

        if ($invalid !== []) {
            $this->components->warn('Non-positive legacy step_order values require correction:');
            $this->table(['Workflow Version', 'Step', 'step_order'], $invalid);
        }
    }

    private function reportRouteConflicts(
        Connection $connection,
        WorkflowMigration100RecoveryPlanner $planner,
        array $versions
    ): void {
        $schema = $connection->getSchemaBuilder();
        if (! $schema->hasTable('approval_routes')) {
            return;
        }

        foreach ([
            ['approval_routes', 'workflow_version_id'],
            ['approval_routes', 'route_key'],
            ['approval_routes', 'route_name'],
            ['approval_routes', 'is_default'],
            ['approval_routes', 'is_active'],
            ['workflow_steps', 'approval_route_id'],
            ['workflow_steps', 'route_step_order'],
            ['workflow_rules', 'target_approval_route_id'],
        ] as [$table, $column]) {
            if (! $schema->hasColumn($table, $column)) {
                $this->components->warn("Partial route schema: {$table}.{$column} is missing.");

                return;
            }
        }

        $conflicts = [];
        foreach ($versions as $version) {
            $versionId = (int) $version->id;
            $routes = $connection->table('approval_routes')
                ->where('workflow_version_id', $versionId)
                ->get([
                    'id',
                    'workflow_version_id',
                    'route_key',
                    'route_name',
                    'is_default',
                    'is_active',
                ])
                ->map(static fn (object $row): array => (array) $row)
                ->all();
            $steps = $connection->table('workflow_steps')
                ->where('workflow_version_id', $versionId)
                ->get(['id', 'step_order', 'approval_route_id', 'route_step_order'])
                ->map(static fn (object $row): array => (array) $row)
                ->all();
            $rules = $connection->table('workflow_rules')
                ->where('workflow_version_id', $versionId)
                ->get(['id', 'target_approval_route_id'])
                ->map(static fn (object $row): array => (array) $row)
                ->all();

            $plan = $planner->routePlan($versionId, $routes, $steps, $rules);
            foreach ($plan['errors'] as $error) {
                $conflicts[] = [$versionId, $error];
            }
        }

        if ($conflicts !== []) {
            $this->components->warn('Existing route assignments need reconciliation:');
            $this->table(['Workflow Version', 'Conflict'], $conflicts);
        }
    }

    private function reportConditionGroupConflicts(
        Connection $connection,
        WorkflowMigration100RecoveryPlanner $planner
    ): void {
        $schema = $connection->getSchemaBuilder();
        $hasGroups = $schema->hasTable('workflow_condition_groups');
        $hasGroupColumn = $schema->hasColumn('workflow_rule_conditions', 'condition_group_id');
        if (! $hasGroups && ! $hasGroupColumn) {
            return;
        }
        if (! $hasGroups || ! $hasGroupColumn) {
            $this->components->warn(
                'Partial condition-group schema: the group table and condition_group_id column must be reconciled together.'
            );

            return;
        }

        $ruleIds = $connection->table('workflow_rule_conditions')
            ->select('workflow_rule_id')
            ->distinct()
            ->pluck('workflow_rule_id');
        $conflicts = [];
        foreach ($ruleIds as $ruleId) {
            $ruleId = (int) $ruleId;
            $groups = $connection->table('workflow_condition_groups')
                ->where('workflow_rule_id', $ruleId)
                ->get(['id', 'workflow_rule_id', 'group_order'])
                ->map(static fn (object $row): array => (array) $row)
                ->all();
            $conditions = $connection->table('workflow_rule_conditions')
                ->where('workflow_rule_id', $ruleId)
                ->get(['id', 'workflow_rule_id', 'condition_group_id'])
                ->map(static fn (object $row): array => (array) $row)
                ->all();
            $plan = $planner->conditionGroupPlan($ruleId, $groups, $conditions);
            foreach ($plan['errors'] as $error) {
                $conflicts[] = [$ruleId, $error];
            }
        }

        if ($conflicts !== []) {
            $this->components->warn('Existing condition-group associations need reconciliation:');
            $this->table(['Workflow Rule', 'Conflict'], $conflicts);
        }
    }
}
