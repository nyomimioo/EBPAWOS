<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\OfficerActingAuthorityResolver;
use App\Services\ReportsService;
use App\Services\WorkflowStepAssigneeEligibility;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesSystemMessageFixtures;
use Tests\TestCase;

class ReportsDbacIntegrationTest extends TestCase
{
    use CreatesSystemMessageFixtures;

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

    public function test_department_manager_totals_trends_and_filters_stay_in_scope(): void
    {
        $manager = $this->createUser([2], 1);
        $role = Role::query()->findOrFail(2);
        $this->grant($role, 'reports.view');
        $this->grant($role, 'reports.export');

        $this->createRequest(1, '2025-01-01 00:00:00');
        $this->createRequest(1, '2025-01-31 23:59:59');
        $this->createRequest(2, '2025-01-15 12:00:00');

        $response = $this->actingAs($manager)
            ->withSession(['selected_role_id' => $role->id])
            ->get('/reports?date_from=2025-01-01&date_to=2025-01-31');

        $response->assertOk()->assertSee('Total Requests');
        $reportData = app(ReportsService::class)->getReportData(
            $manager,
            $role,
            ['date_from' => '2025-01-01', 'date_to' => '2025-01-31']
        );
        $this->assertSame(2, $reportData['request_summary']['total']);
        $this->assertSame([
            ['period' => '2025-01', 'total' => 2],
        ], $reportData['monthly_trend']->all());

        $this->get('/reports?department_id=2', [
            'Accept' => 'application/json',
        ])->assertUnprocessable();
    }

    public function test_hr_report_uses_hr_role_and_responsibility_department(): void
    {
        $officer = $this->createUser([4], 1);
        $role = Role::query()->findOrFail(4);
        $this->grant($role, 'reports.view');

        $inside = $this->createRequest(1, '2025-02-01 10:00:00');
        $outside = $this->createRequest(2, '2025-02-02 10:00:00');
        $this->attachTaskToRole($inside, $role);
        $this->attachTaskToRole($outside, $role);

        $response = $this->actingAs($officer)
            ->withSession(['selected_role_id' => $role->id])
            ->get('/reports');

        $response->assertOk()->assertSee('Employee Onboarding Overview');
        $reportData = app(ReportsService::class)->getReportData($officer, $role);
        $this->assertSame(1, $reportData['request_summary']['total']);
        $this->assertTrue($reportData['show_onboarding_reports']);
    }

    public function test_finance_report_uses_only_selected_officer_responsibility(): void
    {
        $officer = $this->createUser([5], 1);
        $role = Role::query()->findOrFail(5);
        $this->grant($role, 'reports.view');

        $financeRequest = $this->createRequest(1, '2025-03-01 09:00:00');
        $hrRequest = $this->createRequest(1, '2025-03-02 09:00:00');
        $this->attachTaskToRole($financeRequest, $role);
        $this->attachTaskToRole($hrRequest, Role::query()->findOrFail(4));

        $this->actingAs($officer)
            ->withSession(['selected_role_id' => $role->id])
            ->get('/reports')
            ->assertOk();

        $reportData = app(ReportsService::class)->getReportData($officer, $role);
        $this->assertSame(1, $reportData['request_summary']['total']);
        $this->assertFalse($reportData['show_onboarding_reports']);
    }

