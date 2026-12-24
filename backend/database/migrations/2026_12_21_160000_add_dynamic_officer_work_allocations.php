<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->assertPrerequisites();

        if ($this->hasDynamicSchema()) {
            $this->assertCompleteDynamicSchema();

            return;
        }

        if (! Schema::hasTable('officer_responsibility_definitions')) {
            Schema::create('officer_responsibility_definitions', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 100)->unique();
                $table->string('name', 150);
                $table->unsignedInteger('officer_role_id');
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index(['officer_role_id', 'is_active'], 'ord_role_active_idx');
                $table->foreign('officer_role_id', 'ord_role_fk')->references('id')->on('roles')->restrictOnDelete();
                $table->foreign('created_by', 'ord_created_by_fk')->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by', 'ord_updated_by_fk')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('officer_responsibility_request_types')) {
            Schema::create('officer_responsibility_request_types', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('responsibility_id');
                $table->unsignedInteger('request_type_id');
                $table->timestamps();

                $table->unique(
                    ['responsibility_id', 'request_type_id'],
                    'orrt_responsibility_request_type_unique'
                );
                $table->foreign('responsibility_id', 'orrt_responsibility_fk')
                    ->references('id')->on('officer_responsibility_definitions')->cascadeOnDelete();
                $table->foreign('request_type_id', 'orrt_request_type_fk')
                    ->references('id')->on('request_types')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('officer_work_allocations')) {
            Schema::create('officer_work_allocations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('responsibility_id');
                $table->unsignedInteger('officer_role_id');
                $table->unsignedBigInteger('officer_user_id');
                $table->string('designation', 20);
                $table->unsignedInteger('status_id');
                $table->dateTime('effective_start_at');
                $table->dateTime('effective_end_at')->nullable();
                $table->unsignedBigInteger('assigned_by')->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->text('reason')->nullable();
                $table->text('revocation_reason')->nullable();
                $table->dateTime('revoked_at')->nullable();
                $table->timestamps();

                $table->index(
                    ['responsibility_id', 'designation', 'status_id'],
                    'owa_responsibility_designation_status_idx'
                );
                $table->index(['officer_user_id', 'status_id'], 'owa_officer_status_idx');
                $table->index(
                    ['effective_start_at', 'effective_end_at'],
                    'owa_effective_period_idx'
                );
                $table->foreign('responsibility_id', 'owa_responsibility_fk')
                    ->references('id')->on('officer_responsibility_definitions')->restrictOnDelete();
                $table->foreign('officer_role_id', 'owa_role_fk')->references('id')->on('roles')->restrictOnDelete();
                $table->foreign('officer_user_id', 'owa_officer_fk')->references('id')->on('users')->restrictOnDelete();
                $table->foreign('status_id', 'owa_status_fk')->references('id')->on('lookup_values')->restrictOnDelete();
                $table->foreign('assigned_by', 'owa_assigned_by_fk')->references('id')->on('users')->nullOnDelete();
                $table->foreign('revoked_by', 'owa_revoked_by_fk')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('officer_work_allocation_scopes')) {
            Schema::create('officer_work_allocation_scopes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('allocation_id');
                $table->unsignedBigInteger('department_id');
                $table->unsignedInteger('request_type_id');
                $table->timestamps();

                $table->unique(
                    ['allocation_id', 'department_id', 'request_type_id'],
                    'owas_allocation_department_request_unique'
                );
                $table->index(
                    ['department_id', 'request_type_id'],
                    'owas_department_request_idx'
                );
                $table->foreign('allocation_id', 'owas_allocation_fk')
                    ->references('id')->on('officer_work_allocations')->cascadeOnDelete();
                $table->foreign('department_id', 'owas_department_fk')
                    ->references('id')->on('departments')->restrictOnDelete();
                $table->foreign('request_type_id', 'owas_request_type_fk')
                    ->references('id')->on('request_types')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('officer_work_allocation_histories')) {
            Schema::create('officer_work_allocation_histories', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('allocation_id');
                $table->string('event_type', 50);
                $table->unsignedBigInteger('responsibility_id');
                $table->unsignedInteger('officer_role_id');
                $table->unsignedBigInteger('officer_user_id');
                $table->string('designation', 20);
                $table->unsignedInteger('status_id');
                $table->dateTime('effective_start_at');
                $table->dateTime('effective_end_at')->nullable();
                $table->unsignedBigInteger('performed_by');
                $table->json('scope_snapshot');
                $table->text('reason')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['allocation_id', 'created_at'], 'owah_allocation_created_idx');
                $table->foreign('allocation_id', 'owah_allocation_fk')
                    ->references('id')->on('officer_work_allocations')->restrictOnDelete();
                $table->foreign('performed_by', 'owah_performed_by_fk')
                    ->references('id')->on('users')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('officer_acting_work_allocations')) {
            Schema::create('officer_acting_work_allocations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('primary_allocation_id');
                $table->unsignedBigInteger('backup_allocation_id');
                $table->unsignedBigInteger('acting_scope_id');
                $table->unsignedInteger('status_id');
                $table->dateTime('effective_start_at');
                $table->dateTime('effective_end_at');
                $table->text('reason');
                $table->unsignedBigInteger('assigned_by');
                $table->dateTime('activated_at')->nullable();
                $table->dateTime('revoked_at')->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->text('revocation_reason')->nullable();
                $table->timestamps();

                $table->index(
                    ['primary_allocation_id', 'status_id'],
                    'oawa_primary_status_idx'
                );
                $table->index(
                    ['acting_scope_id', 'effective_start_at', 'effective_end_at'],
                    'oawa_scope_period_idx'
                );
                $table->foreign('primary_allocation_id', 'oawa_primary_fk')
                    ->references('id')->on('officer_work_allocations')->restrictOnDelete();
                $table->foreign('backup_allocation_id', 'oawa_backup_fk')
                    ->references('id')->on('officer_work_allocations')->restrictOnDelete();
                $table->foreign('acting_scope_id', 'oawa_scope_fk')
                    ->references('id')->on('officer_work_allocation_scopes')->restrictOnDelete();
                $table->foreign('status_id', 'oawa_status_fk')
                    ->references('id')->on('lookup_values')->restrictOnDelete();
                $table->foreign('assigned_by', 'oawa_assigned_by_fk')
                    ->references('id')->on('users')->restrictOnDelete();
                $table->foreign('revoked_by', 'oawa_revoked_by_fk')
                    ->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('workflow_steps', 'officer_responsibility_id')) {
            Schema::table('workflow_steps', function (Blueprint $table): void {
                $table->unsignedBigInteger('officer_responsibility_id')->nullable();
                $table->index(
                    'officer_responsibility_id',
                    'workflow_steps_officer_responsibility_idx'
                );
                $table->foreign(
                    'officer_responsibility_id',
                    'workflow_steps_officer_responsibility_fk'
                )->references('id')->on('officer_responsibility_definitions')->restrictOnDelete();
            });
        }

        if (! Schema::hasColumn('task_assignment_histories', 'officer_work_assignment_id')) {
            Schema::table('task_assignment_histories', function (Blueprint $table): void {
                $table->unsignedBigInteger('officer_work_assignment_id')->nullable();
                $table->unsignedBigInteger('officer_responsibility_id')->nullable();
                $table->unsignedBigInteger('officer_acting_work_assignment_id')->nullable();
                $table->unsignedBigInteger('request_department_id')->nullable();
                $table->unsignedInteger('request_type_id')->nullable();

                $table->index('officer_work_assignment_id', 'task_history_officer_work_assignment_idx');
                $table->index('officer_responsibility_id', 'task_history_officer_responsibility_idx');
                $table->index(
                    'officer_acting_work_assignment_id',
                    'task_history_officer_acting_work_assignment_idx'
                );
                $table->foreign(
                    'officer_work_assignment_id',
                    'task_history_officer_work_assignment_fk'
                )->references('id')->on('officer_work_allocations')->restrictOnDelete();
                $table->foreign(
                    'officer_responsibility_id',
                    'task_history_officer_responsibility_fk'
                )->references('id')->on('officer_responsibility_definitions')->restrictOnDelete();
                $table->foreign(
                    'officer_acting_work_assignment_id',
                    'task_history_officer_acting_work_assignment_fk'
                )->references('id')->on('officer_acting_work_allocations')->restrictOnDelete();
                $table->foreign('request_department_id', 'task_history_request_department_fk')
                    ->references('id')->on('departments')->restrictOnDelete();
                $table->foreign('request_type_id', 'task_history_request_type_fk')
                    ->references('id')->on('request_types')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('hr_registration_owner_assignment_histories')) {
            Schema::create('hr_registration_owner_assignment_histories', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('registration_owner_assignment_id');
                $table->string('event_type', 50);
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('performed_by');
                $table->string('status', 20);
                $table->dateTime('effective_from');
                $table->dateTime('effective_until')->nullable();
                $table->text('reason')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(
                    ['registration_owner_assignment_id', 'created_at'],
                    'hr_roah_assignment_created_idx'
                );
                $table->foreign(
                    'registration_owner_assignment_id',
                    'hr_roah_assignment_fk'
                )->references('id')->on('hr_registration_owner_assignments')->restrictOnDelete();
                $table->foreign('user_id', 'hr_roah_user_fk')->references('id')->on('users')->restrictOnDelete();
                $table->foreign('performed_by', 'hr_roah_performed_by_fk')->references('id')->on('users')->restrictOnDelete();
            });
        }
    }

    private function assertPrerequisites(): void
    {
        $requiredColumns = [
            'users' => ['id'],
            'roles' => ['id'],
            'departments' => ['id'],
            'request_types' => ['id'],
            'workflow_steps' => ['id'],
            'task_assignment_histories' => [
                'id',
                'task_id',
                'previous_assigned_to',
                'new_assigned_to',
                'reassigned_by',
                'reason',
                'assigned_at',
                'assignment_basis',
                'assignment_snapshot',
            ],
            'lookup_values' => ['id'],
            'hr_registration_owner_assignments' => ['id'],
        ];

        foreach ($requiredColumns as $table => $columns) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException(
                    "Dynamic officer allocations require the existing {$table} table."
                );
            }

            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    throw new RuntimeException(
                        "Dynamic officer allocations require {$table}.{$column}."
                    );
                }
            }
        }
    }

    private function hasDynamicSchema(): bool
    {
        foreach (array_keys($this->expectedTableColumns()) as $table) {
            if (Schema::hasTable($table)) {
                return true;
            }
        }

        foreach ($this->expectedAddedColumns() as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function assertCompleteDynamicSchema(): void
    {
        $missing = [];

        foreach ($this->expectedTableColumns() as $table => $columns) {
            if (! Schema::hasTable($table)) {
                $missing[] = "table {$table}";

                continue;
            }

            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }

        foreach ($this->expectedAddedColumns() as $table => $columns) {
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }

        foreach ($this->expectedIndexes() as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as [$columns, $unique]) {
                $found = collect(Schema::getIndexes($table))->contains(
                    fn (array $index): bool => $index['columns'] === $columns
                        && $index['unique'] === $unique
                );
                if (! $found) {
                    $missing[] = "index {$table}(".implode(',', $columns).')';
                }
            }
        }

        foreach ($this->expectedForeignKeys() as $foreignKey) {
            if (! Schema::hasTable($foreignKey['table'])) {
                continue;
            }

            $found = collect(Schema::getForeignKeys($foreignKey['table']))->contains(
                fn (array $actual): bool => $actual['columns'] === $foreignKey['columns']
                    && $actual['foreign_table'] === $foreignKey['referenced_table']
                    && $actual['foreign_columns'] === $foreignKey['referenced_columns']
            );
            if (! $found) {
                $missing[] = "foreign key {$foreignKey['table']}("
                    .implode(',', $foreignKey['columns']).')';
            }
        }

        if ($missing !== []) {
            throw new RuntimeException(
                'Dynamic officer allocation schema is partially present; missing: '
                .implode(', ', $missing).'. Resolve it with a reviewed forward-only migration.'
            );
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function expectedTableColumns(): array
    {
        return [
            'officer_responsibility_definitions' => [
                'id', 'code', 'name', 'officer_role_id', 'description',
                'is_active', 'created_by', 'updated_by', 'created_at', 'updated_at',
            ],
            'officer_responsibility_request_types' => [
                'id', 'responsibility_id', 'request_type_id', 'created_at', 'updated_at',
            ],
            'officer_work_allocations' => [
                'id', 'responsibility_id', 'officer_role_id', 'officer_user_id',
                'designation', 'status_id', 'effective_start_at', 'effective_end_at',
                'assigned_by', 'revoked_by', 'reason', 'revocation_reason', 'revoked_at',
                'created_at', 'updated_at',
            ],
            'officer_work_allocation_scopes' => [
                'id', 'allocation_id', 'department_id', 'request_type_id',
                'created_at', 'updated_at',
            ],
            'officer_work_allocation_histories' => [
                'id', 'allocation_id', 'event_type', 'responsibility_id', 'officer_role_id',
                'officer_user_id', 'designation', 'status_id', 'effective_start_at',
                'effective_end_at', 'performed_by', 'scope_snapshot', 'reason', 'created_at',
            ],
            'officer_acting_work_allocations' => [
                'id', 'primary_allocation_id', 'backup_allocation_id', 'acting_scope_id',
                'status_id', 'effective_start_at', 'effective_end_at', 'reason', 'assigned_by',
                'activated_at', 'revoked_at', 'revoked_by', 'revocation_reason',
                'created_at', 'updated_at',
            ],
            'hr_registration_owner_assignment_histories' => [
                'id', 'registration_owner_assignment_id', 'event_type', 'user_id',
                'performed_by', 'status', 'effective_from', 'effective_until', 'reason',
                'created_at',
            ],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function expectedAddedColumns(): array
    {
        return [
            'workflow_steps' => ['officer_responsibility_id'],
            'task_assignment_histories' => [
                'officer_work_assignment_id',
                'officer_responsibility_id',
                'officer_acting_work_assignment_id',
                'request_department_id',
                'request_type_id',
            ],
        ];
    }

    /**
     * @return array<string, list<array{0:list<string>,1:bool}>>
     */
    private function expectedIndexes(): array
    {
        return [
            'officer_responsibility_definitions' => [
                [['code'], true],
                [['officer_role_id', 'is_active'], false],
            ],
            'officer_responsibility_request_types' => [
                [['responsibility_id', 'request_type_id'], true],
            ],
            'officer_work_allocations' => [
                [['responsibility_id', 'designation', 'status_id'], false],
                [['officer_user_id', 'status_id'], false],
                [['effective_start_at', 'effective_end_at'], false],
            ],
            'officer_work_allocation_scopes' => [
                [['allocation_id', 'department_id', 'request_type_id'], true],
                [['department_id', 'request_type_id'], false],
            ],
            'officer_work_allocation_histories' => [
                [['allocation_id', 'created_at'], false],
            ],
            'officer_acting_work_allocations' => [
                [['primary_allocation_id', 'status_id'], false],
                [['acting_scope_id', 'effective_start_at', 'effective_end_at'], false],
            ],
            'hr_registration_owner_assignment_histories' => [
                [['registration_owner_assignment_id', 'created_at'], false],
            ],
            'workflow_steps' => [
                [['officer_responsibility_id'], false],
            ],
            'task_assignment_histories' => [
                [['officer_work_assignment_id'], false],
                [['officer_responsibility_id'], false],
                [['officer_acting_work_assignment_id'], false],
            ],
        ];
    }

    /**
     * @return list<array{table:string,columns:list<string>,referenced_table:string,referenced_columns:list<string>}>
     */
    private function expectedForeignKeys(): array
    {
        return [
            ['table' => 'officer_responsibility_definitions', 'columns' => ['officer_role_id'], 'referenced_table' => 'roles', 'referenced_columns' => ['id']],
            ['table' => 'officer_responsibility_definitions', 'columns' => ['created_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id']],
            ['table' => 'officer_responsibility_definitions', 'columns' => ['updated_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id']],
            ['table' => 'officer_responsibility_request_types', 'columns' => ['responsibility_id'], 'referenced_table' => 'officer_responsibility_definitions', 'referenced_columns' => ['id']],
            ['table' => 'officer_responsibility_request_types', 'columns' => ['request_type_id'], 'referenced_table' => 'request_types', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocations', 'columns' => ['responsibility_id'], 'referenced_table' => 'officer_responsibility_definitions', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocations', 'columns' => ['officer_role_id'], 'referenced_table' => 'roles', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocations', 'columns' => ['officer_user_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocations', 'columns' => ['status_id'], 'referenced_table' => 'lookup_values', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocations', 'columns' => ['assigned_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocations', 'columns' => ['revoked_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocation_scopes', 'columns' => ['allocation_id'], 'referenced_table' => 'officer_work_allocations', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocation_scopes', 'columns' => ['department_id'], 'referenced_table' => 'departments', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocation_scopes', 'columns' => ['request_type_id'], 'referenced_table' => 'request_types', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocation_histories', 'columns' => ['allocation_id'], 'referenced_table' => 'officer_work_allocations', 'referenced_columns' => ['id']],
            ['table' => 'officer_work_allocation_histories', 'columns' => ['performed_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id']],
            ['table' => 'officer_acting_work_allocations', 'columns' => ['primary_allocation_id'], 'referenced_table' => 'officer_work_allocations', 'referenced_columns' => ['id']],
            ['table' => 'officer_acting_work_allocations', 'columns' => ['backup_allocation_id'], 'referenced_table' => 'officer_work_allocations', 'referenced_columns' => ['id']],
            ['table' => 'officer_acting_work_allocations', 'columns' => ['acting_scope_id'], 'referenced_table' => 'officer_work_allocation_scopes', 'referenced_columns' => ['id']],
            ['table' => 'officer_acting_work_allocations', 'columns' => ['status_id'], 'referenced_table' => 'lookup_values', 'referenced_columns' => ['id']],
            ['table' => 'officer_acting_work_allocations', 'columns' => ['assigned_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id']],
            ['table' => 'officer_acting_work_allocations', 'columns' => ['revoked_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id']],
            ['table' => 'workflow_steps', 'columns' => ['officer_responsibility_id'], 'referenced_table' => 'officer_responsibility_definitions', 'referenced_columns' => ['id']],
            ['table' => 'task_assignment_histories', 'columns' => ['officer_work_assignment_id'], 'referenced_table' => 'officer_work_allocations', 'referenced_columns' => ['id']],
            ['table' => 'task_assignment_histories', 'columns' => ['officer_responsibility_id'], 'referenced_table' => 'officer_responsibility_definitions', 'referenced_columns' => ['id']],
            ['table' => 'task_assignment_histories', 'columns' => ['officer_acting_work_assignment_id'], 'referenced_table' => 'officer_acting_work_allocations', 'referenced_columns' => ['id']],
            ['table' => 'task_assignment_histories', 'columns' => ['request_department_id'], 'referenced_table' => 'departments', 'referenced_columns' => ['id']],
            ['table' => 'task_assignment_histories', 'columns' => ['request_type_id'], 'referenced_table' => 'request_types', 'referenced_columns' => ['id']],
            ['table' => 'hr_registration_owner_assignment_histories', 'columns' => ['registration_owner_assignment_id'], 'referenced_table' => 'hr_registration_owner_assignments', 'referenced_columns' => ['id']],
            ['table' => 'hr_registration_owner_assignment_histories', 'columns' => ['user_id'], 'referenced_table' => 'users', 'referenced_columns' => ['id']],
            ['table' => 'hr_registration_owner_assignment_histories', 'columns' => ['performed_by'], 'referenced_table' => 'users', 'referenced_columns' => ['id']],
        ];
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Dynamic officer work allocation schema is forward-only; preserve existing assignments and history.'
        );
    }
};
