<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['workflow_steps', 'roles', 'departments'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException(
                    "Direct-user eligibility requires the existing {$table} table."
                );
            }
        }

        Schema::table('workflow_steps', function (Blueprint $table): void {
            if (! Schema::hasColumn('workflow_steps', 'eligibility_role_id')) {
                $table->unsignedInteger('eligibility_role_id')->nullable();
            }

            if (! Schema::hasColumn('workflow_steps', 'eligibility_department_id')) {
                $table->unsignedBigInteger('eligibility_department_id')->nullable();
            }
        });

        $this->addIndexIfMissing(
            'workflow_steps_eligibility_role_index',
            'eligibility_role_id'
        );
        $this->addIndexIfMissing(
            'workflow_steps_eligibility_department_index',
            'eligibility_department_id'
        );
        $this->addForeignKeyIfMissing(
            'workflow_steps_eligibility_role_fk',
            'eligibility_role_id',
            'roles'
        );
        $this->addForeignKeyIfMissing(
            'workflow_steps_eligibility_department_fk',
            'eligibility_department_id',
            'departments'
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('workflow_steps')) {
            return;
        }

        $this->dropForeignKeyIfPresent('workflow_steps_eligibility_department_fk');
        $this->dropForeignKeyIfPresent('workflow_steps_eligibility_role_fk');

        if (Schema::hasIndex('workflow_steps', 'workflow_steps_eligibility_department_index')) {
            Schema::table('workflow_steps', function (Blueprint $table): void {
                $table->dropIndex('workflow_steps_eligibility_department_index');
            });
        }

        if (Schema::hasIndex('workflow_steps', 'workflow_steps_eligibility_role_index')) {
            Schema::table('workflow_steps', function (Blueprint $table): void {
                $table->dropIndex('workflow_steps_eligibility_role_index');
            });
        }

        Schema::table('workflow_steps', function (Blueprint $table): void {
            $columns = [];

            if (Schema::hasColumn('workflow_steps', 'eligibility_department_id')) {
                $columns[] = 'eligibility_department_id';
            }

            if (Schema::hasColumn('workflow_steps', 'eligibility_role_id')) {
                $columns[] = 'eligibility_role_id';
            }

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }

    private function addIndexIfMissing(string $name, string $column): void
    {
        if (Schema::hasIndex('workflow_steps', $name)) {
            return;
        }

        Schema::table('workflow_steps', function (Blueprint $table) use ($name, $column): void {
            $table->index($column, $name);
        });
    }

    private function addForeignKeyIfMissing(
        string $name,
        string $column,
        string $referencedTable
    ): void {
        $existing = collect(Schema::getForeignKeys('workflow_steps'))
            ->firstWhere('name', $name);

        if ($existing) {
            if (
                $existing['columns'] !== [$column]
                || $existing['foreign_table'] !== $referencedTable
                || $existing['foreign_columns'] !== ['id']
            ) {
                throw new RuntimeException(
                    "Existing foreign key {$name} does not match the direct-user eligibility schema."
                );
            }

            return;
        }

        Schema::table('workflow_steps', function (Blueprint $table) use ($name, $column, $referencedTable): void {
            $table->foreign($column, $name)
                ->references('id')
                ->on($referencedTable)
                ->restrictOnDelete();
        });
    }

    private function dropForeignKeyIfPresent(string $name): void
    {
        $exists = collect(Schema::getForeignKeys('workflow_steps'))
            ->contains(fn (array $foreignKey): bool => $foreignKey['name'] === $name);

        if ($exists) {
            Schema::table('workflow_steps', function (Blueprint $table) use ($name): void {
                $table->dropForeign($name);
            });
        }
    }
};
