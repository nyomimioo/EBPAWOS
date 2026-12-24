<?php

namespace App\Support\Workflow;

use App\Support\Database\MigrationSchemaRecoveryPlanner;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class WorkflowMigration100Recovery
{
    public function __construct(
        private readonly WorkflowMigration100RecoveryPlanner $planner
    ) {}

    public function run(): void
    {
        $this->assertPrerequisites();
        $this->ensureApprovalRoutesTable();
        $this->ensureConditionGroupsTable();

        foreach ([
            ['workflow_versions', 'request_form_schema_version_id'],
            ['workflow_steps', 'approval_route_id'],
            ['workflow_steps', 'route_step_order'],
            ['workflow_rules', 'target_approval_route_id'],
            ['workflow_rule_conditions', 'condition_group_id'],
            ['workflow_rule_conditions', 'request_form_field_id'],
            ['workflow_instances', 'approval_route_id'],
        ] as [$table, $column]) {
            $this->ensureNullableUnsignedIntegerColumn($table, $column);
        }

        $this->ensureIndex('workflow_versions', 'workflow_versions_rfs_version_idx', ['request_form_schema_version_id'], false);
        $this->ensureIndex('workflow_steps', 'workflow_steps_route_order_uq', ['approval_route_id', 'route_step_order'], true);
        $this->ensureIndex('workflow_rules', 'workflow_rules_target_route_idx', ['target_approval_route_id'], false);
        $this->ensureIndex('workflow_rule_conditions', 'workflow_conditions_group_idx', ['condition_group_id'], false);
        $this->ensureIndex('workflow_rule_conditions', 'workflow_conditions_field_idx', ['request_form_field_id'], false);
        $this->ensureIndex('workflow_instances', 'workflow_instances_route_idx', ['approval_route_id'], false);

        $this->ensureForeignKey(
            'workflow_versions',
            'workflow_versions_rfs_version_fk',
            ['request_form_schema_version_id'],
            'request_form_schema_versions',
            ['id'],
            'RESTRICT'
        );
        $this->ensureForeignKey(
            'workflow_steps',
            'workflow_steps_route_fk',
            ['approval_route_id'],
            'approval_routes',
            ['id'],
            'RESTRICT'
        );
        $this->ensureForeignKey(
            'workflow_rules',
            'workflow_rules_target_route_fk',
            ['target_approval_route_id'],
            'approval_routes',
            ['id'],
            'RESTRICT'
        );
        $this->ensureForeignKey(
            'workflow_rule_conditions',
            'workflow_conditions_group_fk',
            ['condition_group_id'],
            'workflow_condition_groups',
            ['id'],
            'RESTRICT'
        );
        $this->ensureForeignKey(
            'workflow_rule_conditions',
            'workflow_conditions_field_fk',
            ['request_form_field_id'],
            'request_form_fields',
            ['id'],
            'RESTRICT'
        );
        $this->ensureForeignKey(
            'workflow_instances',
            'workflow_instances_route_fk',
            ['approval_route_id'],
            'approval_routes',
            ['id'],
            'RESTRICT'
        );

        DB::transaction(function (): void {
            $this->backfillLegacyRoutesAndGroups();
            $this->backfillUnambiguousFormSchemaPins();
            $this->backfillConditionFieldReferences();
        });
    }

    private function assertPrerequisites(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Workflow route recovery supports MySQL and SQLite only.');
        }

        $required = [
            'workflow_versions' => ['id', 'workflow_id'],
            'workflows' => ['id', 'request_type_id'],
            'workflow_rules' => ['id', 'workflow_version_id', 'target_workflow_version_id'],
            'workflow_steps' => ['id', 'workflow_version_id', 'step_order'],
            'workflow_rule_conditions' => ['id', 'workflow_rule_id', 'field_key'],
            'workflow_instances' => ['id', 'request_id', 'workflow_version_id'],
            'requests' => ['id', 'request_type_id', 'request_form_schema_version_id', 'submitted_at'],
            'request_form_schema_versions' => ['id', 'request_form_schema_id', 'status', 'published_at'],
            'request_form_schemas' => ['id', 'request_type_id'],
            'request_form_fields' => [
                'id',
                'request_form_schema_version_id',
                'field_key',
                'is_conditionable',
                'source',
            ],
        ];

        foreach ($required as $table => $columns) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException(
                    "Migration 100 requires {$table}; apply its earlier prerequisite migration first."
                );
            }
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    throw new RuntimeException(
                        "Migration 100 requires {$table}.{$column}; reconcile prerequisite migrations first."
                    );
                }
            }

        }

        foreach ([
            'workflow_versions' => 'id',
            'workflow_rules' => 'id',
            'request_form_schema_versions' => 'id',
            'request_form_fields' => 'id',
        ] as $table => $column) {
            $this->assertColumns($table, [
                $column => [
                    'mysql' => 'int unsigned',
                    'sqlite' => 'integer',
                    'nullable' => false,
                    'auto_increment' => true,
                    'default' => null,
                ],
            ]);
            $this->assertPrimaryKey($table, $column);
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach ([
                'workflow_versions',
                'workflow_rules',
                'workflow_steps',
                'workflow_instances',
                'request_form_schema_versions',
                'request_form_schemas',
                'request_form_fields',
                'workflow_rule_conditions',
            ] as $table) {
                $engine = DB::selectOne(
                    'SELECT ENGINE FROM INFORMATION_SCHEMA.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                    [$table]
                );
                if ($engine === null || strtoupper((string) $engine->ENGINE) !== 'INNODB') {
                    throw new RuntimeException(
                        "Migration 100 requires {$table} to use InnoDB for foreign-key recovery."
                    );
                }
            }
        }
    }

    private function ensureApprovalRoutesTable(): void
    {
        $columns = [
            'id' => ['mysql' => 'int unsigned', 'sqlite' => 'integer', 'nullable' => false, 'auto_increment' => true],
            'workflow_version_id' => ['mysql' => 'int unsigned', 'sqlite' => 'integer', 'nullable' => false],
            'route_key' => ['mysql' => 'varchar(80)', 'sqlite' => 'varchar', 'nullable' => false],
            'route_name' => ['mysql' => 'varchar(150)', 'sqlite' => 'varchar', 'nullable' => false],
            'is_default' => ['mysql' => 'tinyint(1)', 'sqlite' => 'integer', 'nullable' => false, 'default' => '0'],
            'is_active' => ['mysql' => 'tinyint(1)', 'sqlite' => 'integer', 'nullable' => false, 'default' => '1'],
            'created_at' => ['mysql' => 'timestamp', 'sqlite' => 'datetime', 'nullable' => true],
            'updated_at' => ['mysql' => 'timestamp', 'sqlite' => 'datetime', 'nullable' => true],
        ];

        $this->ensureTable(
            'approval_routes',
            static function (Blueprint $table): void {
                if (DB::connection()->getDriverName() === 'mysql') {
                    $table->engine = 'InnoDB';
                }
                $table->increments('id');
                $table->unsignedInteger('workflow_version_id');
                $table->string('route_key', 80);
                $table->string('route_name', 150);
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            },
            $columns
        );
        $this->ensureIndex(
            'approval_routes',
            'approval_routes_version_key_uq',
            ['workflow_version_id', 'route_key'],
            true
        );
        $this->ensureIndex(
            'approval_routes',
            'approval_routes_version_default_idx',
            ['workflow_version_id', 'is_default'],
            false
        );
        $this->ensureForeignKey(
            'approval_routes',
            'approval_routes_version_fk',
            ['workflow_version_id'],
            'workflow_versions',
            ['id'],
            'RESTRICT'
        );
    }

    private function ensureConditionGroupsTable(): void
    {
        $columns = [
            'id' => ['mysql' => 'int unsigned', 'sqlite' => 'integer', 'nullable' => false, 'auto_increment' => true],
            'workflow_rule_id' => ['mysql' => 'int unsigned', 'sqlite' => 'integer', 'nullable' => false],
            'group_order' => ['mysql' => 'int unsigned', 'sqlite' => 'integer', 'nullable' => false],
            'created_at' => ['mysql' => 'timestamp', 'sqlite' => 'datetime', 'nullable' => true],
            'updated_at' => ['mysql' => 'timestamp', 'sqlite' => 'datetime', 'nullable' => true],
        ];

        $this->ensureTable(
            'workflow_condition_groups',
            static function (Blueprint $table): void {
                if (DB::connection()->getDriverName() === 'mysql') {
                    $table->engine = 'InnoDB';
                }
                $table->increments('id');
                $table->unsignedInteger('workflow_rule_id');
                $table->unsignedInteger('group_order');
                $table->timestamps();
            },
            $columns
        );
        $this->ensureIndex(
            'workflow_condition_groups',
            'wf_condition_groups_rule_order_uq',
            ['workflow_rule_id', 'group_order'],
            true
        );
        $this->ensureForeignKey(
            'workflow_condition_groups',
            'wf_condition_groups_rule_fk',
            ['workflow_rule_id'],
            'workflow_rules',
            ['id'],
            'CASCADE'
        );
    }

    private function ensureTable(
        string $table,
        Closure $create,
        array $columns
    ): void {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $create);
        }

        $this->assertColumns($table, $columns);
        $this->assertPrimaryKey($table, 'id');
        $actualNames = collect(Schema::getColumns($table))
            ->pluck('name')
            ->sort()
            ->values()
            ->all();
        $expectedNames = array_keys($columns);
        sort($expectedNames);
        if ($actualNames !== $expectedNames) {
            throw new RuntimeException(
                "Migration 100 found unexpected or missing columns in {$table}; reconcile the table definition before retrying."
            );
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            $engine = DB::selectOne(
                'SELECT ENGINE FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            );
            if ($engine === null || strtoupper((string) $engine->ENGINE) !== 'INNODB') {
                throw new RuntimeException("Migration 100 requires {$table} to use InnoDB.");
            }
        }
    }

    private function ensureNullableUnsignedIntegerColumn(string $table, string $column): void
    {
        if (! Schema::hasTable($table)) {
            throw new RuntimeException("Migration 100 cannot add {$table}.{$column}; the table is missing.");
        }

        if (! Schema::hasColumn($table, $column)) {
            Schema::table($table, static function (Blueprint $blueprint) use ($column): void {
                $blueprint->unsignedInteger($column)->nullable();
            });
        }

        $this->assertColumns($table, [
            $column => [
                'mysql' => 'int unsigned',
                'sqlite' => 'integer',
                'nullable' => true,
                'default' => null,
            ],
        ]);
    }

    private function assertColumns(string $table, array $expected): void
    {
        $driver = DB::connection()->getDriverName();
        $actualColumns = collect(Schema::getColumns($table))->keyBy('name');

        foreach ($expected as $name => $definition) {
            $actual = $actualColumns->get($name);
            if ($actual === null) {
                throw new RuntimeException("Migration 100 found missing column {$table}.{$name}.");
            }

            $actualType = (string) $actual['type'];
            $expectedType = (string) $definition[$driver];
            if (
                ! MigrationSchemaRecoveryPlanner::columnTypesMatch(
                    $actualType,
                    $expectedType,
                    $driver,
                    strtolower((string) ($definition['mysql'] ?? '')) === 'tinyint(1)'
                )
                || (bool) $actual['nullable'] !== $definition['nullable']
            ) {
                throw new RuntimeException(
                    "Migration 100 found incompatible column {$table}.{$name}; expected {$expectedType} with the declared nullability."
                );
            }

            if (
                $this->normalizeDefault($actual['default'] ?? null)
                    !== $this->normalizeDefault($definition['default'] ?? null)
            ) {
                throw new RuntimeException(
                    "Migration 100 found an incompatible default for {$table}.{$name}."
                );
            }

            if (
                ($definition['auto_increment'] ?? false)
                && $driver === 'mysql'
                && ! (bool) ($actual['auto_increment'] ?? false)
            ) {
                throw new RuntimeException(
                    "Migration 100 requires {$table}.{$name} to be auto-incrementing."
                );
            }
        }
    }

    private function assertPrimaryKey(string $table, string $column): void
    {
        $primary = collect(Schema::getIndexes($table))->first(
            static fn (array $index): bool => (bool) ($index['primary'] ?? false)
        );
        if ($primary === null || ($primary['columns'] ?? []) !== [$column]) {
            throw new RuntimeException(
                "Migration 100 requires {$table}.{$column} to be the table primary key."
            );
        }
    }

    private function ensureIndex(
        string $table,
        string $name,
        array $columns,
        bool $unique
    ): void {
        $indexes = $this->indexDefinitions($table);
        if ($this->planner->indexDisposition($indexes, $name, $columns, $unique) === 'present') {
            return;
        }

        Schema::table($table, static function (Blueprint $blueprint) use ($columns, $name, $unique): void {
            if ($unique) {
                $blueprint->unique($columns, $name);
            } else {
                $blueprint->index($columns, $name);
            }
        });

        if (
            $this->planner->indexDisposition(
                $this->indexDefinitions($table),
                $name,
                $columns,
                $unique
            ) !== 'present'
        ) {
            throw new RuntimeException("Migration 100 failed to create or verify index {$table}.{$name}.");
        }
    }

    private function ensureForeignKey(
        string $table,
        string $name,
        array $columns,
        string $foreignTable,
        array $foreignColumns,
        string $onDelete
    ): void {
        $foreignKeys = $this->foreignKeyDefinitions($table);
        if (
            $this->planner->foreignKeyDisposition(
                $foreignKeys,
                $name,
                $columns,
                $foreignTable,
                $foreignColumns,
                $onDelete,
                DB::connection()->getDriverName() === 'mysql'
                    ? DB::connection()->getDatabaseName()
                    : null
            ) === 'present'
        ) {
            return;
        }

        Schema::table($table, static function (Blueprint $blueprint) use (
            $name,
            $columns,
            $foreignTable,
            $foreignColumns,
            $onDelete
        ): void {
            $foreign = $blueprint->foreign($columns, $name)
                ->references($foreignColumns)
                ->on($foreignTable);
            if ($onDelete === 'CASCADE') {
                $foreign->cascadeOnDelete();
            } elseif ($onDelete === 'SET NULL') {
                $foreign->nullOnDelete();
            } else {
                $foreign->restrictOnDelete();
            }
        });

        if (
            $this->planner->foreignKeyDisposition(
                $this->foreignKeyDefinitions($table),
                $name,
                $columns,
                $foreignTable,
                $foreignColumns,
                $onDelete,
                DB::connection()->getDriverName() === 'mysql'
                    ? DB::connection()->getDatabaseName()
                    : null
            ) !== 'present'
        ) {
            throw new RuntimeException("Migration 100 failed to create or verify foreign key {$table}.{$name}.");
        }
    }

    private function backfillLegacyRoutesAndGroups(): void
    {
        $versions = DB::table('workflow_versions as versions')
            ->join('workflows', 'workflows.id', '=', 'versions.workflow_id')
            ->select('versions.id', 'workflows.request_type_id')
            ->orderBy('versions.id')
            ->get();

        foreach ($versions as $version) {
            $versionId = (int) $version->id;
            $routes = $this->routeRows($versionId);

            if ($routes === []) {
                DB::table('approval_routes')->insert([
                    'workflow_version_id' => $versionId,
                    'route_key' => 'legacy_default',
                    'route_name' => 'Default Route',
                    'is_default' => true,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $routes = $this->routeRows($versionId);
            }

            $steps = DB::table('workflow_steps')
                ->where('workflow_version_id', $versionId)
                ->orderBy('id')
                ->get([
                    'id',
                    'workflow_version_id',
                    'step_order',
                    'approval_route_id',
                    'route_step_order',
                ])
                ->map(static fn (object $row): array => (array) $row)
                ->all();
            $rules = DB::table('workflow_rules')
                ->where('workflow_version_id', $versionId)
                ->orderBy('id')
                ->get(['id', 'workflow_version_id', 'target_approval_route_id'])
                ->map(static fn (object $row): array => (array) $row)
                ->all();

            $plan = $this->planner->routePlan($versionId, $routes, $steps, $rules);
            $this->throwPlanErrors("Workflow Version {$versionId} route backfill", $plan['errors']);

            foreach ($plan['step_updates'] as $update) {
                DB::table('workflow_steps')
                    ->where('id', $update['id'])
                    ->where(function ($query): void {
                        $query->whereNull('approval_route_id')
                            ->orWhereNull('route_step_order');
                    })
                    ->update([
                        'approval_route_id' => $update['approval_route_id'],
                        'route_step_order' => $update['route_step_order'],
                    ]);
            }

            foreach ($plan['rule_updates'] as $update) {
                DB::table('workflow_rules')
                    ->where('id', $update['id'])
                    ->whereNull('target_approval_route_id')
                    ->update(['target_approval_route_id' => $update['target_approval_route_id']]);
            }
        }

        $rulesWithConditions = DB::table('workflow_rule_conditions')
            ->select('workflow_rule_id')
            ->groupBy('workflow_rule_id')
            ->orderBy('workflow_rule_id')
            ->pluck('workflow_rule_id');
        $rulesWithGroups = DB::table('workflow_condition_groups')
            ->select('workflow_rule_id')
            ->distinct()
            ->pluck('workflow_rule_id');
        $rulesWithConditions = $rulesWithConditions
            ->merge($rulesWithGroups)
            ->unique()
            ->sort()
            ->values();

        foreach ($rulesWithConditions as $ruleId) {
            $ruleId = (int) $ruleId;
            $groups = DB::table('workflow_condition_groups')
                ->where('workflow_rule_id', $ruleId)
                ->orderBy('group_order')
                ->get(['id', 'workflow_rule_id', 'group_order'])
                ->map(static fn (object $row): array => (array) $row)
                ->all();
            $conditions = DB::table('workflow_rule_conditions')
                ->where('workflow_rule_id', $ruleId)
                ->orderBy('id')
                ->get(['id', 'workflow_rule_id', 'condition_group_id'])
                ->map(static fn (object $row): array => (array) $row)
                ->all();

            $plan = $this->planner->conditionGroupPlan($ruleId, $groups, $conditions);
            $this->throwPlanErrors("Workflow Rule {$ruleId} condition-group backfill", $plan['errors']);

            if ($plan['create_group_order'] !== null) {
                $groupId = DB::table('workflow_condition_groups')->insertGetId([
                    'workflow_rule_id' => $ruleId,
                    'group_order' => $plan['create_group_order'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $plan['condition_updates'] = array_column($conditions, 'id');
                $plan['group_id'] = (int) $groupId;
            }

            foreach ($plan['condition_updates'] as $conditionId) {
                DB::table('workflow_rule_conditions')
                    ->where('id', $conditionId)
                    ->whereNull('condition_group_id')
                    ->update(['condition_group_id' => $plan['group_id']]);
            }
        }
    }

    private function backfillUnambiguousFormSchemaPins(): void
    {
        $versions = DB::table('workflow_versions as versions')
            ->join('workflows', 'workflows.id', '=', 'versions.workflow_id')
            ->select(
                'versions.id',
                'versions.request_form_schema_version_id',
                'workflows.request_type_id'
            )
            ->orderBy('versions.id')
            ->get();

        $schemaVersions = DB::table('request_form_schema_versions as versions')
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

        foreach ($versions as $version) {
            if ($version->request_type_id === null) {
                throw new RuntimeException(
                    "Workflow Version {$version->id} belongs to a Workflow without a Request Type; reconcile it before retrying Migration 100."
                );
            }

            $requests = DB::table('workflow_instances as instances')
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

            $existingPin = $version->request_form_schema_version_id === null
                ? null
                : (int) $version->request_form_schema_version_id;
            $decision = $this->planner->schemaPinDecision(
                (int) $version->request_type_id,
                $existingPin,
                $requests,
                $schemaVersions
            );

            if ($existingPin !== null && ! $decision['safe']) {
                throw new RuntimeException(
                    "Workflow Version {$version->id} has a conflicting existing Form Schema Version pin ({$decision['reason']}); reconcile it before retrying Migration 100."
                );
            }
            if ($existingPin === null && $decision['safe']) {
                DB::table('workflow_versions')
                    ->where('id', $version->id)
                    ->whereNull('request_form_schema_version_id')
                    ->update([
                        'request_form_schema_version_id' => $decision['schema_version_id'],
                    ]);
            }
        }
    }

    private function backfillConditionFieldReferences(): void
    {
        $conditions = DB::table('workflow_rule_conditions as conditions')
            ->join(
                'workflow_rules as rules',
                'rules.id',
                '=',
                'conditions.workflow_rule_id'
            )
            ->join(
                'workflow_versions as versions',
                'versions.id',
                '=',
                'rules.workflow_version_id'
            )
            ->select(
                'conditions.id',
                'conditions.field_key',
                'conditions.request_form_field_id',
                'versions.id as workflow_version_id',
                'versions.request_form_schema_version_id'
            )
            ->orderBy('conditions.id')
            ->get();

        foreach ($conditions as $condition) {
            $schemaVersionId = $condition->request_form_schema_version_id === null
                ? null
                : (int) $condition->request_form_schema_version_id;

            if ($condition->request_form_field_id !== null) {
                $field = DB::table('request_form_fields')
                    ->where('id', $condition->request_form_field_id)
                    ->first();
                if (
                    ! $field
                    || $schemaVersionId === null
                    || (int) $field->request_form_schema_version_id !== $schemaVersionId
                    || $field->field_key !== $condition->field_key
                    || ! $field->is_conditionable
                    || $field->source !== 'INPUT'
                ) {
                    throw new RuntimeException(
                        "Condition {$condition->id} has a conflicting Form Field reference; reconcile it before retrying Migration 100."
                    );
                }

                continue;
            }

            if ($schemaVersionId === null) {
                continue;
            }

            $field = DB::table('request_form_fields')
                ->where('request_form_schema_version_id', $schemaVersionId)
                ->where('field_key', $condition->field_key)
                ->where('is_conditionable', true)
                ->where('source', 'INPUT')
                ->first(['id']);
            if (! $field) {
                throw new RuntimeException(
                    "Condition {$condition->id} cannot be matched to a conditionable input field in pinned schema {$schemaVersionId}; reconcile it before retrying Migration 100."
                );
            }

            DB::table('workflow_rule_conditions')
                ->where('id', $condition->id)
                ->whereNull('request_form_field_id')
                ->update(['request_form_field_id' => $field->id]);
        }
    }

    private function routeRows(int $workflowVersionId): array
    {
        return DB::table('approval_routes')
            ->where('workflow_version_id', $workflowVersionId)
            ->orderBy('id')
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
    }

    private function throwPlanErrors(string $operation, array $errors): void
    {
        if ($errors !== []) {
            throw new RuntimeException(
                "{$operation} stopped: ".implode(' ', $errors)
            );
        }
    }

    private function normalizeDefault(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return trim((string) $value, " ()'\"");
    }

    private function indexDefinitions(string $table): array
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $records = DB::select(
                'SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE, SEQ_IN_INDEX,
                        SUB_PART, INDEX_TYPE, COLLATION
                 FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                 ORDER BY INDEX_NAME, SEQ_IN_INDEX',
                [$table]
            );
            $indexes = [];

            foreach ($records as $record) {
                $name = (string) $record->INDEX_NAME;
                $indexes[$name] ??= [
                    'name' => $name,
                    'columns' => [],
                    'unique' => (int) $record->NON_UNIQUE === 0,
                    'type' => strtoupper((string) $record->INDEX_TYPE),
                    'has_prefix' => false,
                    'partial' => false,
                    'descending' => false,
                ];
                $indexes[$name]['columns'][] = (string) $record->COLUMN_NAME;
                $indexes[$name]['has_prefix'] = $indexes[$name]['has_prefix']
                    || $record->SUB_PART !== null;
                $indexes[$name]['descending'] = $indexes[$name]['descending']
                    || strtoupper((string) $record->COLLATION) === 'D';
            }

            return array_values($indexes);
        }

        $indexes = [];
        foreach (DB::select('PRAGMA index_list('.$this->quoteIdentifier($table).')') as $record) {
            $name = (string) $record->name;
            $columns = DB::select('PRAGMA index_xinfo('.$this->quoteIdentifier($name).')');
            $keyColumns = array_values(array_filter(
                $columns,
                static fn (object $column): bool => (int) $column->key === 1
            ));
            usort(
                $keyColumns,
                static fn (object $left, object $right): int => (int) $left->seqno <=> (int) $right->seqno
            );

            $indexes[] = [
                'name' => $name,
                'columns' => array_map(
                    static fn (object $column): string => (string) $column->name,
                    $keyColumns
                ),
                'unique' => (int) $record->unique === 1,
                'type' => 'BTREE',
                'has_prefix' => false,
                'partial' => (int) ($record->partial ?? 0) === 1,
                'descending' => count(array_filter(
                    $keyColumns,
                    static fn (object $column): bool => (int) $column->desc === 1
                )) > 0,
            ];
        }

        return $indexes;
    }

    private function foreignKeyDefinitions(string $table): array
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return Schema::getForeignKeys($table);
        }

        $records = DB::select(
            'SELECT k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_SCHEMA,
                    k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
                    k.ORDINAL_POSITION, r.DELETE_RULE, r.UPDATE_RULE
             FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE k
             JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
              AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
              AND r.TABLE_NAME = k.TABLE_NAME
             WHERE k.TABLE_SCHEMA = DATABASE()
               AND k.TABLE_NAME = ?
               AND k.REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION',
            [$table]
        );
        $foreignKeys = [];

        foreach ($records as $record) {
            $name = (string) $record->CONSTRAINT_NAME;
            $foreignKeys[$name] ??= [
                'name' => $name,
                'columns' => [],
                'foreign_schema' => (string) $record->REFERENCED_TABLE_SCHEMA,
                'foreign_table' => (string) $record->REFERENCED_TABLE_NAME,
                'foreign_columns' => [],
                'on_delete' => (string) $record->DELETE_RULE,
                'on_update' => (string) $record->UPDATE_RULE,
            ];
            $foreignKeys[$name]['columns'][] = (string) $record->COLUMN_NAME;
            $foreignKeys[$name]['foreign_columns'][] = (string) $record->REFERENCED_COLUMN_NAME;
        }

        return array_values($foreignKeys);
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