    public function test_role_switching_changes_report_scope_and_export_uses_same_scope(): void
    {
        $user = $this->createUser([1, 5], 1);
        $administrator = Role::query()->findOrFail(1);
        $finance = Role::query()->findOrFail(5);
        foreach ([$administrator, $finance] as $role) {
            $this->grant($role, 'reports.view');
            $this->grant($role, 'reports.export');
        }

        $inside = $this->createRequest(1, '2025-04-01 08:00:00');
        $outside = $this->createRequest(2, '2025-04-02 08:00:00');
        $this->attachTaskToRole($inside, $finance);
        $this->attachTaskToRole($outside, $finance);

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $finance->id])
            ->get('/reports')
            ->assertOk();
        $financeData = app(ReportsService::class)->getReportData($user, $finance);
        $this->assertSame(1, $financeData['request_summary']['total']);
        $this->assertSame(1, $financeData['type_breakdown']->first()['total']);
        $financeCsv = $this->get('/reports/export/csv')->streamedContent();
        $this->assertStringContainsString('"Total Requests",1', $financeCsv);

        $this->post(route('role-context.store'), ['role_id' => $administrator->id])
            ->assertRedirect(route('role-context.show'));
        $this->get('/reports')->assertOk();
        $adminData = app(ReportsService::class)->getReportData($user, $administrator);
        $this->assertSame(2, $adminData['request_summary']['total']);

        $csvResponse = $this->get('/reports/export/csv');
        $csvResponse->assertOk();
        $csv = $csvResponse->streamedContent();
        $this->assertStringContainsString('"Total Requests",2', $csv);
    }

    public function test_empty_report_and_inclusive_date_bounds_are_supported(): void
    {
        $manager = $this->createUser([2], 1);
        $role = Role::query()->findOrFail(2);
        $this->grant($role, 'reports.view');

        $this->createRequest(1, '2025-05-01 00:00:00');
        $this->createRequest(1, '2025-05-31 23:59:59');

        $data = app(ReportsService::class)->getReportData(
            $manager,
            $role,
            ['date_from' => '2025-05-01', 'date_to' => '2025-05-31']
        );
        $this->assertSame(2, $data['request_summary']['total']);
        $this->assertSame(2, $data['monthly_trend']->first()['total']);

        $empty = app(ReportsService::class)->getReportData(
            $manager,
            $role,
            ['date_from' => '2025-06-01', 'date_to' => '2025-06-30']
        );
        $this->assertSame(0, $empty['request_summary']['total']);
        $this->assertCount(0, $empty['monthly_trend']);
        $this->assertCount(0, $empty['status_breakdown']);
    }

    private function bindAuthorityResolvers(): void
    {
        $managerEligibility = \Mockery::mock(WorkflowStepAssigneeEligibility::class);
        $managerEligibility->shouldReceive('authorizedDepartmentIdsFor')
            ->andReturnUsing(fn (User $actor, Role $role): array => $role->role_name === 'Department Manager' ? [1] : []
            );
        $this->app->instance(
            WorkflowStepAssigneeEligibility::class,
            $managerEligibility
        );

        $officerAuthority = \Mockery::mock(OfficerActingAuthorityResolver::class);
        $officerAuthority->shouldReceive('isOfficerRole')
            ->andReturnUsing(fn (?Role $role): bool => $role !== null
                && in_array(
                    $role->role_name,
                    ['HR Officer', 'Finance Officer', 'IT Officer'],
                    true
                )
            );
        $officerAuthority->shouldReceive('authorizedDepartmentIdsFor')
            ->andReturnUsing(fn (User $actor, Role $role): array => in_array(
                $role->role_name,
                ['HR Officer', 'Finance Officer', 'IT Officer'],
                true
            ) ? [1] : []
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

    private function createUser(array $roleIds, int $departmentId): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'User '.(DB::table('users')->count() + 1),
            'employee_number' => 'EMP-'.(DB::table('users')->count() + 1),
            'department_id' => $departmentId,
            'password' => 'password',
        ]);

        foreach ($roleIds as $roleId) {
            DB::table('role_user')->insert([
                'user_id' => $id,
                'role_id' => $roleId,
            ]);
        }

        return User::query()->findOrFail($id);
    }

    private function createRequest(int $departmentId, string $submittedAt): int
    {
        $requester = $this->createUser([], $departmentId);

        return DB::table('requests')->insertGetId([
            'user_id' => $requester->id,
            'request_type_id' => 1,
            'department_id' => $departmentId,
            'status_id' => 1,
            'submitted_at' => $submittedAt,
        ]);
    }

    private function attachTaskToRole(int $requestId, Role $role): void
    {
        $stepId = DB::table('workflow_steps')->insertGetId([
            'assignee_type' => 'ROLE',
            'assigned_role_id' => $role->id,
            'eligibility_role_id' => null,
        ]);

        DB::table('tasks')->insert([
            'request_id' => $requestId,
            'workflow_step_id' => $stepId,
        ]);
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

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('employee_number')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('account_status_id')->nullable();
            $table->unsignedBigInteger('onboarding_status_id')->nullable();
            $table->string('company_email')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamp('assigned_at')->nullable();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('permission_name');
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
        });
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('merged_into_department_id')->nullable();
        });
        Schema::create('requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('request_type_id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('status_id');
            $table->dateTime('submitted_at')->nullable();
        });
        Schema::create('request_types', function (Blueprint $table): void {
            $table->id();
            $table->string('type_name');
            $table->boolean('is_active')->default(true);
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
        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->id();
            $table->string('assignee_type');
            $table->unsignedBigInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('eligibility_role_id')->nullable();
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('workflow_step_id');
        });
        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_id');
        });
        Schema::create('approval_actions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_instance_id');
            $table->unsignedBigInteger('action_id')->nullable();
            $table->dateTime('acted_at')->nullable();
        });
        Schema::create('employee_invitations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('invitation_status_id')->nullable();
            $table->dateTime('sent_at')->nullable();
        });

        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'System Administrator', 'is_active' => true],
            ['id' => 2, 'role_name' => 'Department Manager', 'is_active' => true],
            ['id' => 3, 'role_name' => 'Employee/Requester', 'is_active' => true],
            ['id' => 4, 'role_name' => 'HR Officer', 'is_active' => true],
            ['id' => 5, 'role_name' => 'Finance Officer', 'is_active' => true],
        ]);
        DB::table('departments')->insert([
            ['id' => 1, 'department_name' => 'Finance', 'is_active' => true],
            ['id' => 2, 'department_name' => 'HR', 'is_active' => true],
        ]);
        DB::table('request_types')->insert([
            ['id' => 1, 'type_name' => 'Leave', 'is_active' => true],
        ]);
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'REQUEST_STATUS', 'is_active' => true],
            ['id' => 2, 'category_code' => 'ACCOUNT_STATUS', 'is_active' => true],
            ['id' => 3, 'category_code' => 'ONBOARDING_STATUS', 'is_active' => true],
            ['id' => 4, 'category_code' => 'INVITATION_STATUS', 'is_active' => true],
            ['id' => 5, 'category_code' => 'APPROVAL_ACTION', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'SUBMITTED', 'label' => 'Submitted', 'is_active' => true],
            ['id' => 2, 'category_id' => 2, 'value_code' => 'ACTIVE', 'label' => 'Active', 'is_active' => true],
            ['id' => 3, 'category_id' => 3, 'value_code' => 'PENDING_ACTIVATION', 'label' => 'Pending Activation', 'is_active' => true],
            ['id' => 4, 'category_id' => 4, 'value_code' => 'SENT', 'label' => 'Sent', 'is_active' => true],
            ['id' => 5, 'category_id' => 4, 'value_code' => 'PENDING', 'label' => 'Pending', 'is_active' => true],
            ['id' => 6, 'category_id' => 5, 'value_code' => 'APPROVE', 'label' => 'Approved', 'is_active' => true],
        ]);
    }
}
