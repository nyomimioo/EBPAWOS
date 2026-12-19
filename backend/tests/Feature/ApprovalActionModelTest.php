<?php

namespace Tests\Feature;

use App\Models\ApprovalAction;
use App\Models\DepartmentManagerAssignment;
use App\Models\LookupValue;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApprovalActionModelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        $this->createSchema();
    }

    public function test_approval_action_relationships_resolve(): void
    {
        DB::table('users')->insert([
            'id' => 1,
            'name' => 'Actor',
        ]);
        DB::table('roles')->insert([
            'id' => 1,
            'role_name' => 'Department Manager',
        ]);
        DB::table('lookup_values')->insert([
            'id' => 1,
            'category_id' => 1,
            'value_code' => 'APPROVE',
            'label' => 'Approve',
            'is_active' => true,
        ]);
        DB::table('workflow_versions')->insert([
            'id' => 1,
            'workflow_id' => 1,
            'version_number' => 1,
            'status_id' => 1,
        ]);
        DB::table('workflow_steps')->insert([
            'id' => 1,
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Manager',
            'assignee_type' => 'ROLE',
        ]);
        DB::table('workflow_instances')->insert([
            'id' => 1,
            'request_id' => 1,
            'workflow_version_id' => 1,
            'current_step_id' => 1,
            'status_id' => 1,
        ]);
        DB::table('tasks')->insert([
            'id' => 1,
            'request_id' => 1,
            'assigned_to' => 1,
            'workflow_instance_id' => 1,
            'workflow_version_id' => 1,
            'workflow_step_id' => 1,
            'task_title' => 'Approval',
            'status_id' => 1,
            'priority_id' => 1,
        ]);
        DB::table('department_manager_assignments')->insert([
            'id' => 1,
            'department_id' => 1,
            'user_id' => 1,
            'assignment_type' => 'PRIMARY',
            'status_id' => 1,
        ]);

        $action = ApprovalAction::query()->create([
            'workflow_instance_id' => 1,
            'workflow_version_id' => 1,
            'workflow_step_id' => 1,
            'acted_by' => 1,
            'action_id' => 1,
            'task_id' => 1,
            'selected_role_id' => 1,
            'department_manager_assignment_id' => 1,
            'acted_at' => '2026-12-19 12:00:00',
        ]);

        $this->assertInstanceOf(Task::class, $action->task);
        $this->assertInstanceOf(WorkflowInstance::class, $action->workflowInstance);
        $this->assertInstanceOf(WorkflowVersion::class, $action->workflowVersion);
        $this->assertInstanceOf(WorkflowStep::class, $action->workflowStep);
        $this->assertInstanceOf(User::class, $action->actedBy);
        $this->assertInstanceOf(LookupValue::class, $action->action);
        $this->assertInstanceOf(Role::class, $action->selectedRole);
        $this->assertInstanceOf(
            DepartmentManagerAssignment::class,
            $action->departmentManagerAssignment
        );
        $this->assertSame(1, $action->task->id);
        $this->assertSame(1, $action->selectedRole->id);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
        });

        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->string('label')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_id');
            $table->unsignedInteger('version_number');
            $table->unsignedInteger('status_id');
        });

        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('step_order');
            $table->string('step_name');
            $table->string('assignee_type');
        });

        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('current_step_id')->nullable();
            $table->unsignedInteger('status_id');
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_id');
            $table->unsignedBigInteger('assigned_to');
            $table->unsignedInteger('workflow_instance_id')->nullable();
            $table->unsignedInteger('workflow_version_id')->nullable();
            $table->unsignedInteger('workflow_step_id')->nullable();
            $table->string('task_title');
            $table->unsignedInteger('status_id');
            $table->unsignedInteger('priority_id');
            $table->timestamps();
        });

        Schema::create('department_manager_assignments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->string('assignment_type');
            $table->unsignedInteger('status_id');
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
            $table->unsignedInteger('task_id');
            $table->unsignedInteger('selected_role_id');
            $table->unsignedInteger('department_manager_assignment_id')->nullable();
        });
    }
}
