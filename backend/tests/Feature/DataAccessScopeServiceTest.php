<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\DataAccessScopeService;
use App\Repositories\DashboardRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DataAccessScopeServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');

        $this->createSchema();
    }

    public function test_employee_and_request_scopes_expose_only_the_actor_owned_rows(): void
    {
        $actor = $this->createUser('Requester');
        $otherUser = $this->createUser('Other employee');
        $requesterRole = Role::query()->create([
            'role_name' => 'Employee/Requester',
            'is_active' => true,
        ]);
        $this->assignRole($actor, $requesterRole);
        $actorRequestId = DB::table('requests')->insertGetId([
            'user_id' => $actor->id,
        ]);
        DB::table('requests')->insert(['user_id' => $otherUser->id]);

        $scope = app(DataAccessScopeService::class);

        $this->assertSame(
            [$actor->id],
            $scope->employees($actor, $requesterRole)->pluck('id')->all()
        );
        $this->assertSame(
            [$actorRequestId],
            $scope->requests($actor, $requesterRole)->pluck('id')->all()
        );
    }

    public function test_system_administrator_scope_retains_global_visibility(): void
    {
        $actor = $this->createUser('Administrator');
        $otherUser = $this->createUser('Employee');
        $adminRole = Role::query()->create([
            'role_name' => 'System Administrator',
            'is_active' => true,
        ]);
        $this->assignRole($actor, $adminRole);
        DB::table('requests')->insert([
            ['user_id' => $actor->id],
            ['user_id' => $otherUser->id],
        ]);

        $scope = app(DataAccessScopeService::class);

        $this->assertSame(
            [$actor->id, $otherUser->id],
            $scope->employees($actor, $adminRole)->orderBy('id')->pluck('id')->all()
        );
        $this->assertSame(
            2,
            $scope->requests($actor, $adminRole)->count()
        );
    }

    public function test_notification_scope_is_bound_to_the_recipient(): void
    {
        $actor = $this->createUser('Recipient');
        $otherUser = $this->createUser('Other recipient');
        DB::table('notifications')->insert([
            ['user_id' => $actor->id],
            ['user_id' => $otherUser->id],
        ]);

        $this->assertSame(
            [$actor->id],
            $actor->notifications()->getQuery()->pluck('user_id')->all()
        );
    }

    public function test_task_scope_uses_only_current_eligible_tasks_for_the_selected_role(): void
    {
        $role = Role::query()->create([
            'role_name' => 'Final Approver',
            'is_active' => true,
        ]);
        $actor = $this->createUser('Final approver');
        $requester = $this->createUser('Requester');
        $actor->forceFill([
            'department_id' => 1,
            'account_status_id' => 1,
        ])->save();
        $requester->forceFill([
            'department_id' => 1,
            'account_status_id' => 1,
        ])->save();
        $this->assignRole($actor, $role);
        $permissionId = DB::table('permissions')->insertGetId([
            'permission_name' => 'approvals.view',
        ]);
        DB::table('permission_role')->insert([
            'role_id' => $role->id,
            'permission_id' => $permissionId,
        ]);
        DB::table('lookup_categories')->insert([
            'id' => 1,
            'category_code' => 'ACCOUNT_STATUS',
            'is_active' => true,
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'ACTIVE', 'is_active' => true],
            ['id' => 2, 'category_id' => 2, 'value_code' => 'IN_PROGRESS', 'is_active' => true],
        ]);
        DB::table('departments')->insert([
            'id' => 1,
            'department_name' => 'Finance',
            'is_active' => true,
        ]);
        $requestId = DB::table('requests')->insertGetId([
            'user_id' => $requester->id,
            'department_id' => 1,
        ]);
        $stepId = DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => 7,
            'assignee_type' => 'ROLE',
            'assigned_role_id' => $role->id,
            'eligibility_role_id' => null,
            'assigned_user_id' => null,
            'eligibility_department_id' => null,
            'approval_route_id' => 1,
        ]);
        $instanceId = DB::table('workflow_instances')->insertGetId([
            'request_id' => $requestId,
            'workflow_version_id' => 7,
            'approval_route_id' => 1,
            'current_step_id' => $stepId,
            'status_id' => 2,
        ]);
        $validTaskId = DB::table('tasks')->insertGetId([
            'request_id' => $requestId,
            'assigned_to' => $actor->id,
            'workflow_instance_id' => $instanceId,
            'workflow_version_id' => 7,
            'workflow_step_id' => $stepId,
        ]);
        $staleStepId = DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => 7,
            'assignee_type' => 'ROLE',
            'assigned_role_id' => $role->id,
            'approval_route_id' => 1,
        ]);
        DB::table('tasks')->insert([
            'request_id' => $requestId,
            'assigned_to' => $actor->id,
            'workflow_instance_id' => $instanceId,
            'workflow_version_id' => 7,
            'workflow_step_id' => $staleStepId,
        ]);
        $ownRequestId = DB::table('requests')->insertGetId([
            'user_id' => $actor->id,
            'department_id' => 1,
        ]);
        $ownInstanceId = DB::table('workflow_instances')->insertGetId([
            'request_id' => $ownRequestId,
            'workflow_version_id' => 7,
            'approval_route_id' => 1,
            'current_step_id' => $stepId,
            'status_id' => 2,
        ]);
        DB::table('tasks')->insert([
            'request_id' => $ownRequestId,
            'assigned_to' => $actor->id,
            'workflow_instance_id' => $ownInstanceId,
            'workflow_version_id' => 7,
            'workflow_step_id' => $stepId,
        ]);

        $taskIds = app(DataAccessScopeService::class)
            ->tasks($actor, $role)
            ->pluck('tasks.id')
            ->all();

        $this->assertSame([$validTaskId], $taskIds);
    }

    public function test_final_approver_task_scope_includes_assigned_tasks_across_departments(): void
    {
        $role = Role::query()->create([
            'role_name' => 'Final Approver',
            'is_active' => true,
        ]);
        $actor = $this->createUser('Page approver');
        $otherApprover = $this->createUser('Other approver');
        $actor->forceFill([
            'department_id' => 1,
            'account_status_id' => 1,
        ])->save();
        $otherApprover->forceFill([
            'department_id' => 1,
            'account_status_id' => 1,
        ])->save();
        $this->assignRole($actor, $role);
        $this->assignRole($otherApprover, $role);

        $permissionId = DB::table('permissions')->insertGetId([
            'permission_name' => 'approvals.view',
        ]);
        DB::table('permission_role')->insert([
            'role_id' => $role->id,
            'permission_id' => $permissionId,
        ]);
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'ACCOUNT_STATUS', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'ACTIVE', 'is_active' => true],
            ['id' => 2, 'category_id' => 2, 'value_code' => 'IN_PROGRESS', 'is_active' => true],
        ]);
        DB::table('departments')->insert([
            ['id' => 1, 'department_name' => 'Finance', 'is_active' => true],
            ['id' => 2, 'department_name' => 'HR', 'is_active' => true],
        ]);

        for ($index = 0; $index < 27; $index++) {
            $requestId = DB::table('requests')->insertGetId([
                'user_id' => $this->createUser("Page requester {$index}")->id,
                'department_id' => 1,
            ]);
            $stepId = DB::table('workflow_steps')->insertGetId([
                'workflow_version_id' => 7,
                'assignee_type' => 'ROLE',
                'assigned_role_id' => $role->id,
            ]);
            $instanceId = DB::table('workflow_instances')->insertGetId([
                'request_id' => $requestId,
                'workflow_version_id' => 7,
                'current_step_id' => $stepId,
                'status_id' => 2,
            ]);
            DB::table('tasks')->insert([
                'request_id' => $requestId,
                'assigned_to' => $actor->id,
                'workflow_instance_id' => $instanceId,
                'workflow_version_id' => 7,
                'workflow_step_id' => $stepId,
            ]);
        }

        $outOfDepartmentRequestId = DB::table('requests')->insertGetId([
            'user_id' => $this->createUser('Out-of-department requester')->id,
            'department_id' => 2,
        ]);
        $outOfDepartmentStepId = DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => 7,
            'assignee_type' => 'ROLE',
            'assigned_role_id' => $role->id,
        ]);
        $outOfDepartmentInstanceId = DB::table('workflow_instances')->insertGetId([
            'request_id' => $outOfDepartmentRequestId,
            'workflow_version_id' => 7,
            'current_step_id' => $outOfDepartmentStepId,
            'status_id' => 2,
        ]);
        DB::table('tasks')->insert([
            'request_id' => $outOfDepartmentRequestId,
            'assigned_to' => $actor->id,
            'workflow_instance_id' => $outOfDepartmentInstanceId,
            'workflow_version_id' => 7,
            'workflow_step_id' => $outOfDepartmentStepId,
        ]);

        $unassignedRequestId = DB::table('requests')->insertGetId([
            'user_id' => $this->createUser('Unassigned requester')->id,
            'department_id' => 1,
        ]);
        $unassignedStepId = DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => 7,
            'assignee_type' => 'ROLE',
            'assigned_role_id' => $role->id,
        ]);
        $unassignedInstanceId = DB::table('workflow_instances')->insertGetId([
            'request_id' => $unassignedRequestId,
            'workflow_version_id' => 7,
            'current_step_id' => $unassignedStepId,
            'status_id' => 2,
        ]);
        DB::table('tasks')->insert([
            'request_id' => $unassignedRequestId,
            'assigned_to' => $otherApprover->id,
            'workflow_instance_id' => $unassignedInstanceId,
            'workflow_version_id' => 7,
            'workflow_step_id' => $unassignedStepId,
        ]);

        $scope = app(DataAccessScopeService::class)->tasks($actor, $role);
        $firstPage = (clone $scope)
            ->orderBy('tasks.id')
            ->paginate(25, ['tasks.*'], 'page', 1);
        $secondPage = (clone $scope)
            ->orderBy('tasks.id')
            ->paginate(25, ['tasks.*'], 'page', 2);

        $this->assertSame(28, $firstPage->total());
        $this->assertCount(25, $firstPage->items());
        $this->assertSame(2, $firstPage->lastPage());
        $this->assertSame(28, $secondPage->total());
        $this->assertCount(3, $secondPage->items());
        $this->assertSame(2, $secondPage->currentPage());
        $this->assertSame(
            1,
            (clone $scope)
                ->whereHas('request', fn ($query) =>
                    $query->where('requests.department_id', 2)
                )
                ->count()
        );
        $emptyPage = (clone $scope)
            ->whereHas('request', fn ($query) =>
                $query->where('requests.department_id', 2)
            )
            ->paginate(25, ['tasks.*'], 'page', 1);
        $this->assertCount(1, $emptyPage->items());
        $this->assertSame(1, $emptyPage->total());
        $this->assertSame(1, $emptyPage->lastPage());
    }

    public function test_dashboard_metrics_and_history_use_the_selected_role_scope(): void
    {
        $actor = $this->createUser('Requester');
        $otherUser = $this->createUser('Other employee');
        $role = Role::query()->create([
            'role_name' => 'Employee/Requester',
            'is_active' => true,
        ]);
        $this->assignRole($actor, $role);
        $actor->forceFill([
            'department_id' => 1,
            'account_status_id' => 1,
            'employee_number' => 'EMP-001',
        ])->save();
        $otherUser->forceFill([
            'department_id' => 2,
            'account_status_id' => 1,
            'employee_number' => 'EMP-002',
        ])->save();
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'ACCOUNT_STATUS', 'is_active' => true],
            ['id' => 2, 'category_code' => 'REQUEST_STATUS', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'ACTIVE', 'label' => 'Active', 'is_active' => true],
            ['id' => 2, 'category_id' => 2, 'value_code' => 'SUBMITTED', 'label' => 'Submitted', 'is_active' => true],
        ]);
        DB::table('departments')->insert([
            ['id' => 1, 'department_name' => 'Finance', 'is_active' => true],
            ['id' => 2, 'department_name' => 'HR', 'is_active' => true],
        ]);
        $actorRequestId = DB::table('requests')->insertGetId([
            'user_id' => $actor->id,
            'department_id' => 1,
            'status_id' => 2,
        ]);
        $otherRequestId = DB::table('requests')->insertGetId([
            'user_id' => $otherUser->id,
            'department_id' => 2,
            'status_id' => 2,
        ]);
        $actorInstanceId = DB::table('workflow_instances')->insertGetId([
            'request_id' => $actorRequestId,
            'workflow_version_id' => 7,
            'approval_route_id' => 1,
            'current_step_id' => 1,
            'status_id' => 2,
        ]);
        $otherInstanceId = DB::table('workflow_instances')->insertGetId([
            'request_id' => $otherRequestId,
            'workflow_version_id' => 7,
            'approval_route_id' => 1,
            'current_step_id' => 1,
            'status_id' => 2,
        ]);
        DB::table('workflow_instance_histories')->insert([
            [
                'workflow_instance_id' => $actorInstanceId,
                'event_type' => 'APPROVAL_STARTED',
                'description' => 'Actor request history.',
                'performed_by' => $actor->id,
                'created_at' => now(),
            ],
            [
                'workflow_instance_id' => $otherInstanceId,
                'event_type' => 'APPROVAL_STARTED',
                'description' => 'Other request history.',
                'performed_by' => $otherUser->id,
                'created_at' => now(),
            ],
        ]);

        $repository = app(DashboardRepository::class);
        $metrics = $repository->getOverviewMetrics($actor, $role);
        $activities = $repository->getRecentActivities($actor, $role);

        $this->assertSame(1, $metrics['total_employees']);
        $this->assertSame(1, $metrics['active_employees']);
        $this->assertSame(1, $metrics['total_departments']);
        $this->assertSame(1, $metrics['pending_requests']);
        $this->assertCount(1, $activities);
        $this->assertSame('Actor request history.', $activities->first()->description);
    }

    private function createUser(string $name): User
    {
        return User::query()->create([
            'name' => $name,
            'company_email' => strtolower(str_replace(' ', '.', $name)) . '@example.test',
            'password' => 'test-password',
        ]);
    }

    private function assignRole(User $user, Role $role): void
    {
        $user->roles()->attach($role->id, ['assigned_at' => now()]);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('company_email')->unique();
            $table->string('password');
            $table->string('employee_number')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('account_status_id')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('role_name');
            $table->boolean('is_active');
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamp('assigned_at')->nullable();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('permission_name');
        });

        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
        });

        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('category_code');
            $table->boolean('is_active');
        });

        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->string('label')->nullable();
            $table->boolean('is_active');
        });

        Schema::create('departments', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('department_name');
            $table->boolean('is_active');
        });

        Schema::create('requests', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('status_id')->nullable();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
        });

        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('workflow_version_id');
            $table->string('assignee_type');
            $table->unsignedBigInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('eligibility_role_id')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->unsignedBigInteger('eligibility_department_id')->nullable();
            $table->unsignedBigInteger('approval_route_id')->nullable();
        });

        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('workflow_version_id');
            $table->unsignedBigInteger('approval_route_id')->nullable();
            $table->unsignedBigInteger('current_step_id');
            $table->unsignedBigInteger('status_id');
        });

        Schema::create('workflow_instance_histories', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('workflow_instance_id');
            $table->string('event_type');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('assigned_to');
            $table->unsignedBigInteger('workflow_instance_id');
            $table->unsignedBigInteger('workflow_version_id');
            $table->unsignedBigInteger('workflow_step_id');
        });
    }
}
