<?php

namespace App\Support\Database;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class RequestFormSchemaMigrationRecovery
{
    private MigrationSchemaRecoveryPlanner $planner;

    public function __construct()
    {
        $this->planner = new MigrationSchemaRecoveryPlanner;
    }

    public function ensureFormSchemaTables(): void
    {
        $this->assertSupportedDriver();
        foreach (['request_types', 'users'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException(
                    "Migration 080 requires {$table}; apply its prerequisite migration before retrying."
                );
            }
            $this->assertInnoDb($table);
            $this->assertPrimaryKey($table, 'id');
        }

        foreach ($this->tableDefinitions() as $name => $definition) {
            $this->ensureTable(
                $name,
                $definition['create'],
                $definition['columns'],
                $definition['indexes'],
                $definition['foreign_keys']
            );
        }
    }

    public function ensureRequestSchemaPin(): void
    {
        $this->assertSupportedDriver();
        if (! Schema::hasTable('requests')) {
            throw new RuntimeException(
                'Migration 090 requires requests; apply its prerequisite migration before retrying.'
            );
        }
        if (! Schema::hasTable('request_form_schema_versions')) {
            throw new RuntimeException(
                'Migration 090 requires request_form_schema_versions from migration 080; apply or reconcile migration 080 before retrying.'
            );
        }
        $this->assertInnoDb('requests');
        $this->assertPrimaryKey('requests', 'id');
        $this->assertInnoDb('request_form_schema_versions');
        $this->assertPrimaryKey('request_form_schema_versions', 'id');

        $column = 'request_form_schema_version_id';
        if (! Schema::hasColumn('requests', $column)) {
            Schema::table('requests', static function (Blueprint $table) use ($column): void {
                $table->unsignedInteger($column)->nullable();
            });
        }

        $this->assertColumn('requests', $column, [
            'mysql' => 'int unsigned',
            'sqlite' => 'integer',
            'nullable' => true,
            'default' => null,
        ]);
        $this->ensureIndex(
            'requests',
            'requests_rfs_version_index',
            [$column],
            false
        );
        $this->ensureForeignKey(
            'requests',
            'requests_rfs_version_fk',
            [$column],
            'request_form_schema_versions',
            ['id'],
            'RESTRICT'
        );
    }

    private function ensureTable(
        string $name,
        Closure $create,
        array $columns,
        array $indexes,
        array $foreignKeys
    ): void {
        $this->assertDeclaredForeignKeyTypes($name, $columns, $foreignKeys);
        if (! Schema::hasTable($name)) {
            Schema::create($name, $create);
        }

        $disposition = $this->planner->tableDisposition(
            $name,
            true,
            Schema::getColumns($name),
            $columns,
            DB::connection()->getDriverName()
        );
        if ($disposition !== 'present') {
            throw new RuntimeException("Migration 080 could not verify table {$name}.");
        }

        $this->assertPrimaryKey($name, 'id');
        $this->assertInnoDb($name);

        foreach ($indexes as $index) {
            $this->ensureIndex(
                $name,
                $index['name'],
                $index['columns'],
                $index['unique']
            );
        }

        foreach ($foreignKeys as $foreignKey) {
            $this->ensureForeignKey(
                $name,
                $foreignKey['name'],
                $foreignKey['columns'],
                $foreignKey['foreign_table'],
                $foreignKey['foreign_columns'],
                $foreignKey['on_delete']
            );
        }
    }

