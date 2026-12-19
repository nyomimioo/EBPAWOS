<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * MySQL commits DDL independently. After a partial failure, inspect
     * INFORMATION_SCHEMA and rerun; exact objects are skipped and mismatches fail.
     * This migration is forward-only because rollback could discard later data.
     */
    public function up(): void
    {
        $this->assertDriverSupported();
        $this->assertRequiredSchema();
        $this->assertLegacyRequestTypeUnique();

        $this->ensureColumn(
            'workflow_versions',
            'source_workflow_version_id',
            'int unsigned',
            'integer',
            fn (Blueprint $table) => $table->unsignedInteger('source_workflow_version_id')->nullable()
        );
        $this->ensureColumn(
            'workflow_versions',
            'published_by',
            'bigint unsigned',
            'integer',
            fn (Blueprint $table) => $table->unsignedBigInteger('published_by')->nullable()
        );
        $this->ensureColumn(
            'workflow_versions',
            'configuration_locked_at',
            'timestamp',
            'datetime',
            fn (Blueprint $table) => $table->timestamp('configuration_locked_at')->nullable()
        );
        $this->ensureColumn(
            'workflow_rule_sets',
            'workflow_version_id',
            'int unsigned',
            'integer',
            fn (Blueprint $table) => $table->unsignedInteger('workflow_version_id')->nullable()
        );
        $this->ensureColumn(
            'workflow_rules',
            'target_workflow_version_id',
            'int unsigned',
            'integer',
            fn (Blueprint $table) => $table->unsignedInteger('target_workflow_version_id')->nullable()
        );

        $this->ensureIndex(
            'workflow_versions',
            'workflow_versions_source_index',
            ['source_workflow_version_id'],
            false
        );
        $this->ensureIndex(
            'workflow_versions',
            'workflow_versions_published_by_index',
            ['published_by'],
            false
        );
        $this->ensureIndex(
            'workflow_rule_sets',
            'workflow_rule_sets_workflow_version_unique',
            ['workflow_version_id'],
            true
        );
        $this->ensureIndex(
            'workflow_rules',
            'workflow_rules_target_workflow_version_index',
            ['target_workflow_version_id'],
            false
        );

        $this->ensureForeignKey(
            'workflow_versions',
            'workflow_versions_source_workflow_version_fk',
            ['source_workflow_version_id'],
            'workflow_versions',
            ['id'],
            'RESTRICT'
        );
        $this->ensureForeignKey(
            'workflow_versions',
            'workflow_versions_published_by_fk',
            ['published_by'],
            'users',
            ['id'],
            'SET NULL'
        );
        $this->ensureForeignKey(
            'workflow_rule_sets',
            'workflow_rule_sets_workflow_version_fk',
            ['workflow_version_id'],
            'workflow_versions',
            ['id'],
            'RESTRICT'
        );
        $this->ensureForeignKey(
            'workflow_rules',
            'workflow_rules_target_workflow_version_fk',
            ['target_workflow_version_id'],
            'workflow_versions',
            ['id'],
            'RESTRICT'
        );
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Stage A is forward-only. Reconcile schema objects and rerun the migration; do not roll back its additive workflow metadata.'
        );
    }

    private function assertDriverSupported(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Stage A supports MySQL and SQLite only.');
        }
    }

    private function assertRequiredSchema(): void
    {
        foreach (['workflows', 'workflow_versions', 'workflow_rule_sets', 'workflow_rules', 'users'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Stage A requires the existing {$table} table.");
            }

            if (DB::connection()->getDriverName() === 'mysql') {
                $engine = DB::selectOne(
                    'SELECT ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                    [$table]
                );

                if ($engine === null || strtoupper((string) $engine->ENGINE) !== 'INNODB') {
                    throw new RuntimeException(
                        "Stage A requires {$table} to use InnoDB."
                    );
                }
            }
        }

        $this->assertColumnDefinition('workflows', 'id', 'int unsigned', 'integer', false, true);
        $this->assertColumnDefinition('workflow_versions', 'id', 'int unsigned', 'integer', false, true);
        $this->assertColumnDefinition('users', 'id', 'bigint unsigned', 'integer', false, true);
        $this->assertPrimaryKey('workflows', 'id');
        $this->assertPrimaryKey('workflow_versions', 'id');
        $this->assertPrimaryKey('users', 'id');
    }

    private function assertPrimaryKey(string $table, string $column): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->assertIndexDefinition($table, 'PRIMARY', [$column], true);

            return;
        }

        $primaryColumn = collect(DB::select('PRAGMA table_info('.$this->quoteIdentifier($table).')'))
            ->first(fn (object $record): bool => $record->name === $column && (int) $record->pk === 1
            );

        if ($primaryColumn === null) {
            throw new RuntimeException(
                "Stage A requires {$table}.{$column} to be a primary key."
            );
        }
    }

    private function assertLegacyRequestTypeUnique(): void
    {
        $this->assertIndexDefinition(
            'workflow_rule_sets',
            'workflow_rule_sets_request_type_id_unique',
            ['request_type_id'],
            true
        );
    }

    private function ensureColumn(
        string $table,
        string $column,
        string $mysqlType,
        string $sqliteType,
        callable $definition
    ): void {
        if ($this->columnDefinition($table, $column) !== null) {
            $this->assertColumnDefinition($table, $column, $mysqlType, $sqliteType, true);

            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($definition): void {
            $definition($blueprint);
        });

        $this->assertColumnDefinition($table, $column, $mysqlType, $sqliteType, true);
    }

    private function assertColumnDefinition(
        string $table,
        string $column,
        string $mysqlType,
        string $sqliteType,
        bool $nullable,
        bool $autoIncrement = false
    ): void {
        $actual = $this->columnDefinition($table, $column);

        if ($actual === null) {
            throw new RuntimeException("Expected column {$table}.{$column} does not exist.");
        }

        $expectedType = DB::connection()->getDriverName() === 'mysql'
            ? $mysqlType
            : $sqliteType;

        if (
            $actual['type'] !== strtolower($expectedType)
            || $actual['nullable'] !== $nullable
            || $actual['has_default']
        ) {
            throw new RuntimeException(sprintf(
                'Incompatible definition for %s.%s: expected %s %s with no default.',
                $table,
                $column,
                strtolower($expectedType),
                $nullable ? 'NULL' : 'NOT NULL'
            ));
        }

        self::assertExtraAttributes(
            DB::connection()->getDriverName(),
            $actual['extra'],
            $autoIncrement
        );
    }

    private function columnDefinition(string $table, string $column): ?array
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $record = DB::selectOne(
                'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            );

            if ($record === null) {
                return null;
            }

            return [
                'type' => strtolower((string) $record->COLUMN_TYPE),
                'nullable' => strtoupper((string) $record->IS_NULLABLE) === 'YES',
                'has_default' => $record->COLUMN_DEFAULT !== null,
                'extra' => strtolower(trim((string) $record->EXTRA)),
            ];
        }

        $record = collect(DB::select('PRAGMA table_xinfo('.$this->quoteIdentifier($table).')'))
            ->firstWhere('name', $column);

        if ($record === null) {
            return null;
        }

        return [
            'type' => strtolower((string) $record->type),
            'nullable' => (int) $record->notnull === 0 && (int) $record->pk === 0,
            'has_default' => $record->dflt_value !== null,
            'extra' => (int) $record->hidden === 0 ? '' : 'generated',
        ];
    }

    private static function assertExtraAttributes(
        string $driver,
        string $extra,
        bool $autoIncrement
    ): void {
        $expected = $driver === 'mysql' && $autoIncrement
            ? 'auto_increment'
            : '';

        if ($extra !== $expected) {
            throw new RuntimeException(sprintf(
                'Incompatible EXTRA metadata: expected %s, found %s.',
                $expected === '' ? 'no extra attributes' : $expected,
                $extra === '' ? 'none' : $extra
            ));
        }
    }

    private function ensureIndex(
        string $table,
        string $name,
        array $columns,
        bool $unique
    ): void {
        $existing = $this->indexDefinition($table, $name);

        if ($existing !== null) {
            $this->assertIndexDefinition($table, $name, $columns, $unique);

            return;
        }

        foreach ($this->indexNames($table) as $existingName) {
            $candidate = $this->indexDefinition($table, $existingName);

            if (
                $candidate !== null
                && $candidate['columns'] === $columns
                && $candidate['unique'] === $unique
                && $candidate['type'] === 'BTREE'
                && ! $candidate['has_prefix']
                && ! $candidate['partial']
                && ! $candidate['descending']
            ) {
                return;
            }
        }

        Schema::table($table, function (Blueprint $blueprint) use ($name, $columns, $unique): void {
            if ($unique) {
                $blueprint->unique($columns, $name);
            } else {
                $blueprint->index($columns, $name);
            }
        });

        $this->assertIndexDefinition($table, $name, $columns, $unique);
    }

    private function assertIndexDefinition(
        string $table,
        string $name,
        array $columns,
        bool $unique
    ): void {
        $actual = $this->indexDefinition($table, $name);

        if ($actual === null) {
            throw new RuntimeException("Expected index {$table}.{$name} does not exist.");
        }

        if (
            $actual['columns'] !== $columns
            || $actual['unique'] !== $unique
            || $actual['type'] !== 'BTREE'
            || $actual['has_prefix']
            || $actual['partial']
            || $actual['descending']
        ) {
            throw new RuntimeException(
                "Incompatible definition for index {$table}.{$name}; refusing to replace it."
            );
        }
    }

    private function indexNames(string $table): array
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            return collect(DB::select(
                'SELECT DISTINCT INDEX_NAME
                 FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            ))->pluck('INDEX_NAME')->all();
        }

        return collect(DB::select('PRAGMA index_list('.$this->quoteIdentifier($table).')'))
            ->pluck('name')
            ->all();
    }

    private function indexDefinition(string $table, string $name): ?array
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $records = DB::select(
                'SELECT COLUMN_NAME, NON_UNIQUE, SEQ_IN_INDEX, SUB_PART, INDEX_TYPE, COLLATION
                 FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?
                 ORDER BY SEQ_IN_INDEX',
                [$table, $name]
            );

            if ($records === []) {
                return null;
            }

            return [
                'columns' => array_map(
                    static fn (object $record): string => (string) $record->COLUMN_NAME,
                    $records
                ),
                'unique' => (int) $records[0]->NON_UNIQUE === 0,
                'type' => strtoupper((string) $records[0]->INDEX_TYPE),
                'has_prefix' => collect($records)->contains(
                    static fn (object $record): bool => $record->SUB_PART !== null
                ),
                'partial' => false,
                'descending' => collect($records)->contains(
                    static fn (object $record): bool => strtoupper((string) $record->COLLATION) === 'D'
                ),
            ];
        }

        $record = collect(DB::select('PRAGMA index_list('.$this->quoteIdentifier($table).')'))
            ->firstWhere('name', $name);

        if ($record === null) {
            return null;
        }

        $columns = collect(DB::select('PRAGMA index_xinfo('.$this->quoteIdentifier($name).')'))
            ->where('key', 1)
            ->sortBy('seqno')
            ->values();

        return [
            'columns' => $columns->map(
                static fn (object $column): string => (string) $column->name
            )->all(),
            'unique' => (int) $record->unique === 1,
            'type' => 'BTREE',
            'has_prefix' => false,
            'partial' => (int) ($record->partial ?? 0) === 1,
            'descending' => $columns->contains(
                static fn (object $column): bool => (int) $column->desc === 1
            ),
        ];
    }

    private function ensureForeignKey(
        string $table,
        string $name,
        array $columns,
        string $referencedTable,
        array $referencedColumns,
        string $onDelete
    ): void {
        $foreignKeys = $this->foreignKeyDefinitions($table);

        foreach ($foreignKeys as $foreignKey) {
            if ($foreignKey['name'] === $name || $foreignKey['columns'] === $columns) {
                $this->assertForeignKeyDefinition(
                    $table,
                    $name,
                    $foreignKey,
                    $columns,
                    $referencedTable,
                    $referencedColumns,
                    $onDelete
                );

                return;
            }
        }

        Schema::table($table, function (Blueprint $blueprint) use (
            $name,
            $columns,
            $referencedTable,
            $referencedColumns,
            $onDelete
        ): void {
            $foreign = $blueprint->foreign($columns, $name)
                ->references($referencedColumns)
                ->on($referencedTable);

            if ($onDelete === 'SET NULL') {
                $foreign->nullOnDelete();
            } else {
                $foreign->restrictOnDelete();
            }
        });

        $created = collect($this->foreignKeyDefinitions($table))
            ->first(fn (array $foreignKey): bool => $foreignKey['name'] === $name || $foreignKey['columns'] === $columns
            );

        if ($created === null) {
            throw new RuntimeException("Failed to create foreign key {$table}.{$name}.");
        }

        $this->assertForeignKeyDefinition(
            $table,
            $name,
            $created,
            $columns,
            $referencedTable,
            $referencedColumns,
            $onDelete
        );
    }

    private function assertForeignKeyDefinition(
        string $table,
        string $name,
        array $actual,
        array $columns,
        string $referencedTable,
        array $referencedColumns,
        string $onDelete
    ): void {
        if (
            $actual['columns'] !== $columns
            || $actual['referenced_table'] !== $referencedTable
            || (
                DB::connection()->getDriverName() === 'mysql'
                && strcasecmp(
                    (string) $actual['referenced_schema'],
                    (string) DB::connection()->getDatabaseName()
                ) !== 0
            )
            || $actual['referenced_columns'] !== $referencedColumns
            || $this->normalizeAction($actual['on_delete']) !== $this->normalizeAction($onDelete)
            || $this->normalizeAction($actual['on_update']) !== $this->normalizeAction('NO ACTION')
        ) {
            throw new RuntimeException(
                "Incompatible definition for foreign key {$table}.{$name}; refusing to replace it."
            );
        }
    }

    private function foreignKeyDefinitions(string $table): array
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $records = DB::select(
                'SELECT k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_SCHEMA,
                        k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
                        r.DELETE_RULE, r.UPDATE_RULE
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

            return collect($records)
                ->groupBy('CONSTRAINT_NAME')
                ->map(static function ($group): array {
                    $first = $group->first();

                    return [
                        'name' => (string) $first->CONSTRAINT_NAME,
                        'columns' => $group->pluck('COLUMN_NAME')->map(
                            static fn ($column): string => (string) $column
                        )->all(),
                        'referenced_table' => (string) $first->REFERENCED_TABLE_NAME,
                        'referenced_schema' => (string) $first->REFERENCED_TABLE_SCHEMA,
                        'referenced_columns' => $group->pluck('REFERENCED_COLUMN_NAME')->map(
                            static fn ($column): string => (string) $column
                        )->all(),
                        'on_delete' => strtoupper((string) $first->DELETE_RULE),
                        'on_update' => strtoupper((string) $first->UPDATE_RULE),
                    ];
                })
                ->values()
                ->all();
        }

        return collect(DB::select('PRAGMA foreign_key_list('.$this->quoteIdentifier($table).')'))
            ->groupBy('id')
            ->map(static function ($group): array {
                $ordered = $group->sortBy('seq');
                $first = $ordered->first();

                return [
                    'name' => null,
                    'columns' => $ordered->pluck('from')->map(
                        static fn ($column): string => (string) $column
                    )->all(),
                    'referenced_table' => (string) $first->table,
                    'referenced_schema' => null,
                    'referenced_columns' => $ordered->pluck('to')->map(
                        static fn ($column): string => (string) $column
                    )->all(),
                    'on_delete' => strtoupper((string) $first->on_delete),
                    'on_update' => strtoupper((string) $first->on_update),
                ];
            })
            ->values()
            ->all();
    }

    private function normalizeAction(string $action): string
    {
        $action = strtoupper($action);

        if (
            DB::connection()->getDriverName() === 'mysql'
            && in_array($action, ['NO ACTION', 'RESTRICT'], true)
        ) {
            return 'RESTRICT';
        }

        return $action;
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
};
