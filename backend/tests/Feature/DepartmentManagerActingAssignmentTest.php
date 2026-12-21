<?php

namespace Tests\Feature;

use App\Contracts\DepartmentManagerAssignmentServiceInterface;
use App\Models\Department;
use App\Models\DepartmentManagerAssignment;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Services\WorkflowStepAssigneeEligibility;
use App\Services\WorkflowStepAssigneeResolver;
use App\Services\DataAccessScopeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSystemMessageFixtures;
use Tests\TestCase;

class DepartmentManagerActingAssignmentTest extends TestCase
{
    use CreatesSystemMessageFixtures;

    private ?User $admin = null;

    private int $adminRoleId = 1;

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
        $this->seedBaseRecords();
    }

    public function test_selected_system_administrator_can_create_assignment(): void
    {
        $target = $this->createUser([2], 1);
        $assignment = $this->createActing($target);

        $this->assertSame('ACTING', $assignment->assignment_type);
        $this->assertSame(2, $assignment->previous_primary_user_id);
    }

    public function test_selected_system_administrator_can_view_assignment_list(): void
    {
        $this->selectRole($this->admin(), 1);

        $this->actingAs($this->admin())
            ->get(route('department-manager-assignments.index'))
            ->assertOk()
            ->assertSee('Department Manager Assignments');
    }

    public function test_other_selected_role_cannot_view_assignment_list(): void
    {
        $user = $this->createUser([3], 1);
        $this->grantPermission(3, 'department-manager-assignments.view');
        $this->selectRole($user, 3);

        $this->actingAs($user)
            ->get(route('department-manager-assignments.index'))
            ->assertForbidden();
    }

    public function test_relevant_acting_and_primary_users_can_open_notification_assignment(): void
    {
        $target = $this->createUser([2], 1);
        $assignment = $this->createActing($target);

        $this->selectRole($target, 2);
        $this->actingAs($target)
            ->get(route('department-manager-assignments.notification', $assignment))
            ->assertOk();

        $primary = $this->primary();
        $this->selectRole($primary, 2);
        $this->actingAs($primary)
            ->get(route('department-manager-assignments.notification', $assignment))
            ->assertOk();
    }

    public function test_unrelated_user_cannot_open_notification_assignment(): void
    {
        $target = $this->createUser([2], 1);
        $assignment = $this->createActing($target);
        $unrelated = $this->createUser([3], 1);
        $this->selectRole($unrelated, 3);

        $this->actingAs($unrelated)
            ->get(route('department-manager-assignments.notification', $assignment))
            ->assertForbidden();
    }

    public function test_notification_view_links_to_assignment_page(): void
    {
        $target = $this->createUser([2], 1);
        $assignment = $this->createActing($target);
        $this->grantPermission(2, 'notifications.view');
        $this->selectRole($target, 2);

        DB::table('notifications')->insert([
            'user_id' => $target->id,
            'notification_type_id' => 5,
            'title' => 'Acting assignment',
            'message' => 'You were assigned.',
            'related_type' => \App\Models\DepartmentManagerAssignment::class,
            'related_id' => $assignment->id,
            'read_at' => null,
            'created_at' => now(),
        ]);

        $this->actingAs($target)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee(
                route('department-manager-assignments.notification', $assignment),
                false
            );
    }

    public function test_unauthorized_role_is_denied(): void
    {
        $user = $this->createUser([3], 1);
        $this->grantPermission(3, 'department-manager-assignments.create');
        $this->selectRole($user, 3);

        try {
            $this->service()->createActingAssignment(
                $this->assignmentData($this->createUser([2], 1)),
                $user,
                '127.0.0.1'
            );
            $this->fail('A non-System Administrator was allowed to create an assignment.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
            $this->assertTrue(true);
        }
    }

    public function test_missing_permission_is_denied(): void
    {
        DB::table('permission_role')->where('role_id', 1)->delete();
        $this->selectRole($this->admin(), 1);

        try {
            $this->service()->createActingAssignment(
                $this->assignmentData($this->createUser([2], 1)),
                $this->admin(),
                '127.0.0.1'
            );
            $this->fail('A System Administrator without permission was allowed.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
            $this->assertTrue(true);
        }
    }

    public function test_eligible_backup_manager_can_be_assigned_as_acting(): void
    {
        $target = $this->createUser([2], 1);
        $this->insertAssignment($target->id, 1, 'BACKUP');

        $assignment = $this->createActing($target);

        $this->assertSame('ACTING', $assignment->assignment_type);
        $this->assertSame($target->id, $assignment->user_id);
    }

    public function test_inactive_employee_is_rejected(): void
    {
        $target = $this->createUser([2], 1, 2);

        try {
            $this->createActing($target);
            $this->fail('Inactive employee was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('acting_user_id', $exception->errors());
        }
    }

    public function test_wrong_role_employee_is_rejected(): void
    {
        $target = $this->createUser([3], 1);

        try {
            $this->createActing($target);
            $this->fail('Wrong-role employee was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('acting_user_id', $exception->errors());
        }
    }

    public function test_wrong_department_employee_is_rejected(): void
    {
        $target = $this->createUser([2], 2);

        try {
            $this->createActing($target, null, null, 1);
            $this->fail('Wrong-department employee was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('acting_user_id', $exception->errors());
        }
    }

    public function test_current_primary_cannot_be_assigned_as_acting(): void
    {
        try {
            $this->createActing($this->primary());
            $this->fail('Current Primary Manager was accepted as Acting.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('acting_user_id', $exception->errors());
        }
    }

    public function test_future_assignment_does_not_grant_authority_early(): void
    {
        $target = $this->createUser([2], 1);
        $this->createActing(
            $target,
            now()->addDay()->startOfHour(),
            now()->addDays(2)->startOfHour()
        );

        $assignments = app(WorkflowStepAssigneeEligibility::class)
            ->departmentManagerActingAssignmentsQuery(
                Role::query()->findOrFail(2),
                Department::query()->findOrFail(1)
            )
            ->get();

        $this->assertCount(0, $assignments);
    }

    public function test_effective_acting_assignment_is_preferred_over_primary(): void
    {
        $target = $this->createUser([2], 1);
        $this->createActing($target);
        $role = Role::query()->findOrFail(2);

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve(
            $this->workflowStep(),
            $this->createUser([], 1)
        );

        $this->assertSame($target->id, $resolved->id);
        $this->assertSame(
            [1],
            app(WorkflowStepAssigneeEligibility::class)
                ->authorizedDepartmentIdsFor($target, $role)
        );
        $this->assertSame(
            [],
            app(WorkflowStepAssigneeEligibility::class)
                ->authorizedDepartmentIdsFor($this->primary(), $role)
        );
    }

    public function test_employee_scope_follows_the_current_department_manager_authority(): void
    {
        $actingManager = $this->createUser([2], 1);
        $this->createActing($actingManager);
        $administrator = $this->admin();
        $insideDepartment = $this->createUser([3], 1);
        $outsideDepartment = $this->createUser([3], 2);
        $managerRole = Role::query()->findOrFail(2);
        $scopes = app(DataAccessScopeService::class);

        $this->assertSame(
            [],
            $scopes->employees($this->primary(), $managerRole)->pluck('id')->all()
        );
        $this->assertSame(
            [2, $actingManager->id, $administrator->id, $insideDepartment->id],
            $scopes
                ->employees($actingManager, $managerRole)
                ->orderBy('id')
                ->pluck('id')
                ->all()
        );
        $this->assertNotContains(
            $outsideDepartment->id,
            $scopes->employees($actingManager, $managerRole)->pluck('id')->all()
        );
    }

    public function test_primary_authority_resumes_after_expiry(): void
    {
        $target = $this->createUser([2], 1);
        $this->createActing(
            $target,
            now()->subDays(2)->startOfHour(),
            now()->subDay()->startOfHour()
        );
        $role = Role::query()->findOrFail(2);

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve(
            $this->workflowStep(),
            $this->createUser([], 1)
        );

        $this->assertSame($this->primary()->id, $resolved->id);
        $this->assertSame(
            [1],
            app(WorkflowStepAssigneeEligibility::class)
                ->authorizedDepartmentIdsFor($this->primary(), $role)
        );
        $this->assertSame(
            [],
            app(WorkflowStepAssigneeEligibility::class)
                ->authorizedDepartmentIdsFor($target, $role)
        );
    }

    public function test_primary_authority_resumes_after_revocation(): void
    {
        $target = $this->createUser([2], 1);
        $assignment = $this->createActing($target);
        $this->service()->revokeActingAssignment(
            $assignment,
            'Primary manager returned.',
            $this->admin(),
            '127.0.0.1'
        );

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve(
            $this->workflowStep(),
            $this->createUser([], 1)
        );

        $this->assertSame($this->primary()->id, $resolved->id);
    }

    public function test_backup_without_acting_assignment_is_not_authorized(): void
    {
        $target = $this->createUser([2], 1);
        $this->insertAssignment($target->id, 1, 'BACKUP');

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve(
            $this->workflowStep(),
            $this->createUser([], 1)
        );

        $this->assertSame($this->primary()->id, $resolved->id);
    }

    public function test_acting_authority_cannot_cross_department_boundaries(): void
    {
        $target = $this->createUser([2], 1);
        $this->createActing($target);

        $assignments = app(WorkflowStepAssigneeEligibility::class)
            ->departmentManagerActingAssignmentsQuery(
                Role::query()->findOrFail(2),
                Department::query()->findOrFail(2)
            )
            ->get();

        $this->assertCount(0, $assignments);
    }

    public function test_acting_manager_cannot_approve_own_request(): void
    {
        $target = $this->createUser([2], 1);
        $this->createActing($target);

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve(
            $this->workflowStep(),
            $target
        );

        $this->assertSame($this->primary()->id, $resolved->id);
    }

    public function test_overlapping_conflicting_assignments_are_rejected(): void
    {
        $first = $this->createUser([2], 1);
        $second = $this->createUser([2], 1);
        $this->createActing($first);

        try {
            $this->createActing($second);
            $this->fail('Overlapping Acting assignment was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('effective_start_at', $exception->errors());
        }
    }

    public function test_original_primary_account_and_role_remain_active(): void
    {
        $target = $this->createUser([2], 1);
        $this->createActing($target);

        $primary = $this->primary();
        $this->assertSame('ACTIVE', $primary->accountStatus->value_code);
        $this->assertTrue($primary->roles()->where('roles.role_name', 'Department Manager')->exists());
    }

    public function test_assignment_history_is_preserved(): void
    {
        $target = $this->createUser([2], 1);
        $assignment = $this->createActing($target);

        $this->assertSame(2, DB::table('department_manager_assignment_histories')->count());

        $this->service()->revokeActingAssignment(
            $assignment,
            'Primary returned.',
            $this->admin(),
            '127.0.0.1'
        );

        $this->assertSame(3, DB::table('department_manager_assignment_histories')->count());
    }

    public function test_audit_events_are_recorded(): void
    {
        $target = $this->createUser([2], 1);
        $assignment = $this->createActing($target);
        $this->service()->revokeActingAssignment(
            $assignment,
            'Primary returned.',
            $this->admin(),
            '127.0.0.1'
        );

        $this->assertSame(2, DB::table('audit_logs')->count());
    }

    public function test_notifications_reach_only_acting_and_primary_users(): void
    {
        $target = $this->createUser([2], 1);
        $assignment = $this->createActing($target);
        $this->service()->revokeActingAssignment(
            $assignment,
            'Primary returned.',
            $this->admin(),
            '127.0.0.1'
        );

        $recipientIds = DB::table('notifications')
            ->orderBy('user_id')
            ->pluck('user_id')
            ->all();

        $this->assertSame([2, 2, 3, 3], $recipientIds);
    }

    private function createActing(
        User $target,
        ?Carbon $start = null,
        ?Carbon $end = null,
        ?int $departmentId = null
    ): DepartmentManagerAssignment {
        $start ??= now()->subHour()->startOfHour();
        $end ??= now()->addDay()->startOfHour();

        return $this->service()->createActingAssignment(
            [
                'department_id' => $departmentId ?? $target->department_id,
                'acting_user_id' => $target->id,
                'effective_start_at' => $start->format('Y-m-d\TH:i'),
                'effective_end_at' => $end->format('Y-m-d\TH:i'),
                'reason' => 'Primary manager leave.',
            ],
            $this->admin(),
            '127.0.0.1'
        );
    }

    private function assignmentData(User $target): array
    {
        return [
            'department_id' => $target->department_id,
            'acting_user_id' => $target->id,
            'effective_start_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'reason' => 'Primary manager leave.',
        ];
    }

    private function service(): DepartmentManagerAssignmentServiceInterface
    {
        return app(DepartmentManagerAssignmentServiceInterface::class);
    }

    private function admin(): User
    {
        if ($this->admin) {
            return $this->admin;
        }

        $this->admin = $this->createUser([1], 1);
        $this->selectRole($this->admin, 1);

        return $this->admin;
    }

    private function primary(): User
    {
        return User::query()->findOrFail(2);
    }

    private function selectRole(User $user, int $roleId): void
    {
        $this->actingAs($user);
        app('request')->setLaravelSession(app('session')->driver());
        session()->put('selected_role_id', $roleId);
    }

    private function createUser(array $roleIds, int $departmentId, int $statusId = 1): User
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Employee '.(DB::table('users')->count() + 1),
            'employee_number' => 'EMP'.(DB::table('users')->count() + 1),
            'department_id' => $departmentId,
            'account_status_id' => $statusId,
            'password' => 'password',
        ]);

        foreach ($roleIds as $roleId) {
            DB::table('role_user')->insert([
                'user_id' => $userId,
                'role_id' => $roleId,
            ]);
        }

        return User::query()->findOrFail($userId);
    }

    private function insertAssignment(
        int $userId,
        int $departmentId,
        string $type
    ): void {
        DB::table('department_manager_assignments')->insert([
            'department_id' => $departmentId,
            'user_id' => $userId,
            'assigned_by' => 1,
            'assignment_type' => $type,
            'status_id' => 3,
            'start_date' => now()->toDateString(),
            'end_date' => null,
            'reason' => 'Test assignment',
            'effective_start_at' => now()->subHour(),
            'effective_end_at' => now()->addDay(),
        ]);
    }

    private function workflowStep(): WorkflowStep
    {
        return WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Department Manager',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 2,
        ]);
    }

    private function grantPermission(int $roleId, string $permissionName): void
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
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);
    }

    private function seedBaseRecords(): void
    {
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'ACCOUNT_STATUS', 'is_active' => true],
            ['id' => 2, 'category_code' => 'MANAGER_ASSIGNMENT_STATUS', 'is_active' => true],
            ['id' => 3, 'category_code' => 'NOTIFICATION_TYPE', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'ACTIVE', 'label' => 'Active', 'is_active' => true],
            ['id' => 2, 'category_id' => 1, 'value_code' => 'INACTIVE', 'label' => 'Inactive', 'is_active' => true],
            ['id' => 3, 'category_id' => 2, 'value_code' => 'ACTIVE', 'label' => 'Active', 'is_active' => true],
            ['id' => 4, 'category_id' => 2, 'value_code' => 'INACTIVE', 'label' => 'Inactive', 'is_active' => true],
            ['id' => 5, 'category_id' => 3, 'value_code' => 'DEPARTMENT_MANAGER_ACTING_CREATED', 'label' => 'Created', 'is_active' => true],
            ['id' => 6, 'category_id' => 3, 'value_code' => 'DEPARTMENT_MANAGER_ACTING_REVOKED', 'label' => 'Revoked', 'is_active' => true],
        ]);

        DB::table('departments')->insert([
            ['id' => 1, 'department_name' => 'Finance', 'is_active' => true],
            ['id' => 2, 'department_name' => 'HR', 'is_active' => true],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'System Administrator', 'is_active' => true],
            ['id' => 2, 'role_name' => 'Department Manager', 'is_active' => true],
            ['id' => 3, 'role_name' => 'Employee/Requester', 'is_active' => true],
        ]);
        DB::table('permissions')->insert([
            ['id' => 1, 'permission_name' => 'department-manager-assignments.view'],
            ['id' => 2, 'permission_name' => 'department-manager-assignments.create'],
            ['id' => 3, 'permission_name' => 'department-manager-assignments.revoke'],
        ]);
        DB::table('permission_role')->insert([
            ['role_id' => 1, 'permission_id' => 1],
            ['role_id' => 1, 'permission_id' => 2],
            ['role_id' => 1, 'permission_id' => 3],
        ]);

        DB::table('users')->insert([
            'id' => 2,
            'name' => 'Primary Manager',
            'department_id' => 1,
            'account_status_id' => 1,
        ]);
        DB::table('role_user')->insert([
            'user_id' => 2,
            'role_id' => 2,
        ]);
        DB::table('department_manager_assignments')->insert([
            'id' => 1,
            'department_id' => 1,
            'user_id' => 2,
            'assigned_by' => 1,
            'assignment_type' => 'PRIMARY',
            'status_id' => 3,
            'start_date' => now()->subYear()->toDateString(),
            'reason' => 'Primary',
            'active_primary_department_id' => 1,
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('category_code');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->string('label')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('employee_number')->nullable();
            $table->string('company_email')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedInteger('account_status_id')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->dateTime('assigned_at')->nullable();
            $table->primary(['user_id', 'role_id']);
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name');
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });
        Schema::create('department_manager_assignments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->string('assignment_type', 30);
            $table->unsignedInteger('status_id');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('active_primary_department_id')->nullable();
            $table->timestamps();
            $table->dateTime('effective_start_at')->nullable();
            $table->dateTime('effective_end_at')->nullable();
            $table->unsignedBigInteger('previous_primary_user_id')->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->text('revocation_reason')->nullable();
        });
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
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('module')->nullable();
            $table->text('description');
            $table->string('target_type')->nullable();
            $table->unsignedInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('notification_type_id');
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('related_type')->nullable();
            $table->unsignedInteger('related_id')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('step_order');
            $table->string('step_name');
            $table->string('assignee_type');
            $table->unsignedInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->timestamps();
        });
    }
}