    private function assertSupportedDriver(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Request Form Schema migration recovery supports MySQL and SQLite only.');
        }
    }

    private function assertDeclaredForeignKeyTypes(
        string $table,
        array $columns,
        array $foreignKeys
    ): void {
        $driver = DB::connection()->getDriverName();
        foreach ($foreignKeys as $foreignKey) {
            if (! Schema::hasTable($foreignKey['foreign_table'])) {
                throw new RuntimeException(
                    "Migration 080 requires referenced table {$foreignKey['foreign_table']} before creating {$table}."
                );
            }
            $this->assertInnoDb($foreignKey['foreign_table']);
            $referencedColumns = collect(Schema::getColumns($foreignKey['foreign_table']))
                ->keyBy('name');

            foreach ($foreignKey['columns'] as $index => $column) {
                $expectedType = strtolower((string) $columns[$column][$driver]);
                $referenced = $referencedColumns->get($foreignKey['foreign_columns'][$index]);
                if (
                    $referenced === null
                    || strtolower((string) $referenced['type']) !== $expectedType
                ) {
                    throw new RuntimeException(
                        "Migration 080 cannot create foreign key {$table}.{$foreignKey['name']}; referenced column definitions are incompatible."
                    );
                }
            }
        }
    }

    private function assertColumn(string $table, string $column, array $expected): void
    {
        $actual = collect(Schema::getColumns($table))
            ->firstWhere('name', $column);
        if ($this->planner->columnDisposition(
            $table,
            $column,
            $actual,
            $expected,
            DB::connection()->getDriverName()
        ) !== 'present') {
            throw new RuntimeException(
                "Migration 090 could not add requests.{$column}; reconcile the table before retrying."
            );
        }
    }

    private function ensureIndex(
        string $table,
        string $name,
        array $columns,
        bool $unique
    ): void {
        if ($this->planner->indexDisposition(
            $this->indexDefinitions($table),
            $name,
            $columns,
            $unique
        ) === 'present') {
            return;
        }

        if ($unique && $this->hasDuplicateIndexValues($table, $columns)) {
            throw new RuntimeException(
                "Cannot create unique index {$table}.{$name}; existing data contains duplicate key values."
            );
        }

        Schema::table($table, static function (Blueprint $blueprint) use (
            $name,
            $columns,
            $unique
        ): void {
            if ($unique) {
                $blueprint->unique($columns, $name);
            } else {
                $blueprint->index($columns, $name);
            }
        });

        if ($this->planner->indexDisposition(
            $this->indexDefinitions($table),
            $name,
            $columns,
            $unique
        ) !== 'present') {
            throw new RuntimeException(
                "Migration recovery could not verify index {$table}.{$name} after creation."
            );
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
        $foreignSchema = DB::connection()->getDriverName() === 'mysql'
            ? DB::connection()->getDatabaseName()
            : null;
        if ($this->planner->foreignKeyDisposition(
            $this->foreignKeyDefinitions($table),
            $name,
            $columns,
            $foreignTable,
            $foreignColumns,
            $onDelete,
            $foreignSchema
        ) === 'present') {
            return;
        }

        if (! Schema::hasTable($foreignTable)) {
            throw new RuntimeException(
                "Cannot add foreign key {$table}.{$name}; referenced table {$foreignTable} is missing."
            );
        }
        $this->assertInnoDb($foreignTable);
        if ($foreignColumns === ['id']) {
            $this->assertPrimaryKey($foreignTable, 'id');
        }
        $this->assertForeignKeyColumnTypes($table, $columns, $foreignTable, $foreignColumns, $name);
        $this->assertNoOrphanReferences($table, $columns, $foreignTable, $foreignColumns, $name);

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

        if ($this->planner->foreignKeyDisposition(
            $this->foreignKeyDefinitions($table),
            $name,
            $columns,
            $foreignTable,
            $foreignColumns,
            $onDelete,
            $foreignSchema
        ) !== 'present') {
            throw new RuntimeException(
                "Migration recovery could not verify foreign key {$table}.{$name} after creation."
            );
        }
    }

    private function assertForeignKeyColumnTypes(
        string $table,
        array $columns,
        string $foreignTable,
        array $foreignColumns,
        string $name
    ): void {
        if (count($columns) !== count($foreignColumns)) {
            throw new RuntimeException(
                "Foreign key {$table}.{$name} has a different number of local and referenced columns."
            );
        }

        $localColumns = collect(Schema::getColumns($table))->keyBy('name');
        $referencedColumns = collect(Schema::getColumns($foreignTable))->keyBy('name');
        foreach ($columns as $index => $column) {
            $local = $localColumns->get($column);
            $referenced = $referencedColumns->get($foreignColumns[$index]);
            if (
                $local === null
                || $referenced === null
                || strtolower((string) $local['type']) !== strtolower((string) $referenced['type'])
            ) {
                throw new RuntimeException(
                    "Foreign key {$table}.{$name} has incompatible or missing referenced column definitions."
                );
            }
        }
    }

    private function assertNoOrphanReferences(
        string $table,
        array $columns,
        string $foreignTable,
        array $foreignColumns,
        string $name
    ): void {
        if (count($columns) !== 1 || count($foreignColumns) !== 1) {
            throw new RuntimeException(
                "Migration recovery cannot validate composite foreign key {$table}.{$name}."
            );
        }

        $column = $columns[0];
        $foreignColumn = $foreignColumns[0];
        $hasOrphan = DB::table($table)
            ->whereNotNull($column)
            ->whereNotExists(static function ($query) use (
                $table,
                $column,
                $foreignTable,
                $foreignColumn
            ): void {
                $query->selectRaw('1')
                    ->from($foreignTable)
                    ->whereColumn($foreignTable.'.'.$foreignColumn, '=', $table.'.'.$column);
            })
            ->exists();
        if ($hasOrphan) {
            throw new RuntimeException(
                "Cannot add foreign key {$table}.{$name}; existing non-null references have no matching {$foreignTable}.{$foreignColumn} row."
            );
        }
    }

    private function hasDuplicateIndexValues(string $table, array $columns): bool
    {
        return DB::table($table)
            ->select($columns)
            ->groupBy($columns)
            ->havingRaw('COUNT(*) > 1')
            ->exists();
    }

    private function assertPrimaryKey(string $table, string $column): void
    {
        $primary = collect(Schema::getIndexes($table))->first(
            static fn (array $index): bool => (bool) ($index['primary'] ?? false)
        );
        if ($primary === null || ($primary['columns'] ?? []) !== [$column]) {
            throw new RuntimeException(
                "Existing table {$table} has an incompatible primary key; expected {$column}."
            );
        }
    }

    private function assertInnoDb(string $table): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $engine = DB::selectOne(
            'SELECT ENGINE FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
        if ($engine === null || strtoupper((string) $engine->ENGINE) !== 'INNODB') {
            throw new RuntimeException(
                "Migration recovery requires {$table} to use InnoDB for foreign-key safety."
            );
        }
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
        if (DB::connection()->getDriverName() === 'mysql') {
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

        $foreignKeys = [];
        foreach (DB::select('PRAGMA foreign_key_list('.$this->quoteIdentifier($table).')') as $record) {
            $id = (string) $record->id;
            $foreignKeys[$id] ??= [
                'name' => $id,
                'columns' => [],
                'foreign_table' => (string) $record->table,
                'foreign_columns' => [],
                'on_delete' => (string) $record->on_delete,
                'on_update' => (string) $record->on_update,
            ];
            $foreignKeys[$id]['columns'][(int) $record->seq] = (string) $record->from;
            $foreignKeys[$id]['foreign_columns'][(int) $record->seq] = (string) $record->to;
        }
        foreach ($foreignKeys as &$foreignKey) {
            ksort($foreignKey['columns']);
            ksort($foreignKey['foreign_columns']);
            $foreignKey['columns'] = array_values($foreignKey['columns']);
            $foreignKey['foreign_columns'] = array_values($foreignKey['foreign_columns']);
        }
        unset($foreignKey);

        return array_values($foreignKeys);
    }

    private function tableDefinitions(): array
    {
        return [
            'request_form_schemas' => [
                'columns' => [
                    'id' => $this->column('int unsigned', 'integer', false, null, true),
                    'request_type_id' => $this->column('int unsigned', 'integer', false),
                    'created_at' => $this->column('timestamp', 'datetime', true),
                    'updated_at' => $this->column('timestamp', 'datetime', true),
                ],
                'create' => static function (Blueprint $table): void {
                    if (DB::connection()->getDriverName() === 'mysql') {
                        $table->engine = 'InnoDB';
                    }
                    $table->increments('id');
                    $table->unsignedInteger('request_type_id')->unique('rfs_request_type_uq');
                    $table->timestamps();
                    $table->foreign('request_type_id')
                        ->references('id')
                        ->on('request_types')
                        ->restrictOnDelete();
                },
                'indexes' => [
                    ['name' => 'rfs_request_type_uq', 'columns' => ['request_type_id'], 'unique' => true],
                ],
                'foreign_keys' => [
                    [
                        'name' => 'request_form_schemas_request_type_id_foreign',
                        'columns' => ['request_type_id'],
                        'foreign_table' => 'request_types',
                        'foreign_columns' => ['id'],
                        'on_delete' => 'RESTRICT',
                    ],
                ],
            ],
            'request_form_schema_versions' => [
                'columns' => [
                    'id' => $this->column('int unsigned', 'integer', false, null, true),
                    'request_form_schema_id' => $this->column('int unsigned', 'integer', false),
                    'version_number' => $this->column('int unsigned', 'integer', false),
                    'status' => $this->column('varchar(16)', 'varchar', false, 'DRAFT'),
                    'created_by' => $this->column('bigint unsigned', 'integer', true),
                    'published_by' => $this->column('bigint unsigned', 'integer', true),
                    'published_at' => $this->column('timestamp', 'datetime', true),
                    'created_at' => $this->column('timestamp', 'datetime', true),
                    'updated_at' => $this->column('timestamp', 'datetime', true),
                ],
                'create' => static function (Blueprint $table): void {
                    if (DB::connection()->getDriverName() === 'mysql') {
                        $table->engine = 'InnoDB';
                    }
                    $table->increments('id');
                    $table->unsignedInteger('request_form_schema_id');
                    $table->unsignedInteger('version_number');
                    $table->string('status', 16)->default('DRAFT');
                    $table->unsignedBigInteger('created_by')->nullable();
                    $table->unsignedBigInteger('published_by')->nullable();
                    $table->timestamp('published_at')->nullable();
                    $table->timestamps();
                    $table->unique(['request_form_schema_id', 'version_number'], 'rfsv_schema_version_uq');
                    $table->index(['request_form_schema_id', 'status'], 'rfsv_schema_status_idx');
                    $table->foreign('request_form_schema_id')
                        ->references('id')
                        ->on('request_form_schemas')
                        ->restrictOnDelete();
                    $table->foreign('created_by')
                        ->references('id')
                        ->on('users')
                        ->nullOnDelete();
                    $table->foreign('published_by')
                        ->references('id')
                        ->on('users')
                        ->nullOnDelete();
                },
                'indexes' => [
                    ['name' => 'rfsv_schema_version_uq', 'columns' => ['request_form_schema_id', 'version_number'], 'unique' => true],
                    ['name' => 'rfsv_schema_status_idx', 'columns' => ['request_form_schema_id', 'status'], 'unique' => false],
                ],
                'foreign_keys' => [
                    [
                        'name' => 'request_form_schema_versions_request_form_schema_id_foreign',
                        'columns' => ['request_form_schema_id'],
                        'foreign_table' => 'request_form_schemas',
                        'foreign_columns' => ['id'],
                        'on_delete' => 'RESTRICT',
                    ],
                    [
                        'name' => 'request_form_schema_versions_created_by_foreign',
                        'columns' => ['created_by'],
                        'foreign_table' => 'users',
                        'foreign_columns' => ['id'],
                        'on_delete' => 'SET NULL',
                    ],
                    [
                        'name' => 'request_form_schema_versions_published_by_foreign',
                        'columns' => ['published_by'],
                        'foreign_table' => 'users',
                        'foreign_columns' => ['id'],
                        'on_delete' => 'SET NULL',
                    ],
                ],
            ],
            'request_form_fields' => [
                'columns' => [
                    'id' => $this->column('int unsigned', 'integer', false, null, true),
                    'request_form_schema_version_id' => $this->column('int unsigned', 'integer', false),
                    'field_key' => $this->column('varchar(80)', 'varchar', false),
                    'label' => $this->column('varchar(150)', 'varchar', false),
                    'field_type' => $this->column('varchar(32)', 'varchar', false),
                    'sort_order' => $this->column('int unsigned', 'integer', false),
                    'is_required' => $this->column('tinyint(1)', 'integer', false, '0'),
                    'is_conditionable' => $this->column('tinyint(1)', 'integer', false, '0'),
                    'source' => $this->column('varchar(16)', 'varchar', false, 'INPUT'),
                    'calculator_key' => $this->column('varchar(100)', 'varchar', true),
                    'validation_config' => $this->column('json', 'text', true),
                    'created_at' => $this->column('timestamp', 'datetime', true),
                    'updated_at' => $this->column('timestamp', 'datetime', true),
                ],
                'create' => static function (Blueprint $table): void {
                    if (DB::connection()->getDriverName() === 'mysql') {
                        $table->engine = 'InnoDB';
                    }
                    $table->increments('id');
                    $table->unsignedInteger('request_form_schema_version_id');
                    $table->string('field_key', 80);
                    $table->string('label', 150);
                    $table->string('field_type', 32);
                    $table->unsignedInteger('sort_order');
                    $table->boolean('is_required')->default(false);
                    $table->boolean('is_conditionable')->default(false);
                    $table->string('source', 16)->default('INPUT');
                    $table->string('calculator_key', 100)->nullable();
                    $table->json('validation_config')->nullable();
                    $table->timestamps();
                    $table->unique(['request_form_schema_version_id', 'field_key'], 'rff_version_key_uq');
                    $table->unique(['request_form_schema_version_id', 'sort_order'], 'rff_version_order_uq');
                    $table->foreign('request_form_schema_version_id')
                        ->references('id')
                        ->on('request_form_schema_versions')
                        ->restrictOnDelete();
                },
                'indexes' => [
                    ['name' => 'rff_version_key_uq', 'columns' => ['request_form_schema_version_id', 'field_key'], 'unique' => true],
                    ['name' => 'rff_version_order_uq', 'columns' => ['request_form_schema_version_id', 'sort_order'], 'unique' => true],
                ],
                'foreign_keys' => [
                    [
                        'name' => 'request_form_fields_request_form_schema_version_id_foreign',
                        'columns' => ['request_form_schema_version_id'],
                        'foreign_table' => 'request_form_schema_versions',
                        'foreign_columns' => ['id'],
                        'on_delete' => 'RESTRICT',
                    ],
                ],
            ],
            'request_form_field_options' => [
                'columns' => [
                    'id' => $this->column('int unsigned', 'integer', false, null, true),
                    'request_form_field_id' => $this->column('int unsigned', 'integer', false),
                    'option_value' => $this->column('varchar(100)', 'varchar', false),
                    'label' => $this->column('varchar(150)', 'varchar', false),
                    'sort_order' => $this->column('int unsigned', 'integer', false),
                    'is_active' => $this->column('tinyint(1)', 'integer', false, '1'),
                    'created_at' => $this->column('timestamp', 'datetime', true),
                    'updated_at' => $this->column('timestamp', 'datetime', true),
                ],
                'create' => static function (Blueprint $table): void {
                    if (DB::connection()->getDriverName() === 'mysql') {
                        $table->engine = 'InnoDB';
                    }
                    $table->increments('id');
                    $table->unsignedInteger('request_form_field_id');
                    $table->string('option_value', 100);
                    $table->string('label', 150);
                    $table->unsignedInteger('sort_order');
                    $table->boolean('is_active')->default(true);
                    $table->timestamps();
                    $table->unique(['request_form_field_id', 'option_value'], 'rffo_field_value_uq');
                    $table->unique(['request_form_field_id', 'sort_order'], 'rffo_field_order_uq');
                    $table->foreign('request_form_field_id')
                        ->references('id')
                        ->on('request_form_fields')
                        ->restrictOnDelete();
                },
                'indexes' => [
                    ['name' => 'rffo_field_value_uq', 'columns' => ['request_form_field_id', 'option_value'], 'unique' => true],
                    ['name' => 'rffo_field_order_uq', 'columns' => ['request_form_field_id', 'sort_order'], 'unique' => true],
                ],
                'foreign_keys' => [
                    [
                        'name' => 'request_form_field_options_request_form_field_id_foreign',
                        'columns' => ['request_form_field_id'],
                        'foreign_table' => 'request_form_fields',
                        'foreign_columns' => ['id'],
                        'on_delete' => 'RESTRICT',
                    ],
                ],
            ],
        ];
    }

    private function column(
        string $mysql,
        string $sqlite,
        bool $nullable,
        ?string $default = null,
        bool $autoIncrement = false
    ): array {
        return [
            'mysql' => $mysql,
            'sqlite' => $sqlite,
            'nullable' => $nullable,
            'default' => $default,
            'auto_increment' => $autoIncrement,
        ];
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
