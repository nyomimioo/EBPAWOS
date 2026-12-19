<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TASK_FK = 'approval_actions_task_fk';
    private const SELECTED_ROLE_FK = 'approval_actions_selected_role_fk';
    private const MANAGER_ASSIGNMENT_FK = 'approval_actions_department_manager_assignment_fk';
    private const TASK_UNIQUE = 'approval_actions_task_unique';
    private const SELECTED_ROLE_INDEX = 'approval_actions_selected_role_index';
    private const MANAGER_ASSIGNMENT_INDEX = 'approval_actions_department_manager_assignment_index';

    public function up(): void
    {
        foreach (['approval_actions', 'tasks', 'roles', 'department_manager_assignments'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Approval action schema requires the existing {$table} table.");
            }
        }

        if (DB::table('approval_actions')->exists()) {
            throw new RuntimeException(
                'approval_actions contains existing records; task_id and selected_role_id cannot be backfilled safely.'
            );
        }

        foreach ([
            self::TASK_FK,
            self::SELECTED_ROLE_FK,
            self::MANAGER_ASSIGNMENT_FK,
        ] as $foreignKey) {
            if ($this->foreignKeyExists('approval_actions', $foreignKey)) {
                throw new RuntimeException("Foreign key {$foreignKey} already exists.");
            }
        }

        foreach ([
            self::TASK_UNIQUE,
            self::SELECTED_ROLE_INDEX,
            self::MANAGER_ASSIGNMENT_INDEX,
        ] as $index) {
            if (Schema::hasIndex('approval_actions', $index)) {
                throw new RuntimeException("Index {$index} already exists.");
            }
        }

        foreach (['task_id', 'selected_role_id', 'department_manager_assignment_id'] as $column) {
            if (Schema::hasColumn('approval_actions', $column)) {
                throw new RuntimeException("approval_actions.{$column} already exists.");
            }
        }

        Schema::table('approval_actions', function (Blueprint $table): void {
            $table->unsignedInteger('task_id');
            $table->unsignedInteger('selected_role_id');
            $table->unsignedInteger('department_manager_assignment_id')->nullable();
        });

        Schema::table('approval_actions', function (Blueprint $table): void {
            $table->unique('task_id', self::TASK_UNIQUE);
            $table->index('selected_role_id', self::SELECTED_ROLE_INDEX);
            $table->index('department_manager_assignment_id', self::MANAGER_ASSIGNMENT_INDEX);

            $table->foreign('task_id', self::TASK_FK)
                ->references('id')
                ->on('tasks')
                ->restrictOnDelete();
            $table->foreign('selected_role_id', self::SELECTED_ROLE_FK)
                ->references('id')
                ->on('roles')
                ->restrictOnDelete();
            $table->foreign('department_manager_assignment_id', self::MANAGER_ASSIGNMENT_FK)
                ->references('id')
                ->on('department_manager_assignments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('approval_actions')) {
            return;
        }

        foreach ([
            self::TASK_FK,
            self::SELECTED_ROLE_FK,
            self::MANAGER_ASSIGNMENT_FK,
        ] as $foreignKey) {
            if ($this->foreignKeyExists('approval_actions', $foreignKey)) {
                Schema::table('approval_actions', function (Blueprint $table) use ($foreignKey): void {
                    $table->dropForeign($foreignKey);
                });
            }
        }

        foreach ([
            self::TASK_UNIQUE,
            self::SELECTED_ROLE_INDEX,
            self::MANAGER_ASSIGNMENT_INDEX,
        ] as $index) {
            if (Schema::hasIndex('approval_actions', $index)) {
                Schema::table('approval_actions', function (Blueprint $table) use ($index): void {
                    $table->dropIndex($index);
                });
            }
        }

        $columns = array_values(array_filter(
            ['task_id', 'selected_role_id', 'department_manager_assignment_id'],
            fn (string $column): bool => Schema::hasColumn('approval_actions', $column)
        ));

        if ($columns !== []) {
            Schema::table('approval_actions', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    private function foreignKeyExists(string $table, string $name): bool
    {
        return collect(Schema::getForeignKeys($table))
            ->contains(fn (array $foreignKey): bool => ($foreignKey['name'] ?? null) === $name);
    }
};
