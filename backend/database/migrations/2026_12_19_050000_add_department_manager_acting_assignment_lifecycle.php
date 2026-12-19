<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PREVIOUS_PRIMARY_FK = 'dmaa_previous_primary_user_fk';
    private const REVOKED_BY_FK = 'dmaa_revoked_by_fk';
    private const HISTORY_ASSIGNMENT_FK = 'dmh_assign_fk';
    private const HISTORY_DEPARTMENT_FK = 'dmh_dept_fk';
    private const HISTORY_ACTING_USER_FK = 'dmh_acting_fk';
    private const HISTORY_PREVIOUS_PRIMARY_FK = 'dmh_prev_primary_fk';
    private const HISTORY_PERFORMED_BY_FK = 'dmh_performer_fk';
    private const HISTORY_STATUS_FK = 'dmh_status_fk';

    private const HISTORY_ASSIGNMENT_INDEX = 'dmh_assign_idx';
    private const HISTORY_EVENT_INDEX = 'dmh_event_idx';
    private const HISTORY_DEPARTMENT_INDEX = 'dmh_dept_idx';
    private const HISTORY_ACTING_USER_INDEX = 'dmh_acting_idx';
    private const HISTORY_PREVIOUS_PRIMARY_INDEX = 'dmh_prev_primary_idx';
    private const HISTORY_PERFORMED_BY_INDEX = 'dmh_performer_idx';
    private const HISTORY_STATUS_INDEX = 'dmh_status_idx';

    public function up(): void
    {
        foreach ([
            'department_manager_assignments',
            'users',
            'departments',
            'lookup_values',
        ] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException(
                    "Department Manager Acting lifecycle requires the existing {$table} table."
                );
            }
        }

        $this->ensureColumns();
        $this->assertLifecycleColumnDefinitions();
        $this->ensureForeignKeys();
        $this->ensureHistoryTable();
        $this->assertCompleteSchema();
    }

    public function down(): void
    {
        if (Schema::hasTable('department_manager_assignment_histories')) {
            throw new RuntimeException(
                'Department Manager Acting history is forward-only; rollback must not delete history records.'
            );
        }

        if (! Schema::hasTable('department_manager_assignments')) {
            return;
        }

        if (DB::connection()->getDriverName() === 'sqlite') {
            foreach (['previous_primary_user_id', 'revoked_by'] as $column) {
                if (Schema::hasColumn('department_manager_assignments', $column)) {
                    Schema::table('department_manager_assignments', function (Blueprint $table) use ($column): void {
                        $table->dropForeign([$column]);
                    });
                }
            }
        } else {
            foreach ([self::REVOKED_BY_FK, self::PREVIOUS_PRIMARY_FK] as $foreignKey) {
                if ($this->foreignKeyExists('department_manager_assignments', $foreignKey)) {
                    Schema::table('department_manager_assignments', function (Blueprint $table) use ($foreignKey): void {
                        $table->dropForeign($foreignKey);
                    });
                }
            }
        }

        foreach ([
            'dmaa_prev_primary_idx',
            'dmaa_revoked_by_idx',
        ] as $index) {
            if (Schema::hasIndex('department_manager_assignments', $index)) {
                Schema::table('department_manager_assignments', function (Blueprint $table) use ($index): void {
                    $table->dropIndex($index);
                });
            }
        }

        $columns = array_values(array_filter(
            [
                'previous_primary_user_id',
                'activated_at',
                'revoked_at',
                'revoked_by',
                'revocation_reason',
            ],
            fn (string $column): bool => Schema::hasColumn('department_manager_assignments', $column)
        ));

        if ($columns !== []) {
            Schema::table('department_manager_assignments', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    private function ensureColumns(): void
    {
        $columns = [
            'previous_primary_user_id',
            'activated_at',
            'revoked_at',
            'revoked_by',
            'revocation_reason',
        ];

        $missing = array_values(array_filter(
            $columns,
            fn (string $column): bool => ! Schema::hasColumn('department_manager_assignments', $column)
        ));

        if ($missing !== []) {
            Schema::table('department_manager_assignments', function (Blueprint $table) use ($missing): void {
                if (in_array('previous_primary_user_id', $missing, true)) {
                    $table->unsignedBigInteger('previous_primary_user_id')->nullable();
                }
                if (in_array('activated_at', $missing, true)) {
                    $table->dateTime('activated_at')->nullable();
                }
                if (in_array('revoked_at', $missing, true)) {
                    $table->dateTime('revoked_at')->nullable();
                }
                if (in_array('revoked_by', $missing, true)) {
                    $table->unsignedBigInteger('revoked_by')->nullable();
                }
                if (in_array('revocation_reason', $missing, true)) {
                    $table->text('revocation_reason')->nullable();
                }
            });
        }

        $this->ensureIndexIfMissing(
            'department_manager_assignments',
            'dmaa_prev_primary_idx',
            'previous_primary_user_id'
        );
        $this->ensureIndexIfMissing(
            'department_manager_assignments',
            'dmaa_revoked_by_idx',
            'revoked_by'
        );
    }

    private function ensureForeignKeys(): void
    {
        $this->ensureForeignKey(
            self::PREVIOUS_PRIMARY_FK,
            'previous_primary_user_id',
            'users',
            'RESTRICT'
        );
        $this->ensureForeignKey(
            self::REVOKED_BY_FK,
            'revoked_by',
            'users',
            'SET NULL'
        );
    }

    private function ensureForeignKey(
        string $name,
        string $column,
        string $referencedTable,
        string $onDelete
    ): void {
        $existing = $this->foreignKeyDefinition(
            'department_manager_assignments',
            $name,
            $column,
            $referencedTable
        );

        if ($existing !== null) {
            return;
        }

        Schema::table('department_manager_assignments', function (Blueprint $table) use (
            $name,
            $column,
            $referencedTable,
            $onDelete
        ): void {
            $foreign = $table->foreign($column, $name)
                ->references('id')
                ->on($referencedTable);

            if ($onDelete === 'SET NULL') {
                $foreign->nullOnDelete();
            } else {
                $foreign->restrictOnDelete();
            }
        });
    }

    private function ensureHistoryTable(): void
    {
        if (! Schema::hasTable('department_manager_assignment_histories')) {
            Schema::create('department_manager_assignment_histories', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('department_manager_assignment_id');
                $table->string('event_type', 50);
                $table->unsignedBigInteger('department_id');
                $table->unsignedBigInteger('acting_user_id');
                $table->unsignedBigInteger('previous_primary_user_id')->nullable();
                $table->unsignedBigInteger('performed_by');
                $table->string('assignment_type', 30);
                $table->unsignedInteger('status_id');
                $table->dateTime('effective_start_at');
                $table->dateTime('effective_end_at');
                $table->text('reason')->nullable();
                $table->timestamp('created_at')->useCurrent();

                if (DB::connection()->getDriverName() === 'mysql') {
                    $table->engine = 'InnoDB';
                }
            });
        }

        $this->ensureHistoryColumns();
        $this->ensureHistoryIndexes();
        $this->ensureHistoryForeignKeys();
    }

    private function ensureHistoryColumns(): void
    {
        $expected = $this->historyColumnDefinitions();
        $actual = collect(Schema::getColumns('department_manager_assignment_histories'))
            ->keyBy('name');

        foreach ($expected as $column => $definition) {
            $columnDefinition = $actual->get($column);

            if ($columnDefinition === null) {
                throw new RuntimeException(
                    "department_manager_assignment_histories.{$column} is missing."
                );
            }

            if (
                strtolower((string) $columnDefinition['type']) !== $definition['type']
                || (bool) $columnDefinition['nullable'] !== $definition['nullable']
            ) {
                throw new RuntimeException(
                    "department_manager_assignment_histories.{$column} has an incompatible definition."
                );
            }

            if (
                $column === 'id'
                && ! (bool) $columnDefinition['auto_increment']
            ) {
                throw new RuntimeException(
                    'department_manager_assignment_histories.id must be auto-incrementing.'
                );
            }
        }
    }

    private function assertLifecycleColumnDefinitions(): void
        {
            $mysql = DB::connection()->getDriverName() === 'mysql';
            $expected = [
                'previous_primary_user_id' => [
                    'type' => $mysql ? 'bigint unsigned' : 'integer',
                    'nullable' => true,
                ],
                'activated_at' => [
                    'type' => 'datetime',
                    'nullable' => true,
                ],
                'revoked_at' => [
                    'type' => 'datetime',
                    'nullable' => true,
                ],
                'revoked_by' => [
                    'type' => $mysql ? 'bigint unsigned' : 'integer',
                    'nullable' => true,
                ],
                'revocation_reason' => [
                    'type' => 'text',
                    'nullable' => true,
                ],
            ];

            $columns = collect(Schema::getColumns('department_manager_assignments'))
                ->keyBy('name');

            foreach ($expected as $column => $definition) {
                $actual = $columns->get($column);

                if (
                    $actual === null
                    || strtolower((string) $actual['type']) !== $definition['type']
                    || (bool) $actual['nullable'] !== $definition['nullable']
                ) {
                    throw new RuntimeException(
                        "department_manager_assignments.{$column} has an incompatible definition."
                    );
                }
            }
    }

    private function historyColumnDefinitions(): array
    {
        $mysql = DB::connection()->getDriverName() === 'mysql';

        return [
            'id' => [
                'type' => $mysql ? 'int unsigned' : 'integer',
                'nullable' => false,
            ],
            'department_manager_assignment_id' => [
                'type' => $mysql ? 'int unsigned' : 'integer',
                'nullable' => false,
            ],
            'event_type' => [
                'type' => $mysql ? 'varchar(50)' : 'varchar',
                'nullable' => false,
            ],
            'department_id' => [
                'type' => $mysql ? 'bigint unsigned' : 'integer',
                'nullable' => false,
            ],
            'acting_user_id' => [
                'type' => $mysql ? 'bigint unsigned' : 'integer',
                'nullable' => false,
            ],
            'previous_primary_user_id' => [
                'type' => $mysql ? 'bigint unsigned' : 'integer',
                'nullable' => true,
            ],
            'performed_by' => [
                'type' => $mysql ? 'bigint unsigned' : 'integer',
                'nullable' => false,
            ],
            'assignment_type' => [
                'type' => $mysql ? 'varchar(30)' : 'varchar',
                'nullable' => false,
            ],
            'status_id' => [
                'type' => $mysql ? 'int unsigned' : 'integer',
                'nullable' => false,
            ],
            'effective_start_at' => [
                'type' => $mysql ? 'datetime' : 'datetime',
                'nullable' => false,
            ],
            'effective_end_at' => [
                'type' => $mysql ? 'datetime' : 'datetime',
                'nullable' => false,
            ],
            'reason' => [
                'type' => $mysql ? 'text' : 'text',
                'nullable' => true,
            ],
            'created_at' => [
                'type' => $mysql ? 'timestamp' : 'datetime',
                'nullable' => false,
            ],
        ];
    }

    private function ensureHistoryIndexes(): void
    {
        $indexes = [
            self::HISTORY_ASSIGNMENT_INDEX => 'department_manager_assignment_id',
            self::HISTORY_EVENT_INDEX => 'event_type',
            self::HISTORY_DEPARTMENT_INDEX => 'department_id',
            self::HISTORY_ACTING_USER_INDEX => 'acting_user_id',
            self::HISTORY_PREVIOUS_PRIMARY_INDEX => 'previous_primary_user_id',
            self::HISTORY_PERFORMED_BY_INDEX => 'performed_by',
            self::HISTORY_STATUS_INDEX => 'status_id',
        ];

        foreach ($indexes as $name => $column) {
            $this->ensureIndexIfMissing(
                'department_manager_assignment_histories',
                $name,
                $column
            );
        }
    }

    private function ensureHistoryForeignKeys(): void
    {
        $foreignKeys = [
            self::HISTORY_ASSIGNMENT_FK => [
                'column' => 'department_manager_assignment_id',
                'table' => 'department_manager_assignments',
            ],
            self::HISTORY_DEPARTMENT_FK => [
                'column' => 'department_id',
                'table' => 'departments',
            ],
            self::HISTORY_ACTING_USER_FK => [
                'column' => 'acting_user_id',
                'table' => 'users',
            ],
            self::HISTORY_PREVIOUS_PRIMARY_FK => [
                'column' => 'previous_primary_user_id',
                'table' => 'users',
            ],
            self::HISTORY_PERFORMED_BY_FK => [
                'column' => 'performed_by',
                'table' => 'users',
            ],
            self::HISTORY_STATUS_FK => [
                'column' => 'status_id',
                'table' => 'lookup_values',
            ],
        ];

        foreach ($foreignKeys as $name => $definition) {
            $this->ensureForeignKeyForHistory(
                $name,
                $definition['column'],
                $definition['table']
            );
        }
    }

    private function ensureForeignKeyForHistory(
        string $name,
        string $column,
        string $referencedTable
    ): void {
        $existing = $this->foreignKeyDefinition(
            'department_manager_assignment_histories',
            $name,
            $column,
            $referencedTable
        );

        if ($existing !== null) {
            return;
        }

        $this->assertNoInvalidForeignKeyData(
            'department_manager_assignment_histories',
            $column,
            $referencedTable
        );

        Schema::table('department_manager_assignment_histories', function (Blueprint $table) use (
            $name,
            $column,
            $referencedTable
        ): void {
            $table->foreign($column, $name)
                ->references('id')
                ->on($referencedTable)
                ->restrictOnDelete();
        });
    }

    private function assertNoInvalidForeignKeyData(
        string $table,
        string $column,
        string $referencedTable
    ): void {
        $invalid = DB::table($table)
            ->leftJoin(
                $referencedTable,
                "{$table}.{$column}",
                '=',
                "{$referencedTable}.id"
            )
            ->whereNull("{$referencedTable}.id")
            ->whereNotNull("{$table}.{$column}")
            ->exists();

        if ($invalid) {
            throw new RuntimeException(
                "Cannot add {$table}.{$column} foreign key: orphaned rows exist."
            );
        }
    }

    private function assertCompleteSchema(): void
    {
        $this->assertIndexComplete(
            'department_manager_assignments',
            'dmaa_prev_primary_idx',
            'previous_primary_user_id'
        );
        $this->assertIndexComplete(
            'department_manager_assignments',
            'dmaa_revoked_by_idx',
            'revoked_by'
        );

        $this->assertForeignKeyComplete(
            'department_manager_assignments',
            self::PREVIOUS_PRIMARY_FK,
            'previous_primary_user_id',
            'users'
        );
        $this->assertForeignKeyComplete(
            'department_manager_assignments',
            self::REVOKED_BY_FK,
            'revoked_by',
            'users'
        );

        $historyIndexes = [
            self::HISTORY_ASSIGNMENT_INDEX => 'department_manager_assignment_id',
            self::HISTORY_EVENT_INDEX => 'event_type',
            self::HISTORY_DEPARTMENT_INDEX => 'department_id',
            self::HISTORY_ACTING_USER_INDEX => 'acting_user_id',
            self::HISTORY_PREVIOUS_PRIMARY_INDEX => 'previous_primary_user_id',
            self::HISTORY_PERFORMED_BY_INDEX => 'performed_by',
            self::HISTORY_STATUS_INDEX => 'status_id',
        ];

        foreach ($historyIndexes as $name => $column) {
            $this->assertIndexComplete(
                'department_manager_assignment_histories',
                $name,
                $column
            );
        }

        $historyForeignKeys = [
            self::HISTORY_ASSIGNMENT_FK => [
                'column' => 'department_manager_assignment_id',
                'table' => 'department_manager_assignments',
            ],
            self::HISTORY_DEPARTMENT_FK => [
                'column' => 'department_id',
                'table' => 'departments',
            ],
            self::HISTORY_ACTING_USER_FK => [
                'column' => 'acting_user_id',
                'table' => 'users',
            ],
            self::HISTORY_PREVIOUS_PRIMARY_FK => [
                'column' => 'previous_primary_user_id',
                'table' => 'users',
            ],
            self::HISTORY_PERFORMED_BY_FK => [
                'column' => 'performed_by',
                'table' => 'users',
            ],
            self::HISTORY_STATUS_FK => [
                'column' => 'status_id',
                'table' => 'lookup_values',
            ],
        ];

        foreach ($historyForeignKeys as $name => $definition) {
            $this->assertForeignKeyComplete(
                'department_manager_assignment_histories',
                $name,
                $definition['column'],
                $definition['table']
            );
        }
    }

    private function assertForeignKeyComplete(
        string $table,
        string $name,
        string $column,
        string $referencedTable
    ): void {
        $existing = $this->foreignKeyDefinition($table, $name, $column, $referencedTable);

        if ($existing === null) {
            throw new RuntimeException(
                "Missing foreign key {$table}.{$name}."
            );
        }
    }

    private function assertIndexComplete(
            string $table,
            string $name,
            string $column
        ): void {
            $exact = $this->indexDefinition($table, $name);

            if ($exact !== null) {
                if ($exact['columns'] !== [$column] || $exact['unique']) {
                    throw new RuntimeException(
                        "Existing index {$name} has an incompatible definition."
                    );
                }

                return;
            }

            $equivalent = collect(Schema::getIndexes($table))
                ->first(fn (array $index): bool =>
                    $index['columns'] === [$column]
                    && ! $index['unique']
                );

            if ($equivalent === null) {
                throw new RuntimeException(
                    "Missing index {$table}.{$name}."
                );
            }
    }

    private function ensureIndexIfMissing(
        string $table,
        string $name,
        string $column
    ): void {
        $exact = $this->indexDefinition($table, $name);

        if ($exact !== null) {
            if ($exact['columns'] !== [$column] || $exact['unique']) {
                throw new RuntimeException(
                    "Existing index {$name} has an incompatible definition."
                );
            }

            return;
        }

        $equivalent = collect(Schema::getIndexes($table))
            ->first(fn (array $index): bool =>
                $index['columns'] === [$column]
                && ! $index['unique']
            );

        if ($equivalent !== null) {
            return;
        }

        Schema::table($table, function (Blueprint $table) use ($name, $column): void {
            $table->index($column, $name);
        });
    }

    private function indexDefinition(string $table, string $name): ?array
    {
        return collect(Schema::getIndexes($table))
            ->first(fn (array $index): bool => $index['name'] === $name);
    }

    private function foreignKeyDefinition(
        string $table,
        string $name,
        string $column,
        string $referencedTable
    ): ?array {
        $foreignKeys = collect(Schema::getForeignKeys($table));
        $exact = $foreignKeys->first(
            fn (array $foreignKey): bool => ($foreignKey['name'] ?? null) === $name
        );

        if ($exact !== null) {
            if (
                $exact['columns'] !== [$column]
                || $exact['foreign_table'] !== $referencedTable
                || $exact['foreign_columns'] !== ['id']
            ) {
                throw new RuntimeException(
                    "Existing foreign key {$name} has an incompatible definition."
                );
            }

            return $exact;
        }

        $equivalent = $foreignKeys->first(
            fn (array $foreignKey): bool =>
                $foreignKey['columns'] === [$column]
                && $foreignKey['foreign_table'] === $referencedTable
                && $foreignKey['foreign_columns'] === ['id']
        );

        return $equivalent;
    }

    private function foreignKeyExists(string $table, string $name): bool
    {
        return collect(Schema::getForeignKeys($table))
            ->contains(fn (array $foreignKey): bool => ($foreignKey['name'] ?? null) === $name);
    }
};
