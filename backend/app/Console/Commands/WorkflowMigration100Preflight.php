<?php

namespace App\Console\Commands;

use App\Models\RequestFormSchemaVersion;
use App\Services\RequestFormSchemaSubmissionValidator;
use App\Support\Workflow\WorkflowMigration100RecoveryPlanner;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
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

        try {
            $this->assertPrerequisites($connection);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $planner = new WorkflowMigration100RecoveryPlanner;
        $schemaVersions = $this->schemaVersionRows($connection);
        $workflowVersions = $this->workflowVersionRows($connection);
        $ruleSetVersionIds = $connection->table('workflow_rule_sets')
            ->where('is_active', true)
            ->whereNotNull('default_workflow_version_id')
            ->pluck('default_workflow_version_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $versionPinColumnExists = $connection->getSchemaBuilder()
            ->hasColumn('workflow_versions', 'request_form_schema_version_id');

        $versionRows = [];
        $activeIneligible = [];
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
                (int) $version->request_type_id,
                $existingPin,
                $requests,
                $schemaVersions
            );

            $active = $version->version_status === 'PUBLISHED'
                && $version->workflow_status === 'ACTIVE'
                && (bool) $version->request_type_active
                && in_array((int) $version->id, $ruleSetVersionIds, true);

            $usable = $decision['safe']
                && $this->schemaIsUsable((int) $decision['schema_version_id']);
            if ($active && ! $usable) {
                $activeIneligible[] = [
                    $version->id,
                    $version->request_type_id,
                    $decision['safe'] ? 'schema_not_usable' : $decision['reason'],
                ];
            }

            $versionRows[] = [
                $version->id,
                $version->request_type_id,
                $decision['safe'] ? (string) $decision['schema_version_id'] : 'UNPINNED',
                $active ? 'YES' : 'NO',
                $usable ? 'YES' : 'NO',
                $decision['safe'] && ! $usable
                    ? 'schema_not_usable'
                    : $decision['reason'],
            ];
        }

        $this->table(
            ['Workflow Version', 'Request Type', 'Safe Pin', 'Active Release', 'Usable', 'Reason'],
            $versionRows
        );

        $this->reportInvalidStepOrders($connection);
        $this->reportRouteConflicts($connection, $planner, $workflowVersions);
        $this->reportConditionGroupConflicts($connection, $planner);

        if ($activeIneligible !== []) {
            $this->components->error('Active Workflow Versions that would be ineligible for new submissions:');
            $this->table(['Workflow Version', 'Request Type', 'Reason'], $activeIneligible);

            return self::FAILURE;
        }

        $this->components->info(
            'Preflight completed with read-only SELECTs. Review every UNPINNED version and reported conflict before applying Migration 100.'
        );

        return self::SUCCESS;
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
            ->join('workflows', 'workflows.id', '=', 'versions.workflow_id')
            ->join('request_types', 'request_types.id', '=', 'workflows.request_type_id')
            ->join('lookup_values as version_status', 'version_status.id', '=', 'versions.status_id')
            ->join('lookup_categories as version_category', function ($join): void {
                $join->on('version_category.id', '=', 'version_status.category_id')
                    ->where('version_category.category_code', '=', 'WORKFLOW_VERSION_STATUS');
            })
            ->join('lookup_values as workflow_status', 'workflow_status.id', '=', 'workflows.status_id')
            ->join('lookup_categories as workflow_category', function ($join): void {
                $join->on('workflow_category.id', '=', 'workflow_status.category_id')
                    ->where('workflow_category.category_code', '=', 'WORKFLOW_STATUS');
            })
            ->orderBy('versions.id');

        $columns = [
            'versions.id',
            'workflows.request_type_id',
            'version_status.value_code as version_status',
            'workflow_status.value_code as workflow_status',
            'request_types.is_active as request_type_active',
        ];
        if ($schemaPinExists) {
            $columns[] = 'versions.request_form_schema_version_id';
        } else {
            $columns[] = DB::raw('NULL as request_form_schema_version_id');
        }

        return $query->get($columns)->all();
    }

    private function schemaIsUsable(int $schemaVersionId): bool
    {
        $version = RequestFormSchemaVersion::on(self::CONNECTION)
            ->whereKey($schemaVersionId)
            ->with(['schema', 'fields.options'])
            ->first();

        return $version !== null
            && $version->status === RequestFormSchemaVersion::STATUS_PUBLISHED
            && $version->published_at !== null
            && ! $version->published_at->isFuture()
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
