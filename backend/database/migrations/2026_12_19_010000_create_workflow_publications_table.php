<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * MySQL commits DDL independently. Parent indexes are guarded individually;
     * the publication table is created with all of its objects in one DDL.
     * Reconcile INFORMATION_SCHEMA after failure and rerun; never drop objects.
     */
    public function up(): void
    {
        $this->assertSupportedDriver();
        $this->assertParentSchema();

        $this->ensureParentIndex(
            'workflows',
            'workflows_request_type_id_id_unique',
            ['request_type_id', 'id']
        );
        $this->ensureParentIndex(
            'workflow_versions',
            'workflow_versions_workflow_id_id_unique',
            ['workflow_id', 'id']
        );

        if (Schema::hasTable('workflow_publications')) {
            $this->assertExistingPublicationTable();

            return;
        }

        Schema::create('workflow_publications', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id');
            $table->unsignedInteger('workflow_id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamp('published_at')->useCurrent();
            $table->timestamp('superseded_at')->nullable();
            $table->unsignedInteger('active_request_type_id')
                ->nullable()
                ->storedAs('CASE WHEN superseded_at IS NULL THEN request_type_id ELSE NULL END');
            if (DB::connection()->getDriverName() === 'mysql') {
                $table->engine = 'InnoDB';
            }

            $table->index(
                ['request_type_id', 'workflow_id'],
                'workflow_publications_request_workflow_index'
            );
            $table->index(
                ['workflow_id', 'workflow_version_id'],
                'workflow_publications_workflow_version_index'
            );
            $table->index('published_by', 'workflow_publications_published_by_index');
            $table->unique(
                'active_request_type_id',
                'workflow_publications_active_request_type_unique'
            );

            $table->foreign(
                ['request_type_id', 'workflow_id'],
                'workflow_publications_request_workflow_fk'
            )
                ->references(['request_type_id', 'id'])
                ->on('workflows')
                ->restrictOnDelete();

            $table->foreign(
                ['workflow_id', 'workflow_version_id'],
                'workflow_publications_workflow_version_fk'
            )
                ->references(['workflow_id', 'id'])
                ->on('workflow_versions')
                ->restrictOnDelete();

            $table->foreign('published_by', 'workflow_publications_published_by_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        $this->assertExistingPublicationTable();
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Workflow publication schema is forward-only. Reconcile schema objects; do not drop publication history or parent indexes.'
        );
    }

    private function assertSupportedDriver(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Workflow publications support MySQL and SQLite only.');
        }
    }

    private function assertParentSchema(): void
    {
        foreach (['request_types', 'workflows', 'workflow_versions', 'users'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Workflow publications require the existing {$table} table.");
            }

            if (DB::connection()->getDriverName() === 'mysql') {
                $engine = DB::selectOne(
                    'SELECT ENGINE FROM INFORMATION_SCHEMA.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                    [$table]
                );

                if ($engine === null || strtoupper((string) $engine->ENGINE) !== 'INNODB') {
                    throw new RuntimeException("Workflow publications require {$table} to use InnoDB.");
                }
            }
        }

        $this->assertParentColumn('request_types', 'id', 'int unsigned', 'integer', true);
        $this->assertParentColumn('workflows', 'request_type_id', 'int unsigned', 'integer');
        $this->assertParentColumn('workflows', 'id', 'int unsigned', 'integer', true);
        $this->assertParentColumn('workflow_versions', 'workflow_id', 'int unsigned', 'integer');
        $this->assertParentColumn('workflow_versions', 'id', 'int unsigned', 'integer', true);
        $this->assertParentColumn('users', 'id', 'bigint unsigned', 'integer', true);

        foreach ([
            ['request_types', 'id'],
            ['workflows', 'id'],
            ['workflow_versions', 'id'],
            ['users', 'id'],
        ] as [$table, $column]) {
            $this->assertPrimaryKey($table, $column);
        }

        $this->assertForeignKey(
            'workflows',
            ['request_type_id'],
            'request_types',
            ['id'],
            'NO ACTION'
        );
        $this->assertForeignKey(
            'workflow_versions',
            ['workflow_id'],
            'workflows',
            ['id'],
            'CASCADE'
        );
    }

    private function assertParentColumn(
        string $table,
        string $column,
        string $mysqlType,
        string $sqliteType,
        bool $autoIncrement = false
    ): void {
        if (DB::connection()->getDriverName() === 'mysql') {
            $record = DB::selectOne(
                'SELECT COLUMN_TYPE, IS_NULLABLE, EXTRA
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            );

            if (
                $record === null
                || strtolower((string) $record->COLUMN_TYPE) !== $mysqlType
                || strtoupper((string) $record->IS_NULLABLE) !== 'NO'
                || strtolower(trim((string) $record->EXTRA)) !== ($autoIncrement ? 'auto_increment' : '')
            ) {
                throw new RuntimeException(
                    "Incompatible parent column {$table}.{$column}; expected {$mysqlType} NOT NULL."
                );
            }

            return;
        }

        $record = collect(DB::select('PRAGMA table_info('.$this->quoteIdentifier($table).')'))
            ->firstWhere('name', $column);

        if (
            $record === null
            || strtolower((string) $record->type) !== $sqliteType
            || ((int) $record->notnull === 0 && (int) $record->pk === 0)
        ) {
            throw new RuntimeException(
                "Incompatible parent column {$table}.{$column}; expected {$sqliteType} NOT NULL."
            );
        }
    }

    private function assertPrimaryKey(string $table, string $column): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->assertIndex($table, 'PRIMARY', [$column], true);

            return;
        }

        $primary = collect(DB::select('PRAGMA table_info('.$this->quoteIdentifier($table).')'))
            ->first(fn (object $record): bool => $record->name === $column && (int) $record->pk === 1);

        if ($primary === null) {
            throw new RuntimeException("Workflow publications require {$table}.{$column} to be a primary key.");
        }
    }

    private function ensureParentIndex(string $table, string $name, array $columns): void
    {
        $named = $this->indexDefinition($table, $name);

        if ($named !== null) {
            $this->assertIndex($table, $name, $columns, true);

            return;
        }

        foreach ($this->indexNames($table) as $existingName) {
            $index = $this->indexDefinition($table, $existingName);

            if (
                $index !== null
                && $index['columns'] === $columns
                && $index['unique']
                && $index['type'] === 'BTREE'
                && ! $index['has_prefix']
                && ! $index['partial']
                && ! $index['descending']
            ) {
                return;
            }
        }

        Schema::table($table, function (Blueprint $blueprint) use ($name, $columns): void {
            $blueprint->unique($columns, $name);
        });

        $this->assertIndex($table, $name, $columns, true);
    }

    private function assertIndex(string $table, string $name, array $columns, bool $unique): void
    {
        $actual = $this->indexDefinition($table, $name);

        if (
            $actual === null
            || $actual['columns'] !== $columns
            || $actual['unique'] !== $unique
            || $actual['type'] !== 'BTREE'
            || $actual['has_prefix']
            || $actual['partial']
            || $actual['descending']
        ) {
            throw new RuntimeException("Incompatible or missing index {$table}.{$name}.");
        }
    }

    private function indexNames(string $table): array
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            return collect(DB::select(
                'SELECT DISTINCT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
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
                'columns' => array_map(static fn (object $record): string => (string) $record->COLUMN_NAME, $records),
                'unique' => (int) $records[0]->NON_UNIQUE === 0,
                'type' => strtoupper((string) $records[0]->INDEX_TYPE),
                'has_prefix' => collect($records)->contains(static fn (object $record): bool => $record->SUB_PART !== null),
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
            'columns' => $columns->map(static fn (object $column): string => (string) $column->name)->all(),
            'unique' => (int) $record->unique === 1,
            'type' => 'BTREE',
            'has_prefix' => false,
            'partial' => (int) ($record->partial ?? 0) === 1,
            'descending' => $columns->contains(static fn (object $column): bool => (int) $column->desc === 1),
        ];
    }

    private function assertExistingPublicationTable(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            $engine = DB::selectOne(
                'SELECT ENGINE FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                ['workflow_publications']
            );

            if ($engine === null || strtoupper((string) $engine->ENGINE) !== 'INNODB') {
                throw new RuntimeException('workflow_publications must use InnoDB.');
            }
        }

        foreach ([
            ['id', 'int unsigned', 'integer', false, 'auto_increment'],
            ['request_type_id', 'int unsigned', 'integer', false, ''],
            ['workflow_id', 'int unsigned', 'integer', false, ''],
            ['workflow_version_id', 'int unsigned', 'integer', false, ''],
            ['published_by', 'bigint unsigned', 'integer', true, ''],
            ['published_at', 'timestamp', 'datetime', false, 'default_generated'],
            ['superseded_at', 'timestamp', 'datetime', true, ''],
            ['active_request_type_id', 'int unsigned', 'integer', true, 'stored generated'],
        ] as [$column, $mysqlType, $sqliteType, $nullable, $mysqlExtra]) {
            $this->assertPublicationColumn($column, $mysqlType, $sqliteType, $nullable, $mysqlExtra);
        }

        $this->assertPrimaryKey('workflow_publications', 'id');
        $this->assertGeneratedExpression();

        foreach ([
            ['workflow_publications_request_workflow_index', ['request_type_id', 'workflow_id'], false],
            ['workflow_publications_workflow_version_index', ['workflow_id', 'workflow_version_id'], false],
            ['workflow_publications_published_by_index', ['published_by'], false],
            ['workflow_publications_active_request_type_unique', ['active_request_type_id'], true],
        ] as [$name, $columns, $unique]) {
            $this->assertIndex('workflow_publications', $name, $columns, $unique);
        }

        $this->assertForeignKey(
            'workflow_publications',
            ['request_type_id', 'workflow_id'],
            'workflows',
            ['request_type_id', 'id'],
            'RESTRICT'
        );
        $this->assertForeignKey(
            'workflow_publications',
            ['workflow_id', 'workflow_version_id'],
            'workflow_versions',
            ['workflow_id', 'id'],
            'RESTRICT'
        );
        $this->assertForeignKey(
            'workflow_publications',
            ['published_by'],
            'users',
            ['id'],
            'SET NULL'
        );
    }

    private function assertPublicationColumn(
        string $column,
        string $mysqlType,
        string $sqliteType,
        bool $nullable,
        string $mysqlExtra
    ): void {
        if (DB::connection()->getDriverName() === 'mysql') {
            $record = DB::selectOne(
                'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['workflow_publications', $column]
            );

            if (
                $record === null
                || strtolower((string) $record->COLUMN_TYPE) !== $mysqlType
                || (strtoupper((string) $record->IS_NULLABLE) === 'YES') !== $nullable
                || strtolower(trim((string) $record->EXTRA)) !== $mysqlExtra
                || ($column === 'published_at' && strtoupper((string) $record->COLUMN_DEFAULT) !== 'CURRENT_TIMESTAMP')
                || (! in_array($column, ['published_at', 'active_request_type_id'], true) && $record->COLUMN_DEFAULT !== null)
            ) {
                throw new RuntimeException("Incompatible workflow_publications.{$column} column definition.");
            }

            return;
        }

        $record = collect(DB::select('PRAGMA table_xinfo("workflow_publications")'))
            ->firstWhere('name', $column);

        if (
            $record === null
            || strtolower((string) $record->type) !== $sqliteType
            || (((int) $record->notnull === 0 && (int) $record->pk === 0) !== $nullable)
            || (
                $column === 'published_at'
                && strtoupper(trim((string) $record->dflt_value, "()'")) !== 'CURRENT_TIMESTAMP'
            )
            || (! in_array($column, ['published_at', 'active_request_type_id'], true) && $record->dflt_value !== null)
            || ($column === 'id' && (int) $record->pk !== 1)
        ) {
            throw new RuntimeException("Incompatible workflow_publications.{$column} column definition.");
        }
    }

    private function assertGeneratedExpression(): void
    {
        $expected = $this->normalizeExpression(
            'CASE WHEN superseded_at IS NULL THEN request_type_id ELSE NULL END'
        );

        if (DB::connection()->getDriverName() === 'mysql') {
            $record = DB::selectOne(
                'SELECT EXTRA, GENERATION_EXPRESSION
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['workflow_publications', 'active_request_type_id']
            );

            if (
                $record === null
                || strtoupper(trim((string) $record->EXTRA)) !== 'STORED GENERATED'
                || $this->normalizeExpression((string) $record->GENERATION_EXPRESSION) !== $expected
            ) {
                throw new RuntimeException(
                    'workflow_publications.active_request_type_id must be the expected STORED generated column.'
                );
            }

            return;
        }

        $column = collect(DB::select('PRAGMA table_xinfo("workflow_publications")'))
            ->firstWhere('name', 'active_request_type_id');
        $table = DB::selectOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
            ['workflow_publications']
        );

        if (
            $column === null
            || (int) $column->hidden !== 3
            || $table === null
            || ! str_contains(
                $this->normalizeExpression((string) $table->sql),
                $expected
            )
        ) {
            throw new RuntimeException(
                'workflow_publications.active_request_type_id must be the expected STORED generated column.'
            );
        }
    }

    private function normalizeExpression(string $expression): string
    {
        return preg_replace('/[\s`()"\[\]]+/', '', strtolower($expression)) ?? '';
    }

    private function assertForeignKey(
        string $table,
        array $columns,
        string $referencedTable,
        array $referencedColumns,
        string $onDelete
    ): void {
        foreach ($this->foreignKeyDefinitions($table) as $foreignKey) {
            if ($foreignKey['columns'] !== $columns) {
                continue;
            }

            if (
                $foreignKey['referenced_table'] === $referencedTable
                && $foreignKey['referenced_columns'] === $referencedColumns
                && (
                    DB::connection()->getDriverName() !== 'mysql'
                    || strcasecmp(
                        (string) $foreignKey['referenced_schema'],
                        (string) DB::connection()->getDatabaseName()
                    ) === 0
                )
                && $this->normalizeAction($foreignKey['on_delete']) === $this->normalizeAction($onDelete)
                && $this->normalizeAction($foreignKey['on_update']) === $this->normalizeAction('NO ACTION')
            ) {
                return;
            }

            throw new RuntimeException(
                "Incompatible foreign key on {$table}.".implode(', ', $columns).'.'
            );
        }

        throw new RuntimeException(
            "Missing foreign key on {$table}.".implode(', ', $columns).'.'
        );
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
                        'columns' => $group->pluck('COLUMN_NAME')->map(static fn ($value): string => (string) $value)->all(),
                        'referenced_schema' => (string) $first->REFERENCED_TABLE_SCHEMA,
                        'referenced_table' => (string) $first->REFERENCED_TABLE_NAME,
                        'referenced_columns' => $group->pluck('REFERENCED_COLUMN_NAME')
                            ->map(static fn ($value): string => (string) $value)->all(),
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
                    'columns' => $ordered->pluck('from')->map(static fn ($value): string => (string) $value)->all(),
                    'referenced_schema' => null,
                    'referenced_table' => (string) $first->table,
                    'referenced_columns' => $ordered->pluck('to')->map(static fn ($value): string => (string) $value)->all(),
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

        if (DB::connection()->getDriverName() === 'mysql' && in_array($action, ['NO ACTION', 'RESTRICT'], true)) {
            return 'RESTRICT';
        }

        return $action;
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
};
