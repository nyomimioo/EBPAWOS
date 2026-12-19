<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApprovalActionSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');

        $this->createSchema();
    }

    public function test_adds_approval_action_provenance_columns_indexes_and_foreign_keys(): void
    {
        $migration = require database_path(
            'migrations/2026_12_19_040000_add_approval_action_task_role_and_manager_assignment.php'
        );

        $migration->up();

        foreach ([
            'task_id',
            'selected_role_id',
            'department_manager_assignment_id',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('approval_actions', $column));
        }

        $columns = collect(DB::select('PRAGMA table_xinfo("approval_actions")'))->keyBy('name');
        $this->assertSame(1, (int) $columns['task_id']->notnull);
        $this->assertSame(1, (int) $columns['selected_role_id']->notnull);
        $this->assertSame(0, (int) $columns['department_manager_assignment_id']->notnull);

        $this->assertTrue(Schema::hasIndex('approval_actions', 'approval_actions_task_unique'));
        $this->assertTrue(Schema::hasIndex('approval_actions', 'approval_actions_selected_role_index'));
        $this->assertTrue(Schema::hasIndex('approval_actions', 'approval_actions_department_manager_assignment_index'));

        $foreignKeys = collect(Schema::getForeignKeys('approval_actions'));
        $this->assertSame(
            'tasks',
            $foreignKeys->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['task_id'])['foreign_table']
        );
        $this->assertSame(
            'roles',
            $foreignKeys->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['selected_role_id'])['foreign_table']
        );
        $this->assertSame(
            'department_manager_assignments',
            $foreignKeys->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['department_manager_assignment_id'])['foreign_table']
        );
    }

    public function test_refuses_existing_approval_actions(): void
    {
        DB::table('approval_actions')->insert([
            'workflow_instance_id' => 1,
            'workflow_version_id' => 1,
            'workflow_step_id' => 1,
            'acted_by' => 1,
            'action_id' => 1,
        ]);

        $migration = require database_path(
            'migrations/2026_12_19_040000_add_approval_action_task_role_and_manager_assignment.php'
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('cannot be backfilled safely');
        $migration->up();
    }

    private function createSchema(): void
    {
        Schema::create('tasks', function (Blueprint $table): void {
            $table->increments('id');
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
        });

        Schema::create('department_manager_assignments', function (Blueprint $table): void {
            $table->increments('id');
        });

        Schema::create('approval_actions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_instance_id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('workflow_step_id');
            $table->unsignedBigInteger('acted_by');
            $table->unsignedInteger('action_id');
            $table->text('comments')->nullable();
            $table->dateTime('acted_at')->nullable();
        });
    }
}
