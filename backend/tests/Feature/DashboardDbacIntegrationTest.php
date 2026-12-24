<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\OfficerActingAuthorityResolver;
use App\Services\WorkflowStepAssigneeEligibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesSystemMessageFixtures;
use Tests\TestCase;

class DashboardDbacIntegrationTest extends TestCase
{
    use CreatesSystemMessageFixtures;

    private array $roles = [];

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
        $this->createSystemMessageFixtures();
        $this->bindAuthorityResolvers();
    }

    public function test_selected_role_switching_changes_admin_and_employee_data(): void
    {
        $user = $this->createUser([
            'System Administrator',
            'Employee/Requester',
        ], 1);
        $otherEmployee = $this->createUser(['Employee/Requester'], 2);
        $this->createRequest($user, 1, 'SUBMITTED', '2026-12-10 10:00:00', 'My request');
        $this->createRequest($otherEmployee, 2, 'APPROVED', '2026-12-11 10:00:00', 'Other request');

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'action' => 'UPDATED',
            'module' => 'users',
            'description' => 'System audit entry',
            'target_type' => User::class,
            'target_id' => $user->id,
            'created_at' => now(),
        ]);

        $service = app(DashboardService::class);
        $admin = $service->getDashboardData(
            $user,
            $this->roles['System Administrator']
        );
        $employee = $service->getDashboardData(
            $user,
            $this->roles['Employee/Requester']
        );

        $this->assertSame('administrator', $admin['dashboard']['key']);
        $this->assertSame(2, $this->cardValue($admin, 'Total employees'));
        $this->assertFalse($admin['showTaskData']);
        $this->assertCount(1, $admin['recentActivities']);
        $this->assertSame('employee', $employee['dashboard']['key']);
        $this->assertSame(1, $this->cardValue($employee, 'My requests'));
        $this->assertSame(
            ['My request'],
            $employee['recentRequests']->pluck('title')->all()
        );
        $this->assertCount(0, $employee['recentActivities']);
    }

    public function test_employee_dashboard_contains_only_personal_requests_and_notifications(): void
    {
        $employee = $this->createUser(['Employee/Requester'], 1);
        $otherEmployee = $this->createUser(['Employee/Requester'], 1);
        $this->createRequest($employee, 1, 'DRAFT', null, 'My draft');
        $this->createRequest($employee, 1, 'APPROVED', '2026-12-15 12:00:00', 'My approved request');
        $this->createRequest($otherEmployee, 1, 'REJECTED', '2026-12-16 12:00:00', 'Private request');
        DB::table('notifications')->insert([
            ['user_id' => $employee->id, 'title' => 'My notice', 'message' => 'Personal'],
            ['user_id' => $otherEmployee->id, 'title' => 'Other notice', 'message' => 'Private'],
        ]);

        $data = app(DashboardService::class)->getDashboardData(
            $employee,
            $this->roles['Employee/Requester']
        );

        $this->assertSame(2, $this->cardValue($data, 'My requests'));
        $this->assertSame(1, $this->cardValue($data, 'Draft requests'));
        $this->assertSame(
            ['My approved request', 'My draft'],
            $data['recentRequests']->pluck('title')->all()
        );
        $this->assertSame(['My notice'], $data['notifications']->pluck('title')->all());
        $this->assertSame(
            ['APPROVED', 'DRAFT'],
            collect($data['statusBreakdown'])->pluck('code')->sort()->values()->all()
        );
    }

    public function test_department_manager_dashboard_filters_counts_and_trends_to_authorized_departments(): void
    {
        $manager = $this->createUser(['Department Manager'], 1);
        $requester = $this->createUser(['Employee/Requester'], 1);
        $outsideRequester = $this->createUser(['Employee/Requester'], 2);
        $insideId = $this->createRequest(
            $requester,
            1,
            'APPROVED',
            '2026-12-01 00:00:00',
            'Authorized request'
        );
        $outsideId = $this->createRequest(
            $outsideRequester,
            2,
            'REJECTED',
            '2026-12-01 23:59:59',
            'Other department request'
        );
        $this->createWorkflowForRequest(
            $insideId,
            [$this->roles['Department Manager']],
            0,
            $manager->id
        );
        $this->createWorkflowForRequest(
            $outsideId,
            [$this->roles['Department Manager']],
            0,
            $manager->id
        );

        $service = app(DashboardService::class);
        $data = $service->getDashboardData(
            $manager,
            $this->roles['Department Manager'],
            ['date_from' => '2026-12-01', 'date_to' => '2026-12-01']
        );
        $outsideDepartment = $service->getDashboardData(
            $manager,
            $this->roles['Department Manager'],
            ['department_id' => 2]
        );
        $activityData = $service->getDashboardData(
            $manager,
            $this->roles['Department Manager']
        );

        $this->actingAs($manager)
            ->withSession([
                'selected_role_id' => $this->roles['Department Manager']->id,
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Current approval tasks')
            ->assertDontSee('Dashboard filters')
            ->assertSee('Authorized request')
            ->assertDontSee('Other department request');

        $this->get(route('dashboard', ['department_id' => 2]))
            ->assertOk()
            ->assertSee('No requests match these filters.')
            ->assertDontSee('Authorized request')
            ->assertDontSee('Other department request');

        $this->assertSame(1, $this->cardValue($data, 'Approved requests'));
        $this->assertSame(1, $this->cardValue($data, 'Awaiting my approval'));
        $this->assertSame(1, $data['monthlyTrend'][0]['total']);
        $this->assertCount(1, $activityData['recentActivities']);
        $this->assertSame(['Finance'], $data['filterOptions']['departments']->pluck('department_name')->all());
        $this->assertSame(0, $this->cardValue($outsideDepartment, 'Approved requests'));
        $this->assertSame(0, $this->cardValue($outsideDepartment, 'Department employees'));
        $this->assertSame([], $outsideDepartment['monthlyTrend']);
    }

    public function test_hr_finance_and_it_dashboards_use_only_the_selected_responsibility_role(): void
    {
        $requester = $this->createUser(['Employee/Requester'], 1);
        $taskRoles = ['HR Officer', 'Finance Officer', 'IT Officer'];
        $officers = [];

        foreach ($taskRoles as $roleName) {
            $officer = $this->createUser([$roleName], 1);
            $requestId = $this->createRequest(
                $requester,
                1,
                'PENDING_SPECIALIST_REVIEW',
                '2026-12-12 09:00:00',
                $roleName.' request'
            );
            $this->createWorkflowForRequest(
                $requestId,
                [$this->roles[$roleName]],
                0,
                $officer->id
            );
            $task = DB::table('tasks')
                ->where('request_id', $requestId)
                ->first(['id', 'workflow_instance_id', 'workflow_step_id']);
            DB::table('approval_actions')->insert([
                'workflow_instance_id' => $task->workflow_instance_id,
                'workflow_version_id' => 1,
                'workflow_step_id' => $task->workflow_step_id,
                'acted_by' => $officer->id,
                'action_id' => $this->lookupId('APPROVAL_ACTION', 'APPROVE'),
                'acted_at' => now(),
                'task_id' => $task->id,
                'selected_role_id' => $this->roles[$roleName]->id,
            ]);
            $officers[$roleName] = $officer;
        }

        foreach ($taskRoles as $roleName) {
            $data = app(DashboardService::class)->getDashboardData(
                $officers[$roleName],
                $this->roles[$roleName]
            );

            $this->assertSame(1, $this->cardValue($data, 'Pending tasks'));
            $this->assertSame(1, $this->cardValue($data, 'Assigned to me'));
            $this->assertSame(1, $this->cardValue($data, 'Completed by me'));
            $this->assertSame(
                [$roleName.' request'],
                $data['recentRequests']->pluck('title')->all()
            );
            $this->assertCount(1, $data['requestTypeBreakdown']);
            if ($roleName === 'HR Officer') {
                $this->assertArrayHasKey('onboarding', $data);
            }
        }

        $this->actingAs($officers['HR Officer'])
            ->withSession([
                'selected_role_id' => $this->roles['HR Officer']->id,
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Dashboard filters');
    }

    public function test_final_approver_dashboard_excludes_earlier_steps_and_other_requesters_tasks(): void
    {
        $approver = $this->createUser(['Final Approver'], 1);
        $requester = $this->createUser(['Employee/Requester'], 1);
        $finalRequestId = $this->createRequest(
            $requester,
            1,
            'PENDING_FINAL_APPROVAL',
            '2026-12-18 10:00:00',
            'Final approval request'
        );
        $taskIds = $this->createWorkflowForRequest(
            $finalRequestId,
            [
                $this->roles['HR Officer'],
                $this->roles['Final Approver'],
            ],
            1,
            $approver->id
        );
        $otherRequestId = $this->createRequest(
            $requester,
            1,
            'PENDING_SPECIALIST_REVIEW',
            '2026-12-18 11:00:00',
            'Earlier step only'
        );
        $this->createWorkflowForRequest(
            $otherRequestId,
            [$this->roles['HR Officer']],
            0,
            $approver->id
        );

        $data = app(DashboardService::class)->getDashboardData(
            $approver,
            $this->roles['Final Approver']
        );

        $this->assertSame(1, $this->cardValue($data, 'Awaiting final approval'));
        $this->assertSame([$taskIds[1]], $data['recentTasks']->pluck('id')->all());
        $this->assertSame(['Final approval request'], $data['recentRequests']->pluck('title')->all());
    }

    public function test_system_administrator_dashboard_includes_workflow_and_manager_overview_without_tasks(): void
    {
        $admin = $this->createUser(['System Administrator'], 1);
        $primary = $this->createUser(['Department Manager'], 1);
        $acting = $this->createUser(['Department Manager'], 1);
        $activeWorkflowId = $this->createWorkflow('ACTIVE', 'PUBLISHED');

        DB::table('department_manager_assignments')->insert([
            'department_id' => 1,
            'user_id' => $primary->id,
            'assignment_type' => 'PRIMARY',
            'status_id' => $this->lookupId('MANAGER_ASSIGNMENT_STATUS', 'ACTIVE'),
        ]);
        DB::table('department_manager_assignments')->insert([
            'department_id' => 1,
            'user_id' => $acting->id,
            'previous_primary_user_id' => $primary->id,
            'assignment_type' => 'ACTING',
            'status_id' => $this->lookupId('MANAGER_ASSIGNMENT_STATUS', 'ACTIVE'),
            'effective_start_at' => now()->subDay(),
            'effective_end_at' => now()->addDay(),
        ]);
        DB::table('audit_logs')->insert([
            'user_id' => $admin->id,
            'action' => 'PUBLISHED',
            'module' => 'workflows',
            'description' => 'Workflow published',
            'target_type' => 'workflow',
            'target_id' => $activeWorkflowId,
            'created_at' => now(),
        ]);

        $data = app(DashboardService::class)->getDashboardData(
            $admin,
            $this->roles['System Administrator']
        );

        $this->assertSame(1, $data['workflowSummary']['active_workflows']);
        $this->assertSame(1, $data['workflowSummary']['published_workflows']);
        $this->assertSame(1, $data['managerAssignmentSummary']['primary']);
        $this->assertSame(1, $data['managerAssignmentSummary']['acting']);
        $this->assertSame(1, $data['systemActivity']['events_in_period']);
        $this->assertFalse($data['showTaskData']);
        $this->assertCount(0, $data['recentTasks']);
    }

    public function test_dashboard_http_route_renders_only_the_currently_selected_role(): void
    {
        $user = $this->createUser([
            'System Administrator',
            'Employee/Requester',
        ], 1);
        $otherEmployee = $this->createUser(['Employee/Requester'], 2);
        $this->createRequest($user, 1, 'SUBMITTED', '2026-12-10 10:00:00', 'My private request');
        $this->createRequest($otherEmployee, 2, 'APPROVED', '2026-12-11 10:00:00', 'Other private request');

        $this->actingAs($user)
            ->withSession([
                'selected_role_id' => $this->roles['System Administrator']->id,
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('System Administration')
            ->assertSee('System Administrator')
            ->assertSee('My Profile')
            ->assertSee('href="'.route('profile.show').'"', false)
            ->assertSee('Logout')
            ->assertDontSee('Request Management')
            ->assertSee('Workflow publication status')
            ->assertDontSee('Current approval tasks')
            ->assertDontSee('Start a request')
            ->assertDontSee('My private request')
            ->assertDontSee('Other private request');
        $this->assertFalse($user->hasPermission('approvals.view'));

        $this->post(route('role-context.store'), [
            'role_id' => $this->roles['Employee/Requester']->id,
        ])->assertRedirect(route('dashboard'))
            ->assertSessionHas(
                'selected_role_id',
                $this->roles['Employee/Requester']->id
            );

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('My Requests')
            ->assertSee('Request Management')
            ->assertSee('Start a request')
            ->assertSee('Dashboard filters')
            ->assertSee('My private request')
            ->assertDontSee('Other private request')
            ->assertDontSee('System Administration');
    }

    private function bindAuthorityResolvers(): void
    {
        $managerEligibility = \Mockery::mock(WorkflowStepAssigneeEligibility::class);
        $managerEligibility->shouldReceive('authorizedDepartmentIdsFor')
            ->andReturnUsing(fn (User $actor, Role $role): array => $role->role_name === 'Department Manager' ? [1] : []
            );
        $managerEligibility->shouldReceive('eligibleUsersQuery')
            ->andReturnUsing(fn (Role $role, Department $department): Builder => User::query()
            );
        $this->app->instance(
            WorkflowStepAssigneeEligibility::class,
            $managerEligibility
        );

        $officerAuthority = \Mockery::mock(OfficerActingAuthorityResolver::class);
        $officerAuthority->shouldReceive('isOfficerRole')
            ->andReturnUsing(fn (?Role $role): bool => $role !== null
                && in_array($role->role_name, ['HR Officer', 'Finance Officer', 'IT Officer'], true)
            );
        $officerAuthority->shouldReceive('authorizedDepartmentIdsFor')
            ->andReturnUsing(fn (User $actor, Role $role): array => in_array($role->role_name, ['HR Officer', 'Finance Officer', 'IT Officer'], true)
                    ? [1]
                    : []
            );
        $officerAuthority->shouldReceive('authorizedScopeTuplesFor')
            ->andReturn([]);
        $officerAuthority->shouldReceive('legacyAuthorizedDepartmentIdsFor')
            ->andReturnUsing(fn (User $actor, Role $role): array => in_array(
                $role->role_name,
                ['HR Officer', 'Finance Officer', 'IT Officer'],
                true
            ) ? [1] : []);
        $this->app->instance(
            OfficerActingAuthorityResolver::class,
            $officerAuthority
        );
    }

    private function createUser(array $roleNames, int $departmentId): User
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'User '.(DB::table('users')->count() + 1),
            'employee_number' => 'EMP-'.(DB::table('users')->count() + 1),
            'department_id' => $departmentId,
            'account_status_id' => $this->lookupId('ACCOUNT_STATUS', 'ACTIVE'),
            'password' => 'test-password',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::query()->findOrFail($userId);

        foreach ($roleNames as $roleName) {
            $role = $this->roles[$roleName] ??= $this->createRole($roleName);
            $user->roles()->attach($role->id, ['assigned_at' => now()]);
        }

        return $user;
    }

    private function createRole(string $roleName): Role
    {
        $role = Role::query()->create([
            'role_name' => $roleName,
            'is_active' => true,
        ]);
        $this->grant($role, 'dashboard.view');
        $this->grant($role, 'requests.view');
        if (! in_array($roleName, ['System Administrator', 'Employee/Requester'], true)) {
            $this->grant($role, 'approvals.view');
        }
        if ($roleName === 'Employee/Requester') {
            $this->grant($role, 'requests.submit');
        }

        return $role;
    }

    private function createRequest(
        User $requester,
        int $departmentId,
        string $statusCode,
        ?string $submittedAt,
        string $title
    ): int {
        return DB::table('requests')->insertGetId([
            'reference_number' => 'REQ-'.(DB::table('requests')->count() + 1),
            'user_id' => $requester->id,
            'request_type_id' => 1,
            'department_id' => $departmentId,
            'title' => $title,
            'status_id' => $this->lookupId('REQUEST_STATUS', $statusCode),
            'submitted_at' => $submittedAt,
            'created_at' => $submittedAt ?? now(),
            'updated_at' => now(),
        ]);
    }

    private function createWorkflowForRequest(
        int $requestId,
        array $stepRoles,
        int $currentStepIndex,
        int $assigneeId
    ): array {
        $stepIds = [];
        foreach ($stepRoles as $role) {
            $stepIds[] = DB::table('workflow_steps')->insertGetId([
                'workflow_version_id' => 1,
                'assignee_type' => 'ROLE',
                'assigned_role_id' => $role->id,
                'approval_route_id' => null,
            ]);
        }

        $instanceId = DB::table('workflow_instances')->insertGetId([
            'request_id' => $requestId,
            'workflow_version_id' => 1,
            'current_step_id' => $stepIds[$currentStepIndex],
            'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'IN_PROGRESS'),
        ]);

        $taskIds = [];
        foreach ($stepIds as $stepId) {
            $taskIds[] = DB::table('tasks')->insertGetId([
                'request_id' => $requestId,
                'assigned_to' => $assigneeId,
                'workflow_instance_id' => $instanceId,
                'workflow_version_id' => 1,
                'workflow_step_id' => $stepId,
                'task_title' => 'Review request',
                'status_id' => $this->lookupId('TASK_STATUS', 'PENDING'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ($stepIds as $stepId) {
            DB::table('workflow_instance_histories')->insert([
                'workflow_instance_id' => $instanceId,
                'workflow_version_id' => 1,
                'event_type' => 'TASK_CREATED',
                'to_step_id' => $stepId,
                'performed_by' => $assigneeId,
                'description' => 'Workflow step activity',
                'created_at' => now(),
            ]);
        }

        return $taskIds;
    }

    private function createWorkflow(string $workflowStatus, string $versionStatus): int
    {
        $workflowId = DB::table('workflows')->insertGetId([
            'request_type_id' => 1,
            'workflow_name' => 'Leave approval',
            'status_id' => $this->lookupId('WORKFLOW_STATUS', $workflowStatus),
        ]);
        DB::table('workflow_versions')->insert([
            'id' => 1,
            'workflow_id' => $workflowId,
            'version_number' => 1,
            'status_id' => $this->lookupId('WORKFLOW_VERSION_STATUS', $versionStatus),
        ]);

        return $workflowId;
    }

    private function grant(Role $role, string $permissionName): void
    {
        $permissionId = DB::table('permissions')
            ->where('permission_name', $permissionName)
            ->value('id');
        if (! $permissionId) {
            $permissionId = DB::table('permissions')->insertGetId([
                'permission_name' => $permissionName,
            ]);
        }

        DB::table('permission_role')->updateOrInsert([
            'role_id' => $role->id,
            'permission_id' => $permissionId,
        ]);
    }

    private function cardValue(array $data, string $label): int
    {
        $card = collect($data['cards'])->firstWhere('label', $label);

        return (int) ($card['value'] ?? 0);
    }

    private function lookupId(string $categoryCode, string $valueCode): int
    {
        return (int) DB::table('lookup_values')
            ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
            ->where('lookup_categories.category_code', $categoryCode)
            ->where('lookup_values.value_code', $valueCode)
            ->value('lookup_values.id');
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('company_email')->nullable();
            $table->string('employee_number')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('account_status_id')->nullable();
            $table->unsignedBigInteger('onboarding_status_id')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamp('assigned_at')->nullable();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('permission_name')->unique();
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->unique(['role_id', 'permission_id']);
        });
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('merged_into_department_id')->nullable();
        });
        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('category_code');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('value_code');
            $table->string('label')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });
        Schema::create('request_types', function (Blueprint $table): void {
            $table->id();
            $table->string('type_name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_number')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('request_type_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('status_id')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_version_id');
            $table->unsignedBigInteger('approval_route_id')->nullable();
            $table->string('assignee_type');
            $table->unsignedBigInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->unsignedBigInteger('eligibility_role_id')->nullable();
            $table->unsignedBigInteger('eligibility_department_id')->nullable();
        });
        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('workflow_version_id');
            $table->unsignedBigInteger('approval_route_id')->nullable();
            $table->unsignedBigInteger('current_step_id');
            $table->unsignedBigInteger('status_id');
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('workflow_instance_id');
            $table->unsignedBigInteger('workflow_version_id');
            $table->unsignedBigInteger('workflow_step_id');
            $table->string('task_title')->nullable();
            $table->unsignedBigInteger('status_id')->nullable();
            $table->dateTime('due_date')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('workflow_instance_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_instance_id');
            $table->unsignedBigInteger('workflow_version_id');
            $table->string('event_type');
            $table->unsignedBigInteger('from_step_id')->nullable();
            $table->unsignedBigInteger('to_step_id')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('approval_actions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_instance_id');
            $table->unsignedBigInteger('workflow_version_id')->nullable();
            $table->unsignedBigInteger('workflow_step_id')->nullable();
            $table->unsignedBigInteger('acted_by')->nullable();
            $table->unsignedBigInteger('action_id')->nullable();
            $table->text('comments')->nullable();
            $table->dateTime('acted_at')->nullable();
            $table->unsignedBigInteger('task_id')->nullable();
            $table->unsignedBigInteger('selected_role_id')->nullable();
            $table->unsignedBigInteger('department_manager_assignment_id')->nullable();
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('notification_type_id')->nullable();
            $table->unsignedBigInteger('system_message_id')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('related_type')->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action')->nullable();
            $table->string('module')->nullable();
            $table->text('description')->nullable();
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
        Schema::create('employee_invitations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('invitation_status_id')->nullable();
            $table->dateTime('sent_at')->nullable();
        });
        Schema::create('workflows', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_type_id')->nullable();
            $table->string('workflow_name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('status_id')->nullable();
        });
        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_id');
            $table->unsignedInteger('version_number');
            $table->unsignedBigInteger('status_id');
            $table->unsignedBigInteger('created_by')->nullable();
        });
        Schema::create('department_manager_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->string('assignment_type');
            $table->unsignedBigInteger('status_id')->nullable();
            $table->dateTime('effective_start_at')->nullable();
            $table->dateTime('effective_end_at')->nullable();
            $table->unsignedBigInteger('previous_primary_user_id')->nullable();
            $table->timestamps();
        });

        DB::table('departments')->insert([
            ['id' => 1, 'department_name' => 'Finance', 'is_active' => true],
            ['id' => 2, 'department_name' => 'HR', 'is_active' => true],
        ]);
        DB::table('request_types')->insert([
            ['id' => 1, 'type_name' => 'Leave', 'is_active' => true],
        ]);

        $categories = [
            'REQUEST_STATUS',
            'ACCOUNT_STATUS',
            'TASK_STATUS',
            'WORKFLOW_INSTANCE_STATUS',
            'APPROVAL_ACTION',
            'WORKFLOW_STATUS',
            'WORKFLOW_VERSION_STATUS',
            'MANAGER_ASSIGNMENT_STATUS',
            'ONBOARDING_STATUS',
            'INVITATION_STATUS',
        ];
        foreach ($categories as $index => $code) {
            DB::table('lookup_categories')->insert([
                'id' => $index + 1,
                'category_code' => $code,
                'is_active' => true,
            ]);
        }

        $values = [
            ['REQUEST_STATUS', 'DRAFT', 'Draft'],
            ['REQUEST_STATUS', 'SUBMITTED', 'Submitted'],
            ['REQUEST_STATUS', 'PENDING_DEPARTMENT_REVIEW', 'Pending Department Review'],
            ['REQUEST_STATUS', 'PENDING_SPECIALIST_REVIEW', 'Pending Specialist Review'],
            ['REQUEST_STATUS', 'PENDING_FINAL_APPROVAL', 'Pending Final Approval'],
            ['REQUEST_STATUS', 'APPROVED', 'Approved'],
            ['REQUEST_STATUS', 'REJECTED', 'Rejected'],
            ['ACCOUNT_STATUS', 'ACTIVE', 'Active'],
            ['TASK_STATUS', 'PENDING', 'Pending'],
            ['TASK_STATUS', 'IN_PROGRESS', 'In Progress'],
            ['TASK_STATUS', 'COMPLETED', 'Completed'],
            ['WORKFLOW_INSTANCE_STATUS', 'IN_PROGRESS', 'In Progress'],
            ['APPROVAL_ACTION', 'APPROVE', 'Approve'],
            ['APPROVAL_ACTION', 'REJECT', 'Reject'],
            ['APPROVAL_ACTION', 'RETURN', 'Return'],
            ['WORKFLOW_STATUS', 'ACTIVE', 'Active'],
            ['WORKFLOW_VERSION_STATUS', 'DRAFT', 'Draft'],
            ['WORKFLOW_VERSION_STATUS', 'PUBLISHED', 'Published'],
            ['WORKFLOW_VERSION_STATUS', 'SUPERSEDED', 'Superseded'],
            ['MANAGER_ASSIGNMENT_STATUS', 'ACTIVE', 'Active'],
            ['ONBOARDING_STATUS', 'PENDING_ACTIVATION', 'Pending Activation'],
            ['INVITATION_STATUS', 'SENT', 'Sent'],
            ['INVITATION_STATUS', 'PENDING', 'Pending'],
        ];
        foreach ($values as $index => [$category, $code, $label]) {
            DB::table('lookup_values')->insert([
                'id' => $index + 1,
                'category_id' => array_search($category, $categories, true) + 1,
                'value_code' => $code,
                'label' => $label,
                'is_active' => true,
            ]);
        }

        foreach ([
            'System Administrator',
            'Department Manager',
            'Employee/Requester',
            'HR Officer',
            'Finance Officer',
            'IT Officer',
            'Final Approver',
        ] as $roleName) {
            $this->roles[$roleName] = $this->createRole($roleName);
        }
    }
}
