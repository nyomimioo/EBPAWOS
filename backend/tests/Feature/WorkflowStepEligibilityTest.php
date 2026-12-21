<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Services\WorkflowStepAssigneeResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkflowStepEligibilityTest extends TestCase
{
    private ?User $workflowManager = null;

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
        $this->seedBaseRecords();
    }

    public function test_direct_user_step_persists_role_and_department_eligibility(): void
    {
        $assignee = $this->createUser([1], 1);

        $this->postDirectUserStep($assignee)
            ->assertSessionHasNoErrors();

        $step = WorkflowStep::query()->firstOrFail();

        $this->assertNull($step->assigned_role_id);
        $this->assertSame(1, $step->assigned_user_id);
        $this->assertSame(1, $step->eligibility_role_id);
        $this->assertSame(1, $step->eligibility_department_id);
        $this->assertSame(1, DB::table('audit_logs')->count());
    }

    public function test_create_step_form_initializes_role_visibility_and_department_manager_message(): void
    {
        $this->actingAs($this->actor())
            ->get(route('workflows.versions.steps.create', [
                'workflow' => 1,
                'version' => 1,
            ]))
            ->assertOk()
            ->assertSee('id="role-field"', false)
            ->assertSee('id="assigned_role_id"', false)
            ->assertSee('id="requester-department-message"', false)
            ->assertSee("The system automatically assigns this step to the requester's department manager.", false)
            ->assertSee('id="role-preview-department-field"', false)
            ->assertSee('id="role-preview-card"', false)
            ->assertSee('data-role-name="Department Manager"', false);
    }

    public function test_edit_form_restores_saved_direct_user_eligibility(): void
    {
        $assignee = $this->createUser([1], 1);
        $this->postDirectUserStep($assignee)->assertSessionHasNoErrors();
        $step = WorkflowStep::query()->firstOrFail();

        $response = $this->actingAs($this->actor())
            ->get(route('workflows.versions.steps.edit', [
                'workflow' => 1,
                'version' => 1,
                'step' => $step->id,
            ]))
            ->assertOk()
            ->assertSee('data-old-filter-department="1"', false);

        $this->assertMatchesRegularExpression(
            '/<select id="filter_role_id"[^>]*>.*?<option value="1"\s+selected>/s',
            $response->getContent()
        );
    }

    public function test_direct_user_assignment_rejects_role_and_department_mismatches(): void
    {
        $wrongRole = $this->createUser([2], 1);
        $this->postDirectUserStep($wrongRole)
            ->assertSessionHasErrors('assigned_user_id');

        $wrongDepartment = $this->createUser([1], 2);
        $this->postDirectUserStep($wrongDepartment)
            ->assertSessionHasErrors('assigned_user_id');

        $this->assertSame(0, WorkflowStep::query()->count());
    }

    public function test_inactive_role_and_inactive_user_cannot_be_configured_as_eligible(): void
    {
        $inactiveRoleAssignee = $this->createUser([1], 1);
        DB::table('roles')->where('id', 1)->update(['is_active' => false]);

        $this->postDirectUserStep($inactiveRoleAssignee)
            ->assertSessionHasErrors('filter_role_id');

        DB::table('roles')->where('id', 1)->update(['is_active' => true]);
        $inactiveUser = $this->createUser([1], 1, 2);

        $this->postDirectUserStep($inactiveUser)
            ->assertSessionHasErrors('assigned_user_id');

        $this->assertSame(0, WorkflowStep::query()->count());
    }

    public function test_direct_user_eligibility_is_rechecked_when_resolving_assignee(): void
    {
        $assignee = $this->createUser([1], 1);
        $this->postDirectUserStep($assignee)->assertSessionHasNoErrors();

        DB::table('role_user')
            ->where('user_id', $assignee->id)
            ->where('role_id', 1)
            ->delete();

        $requester = $this->createUser([], 1);

        try {
            app(WorkflowStepAssigneeResolver::class)->resolve(
                WorkflowStep::query()->firstOrFail(),
                $requester
            );
            $this->fail('The stale direct-user eligibility configuration was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
    }

    public function test_department_manager_direct_assignment_requires_primary_or_acting_authority(): void
    {
        $manager = $this->createUser([3], 1);
        DB::table('department_manager_assignments')->insert([
            'user_id' => $manager->id,
            'department_id' => 1,
            'status_id' => 4,
            'assignment_type' => 'BACKUP',
        ]);

        $this->postDirectUserStep($manager, 3)
            ->assertSessionHasErrors('assigned_user_id');

        DB::table('department_manager_assignments')->insert([
            'user_id' => $manager->id,
            'department_id' => 1,
            'status_id' => 4,
            'assignment_type' => 'ACTING',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'effective_start_at' => now()->subMinute()->toDateTimeString(),
            'effective_end_at' => now()->addDay()->toDateTimeString(),
        ]);

        $this->postDirectUserStep($manager, 3)
            ->assertSessionHasNoErrors();
    }

    public function test_department_manager_role_resolves_in_requester_department(): void
    {
        $financeManager = $this->createUser([3], 1);
        $operationsManager = $this->createUser([3], 2);
        $this->insertManagerAssignment($operationsManager->id, 2, 'PRIMARY');
        $this->insertManagerAssignment($financeManager->id, 1, 'PRIMARY');

        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Department Manager',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 3,
        ]);
        $requester = $this->createUser([], 2);

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve($step, $requester);

        $this->assertSame($operationsManager->id, $resolved->id);
    }

    public function test_department_manager_acting_is_preferred_over_primary(): void
    {
        $primary = $this->createUser([3], 1);
        $acting = $this->createUser([3], 1);
        $this->insertManagerAssignment(
            $acting->id,
            1,
            'ACTING',
            now()->subDay(),
            now()->addDay()
        );
        $this->insertManagerAssignment($primary->id, 1, 'PRIMARY');

        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Department Manager',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 3,
        ]);
        $requester = $this->createUser([], 1);

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve($step, $requester);

        $this->assertSame($acting->id, $resolved->id);
    }

    public function test_acting_department_manager_is_used_without_primary(): void
    {
        $acting = $this->createUser([3], 1);
        $this->insertManagerAssignment(
            $acting->id,
            1,
            'ACTING',
            now()->subDay(),
            now()->addDay()
        );

        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Department Manager',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 3,
        ]);
        $requester = $this->createUser([], 1);

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve($step, $requester);

        $this->assertSame($acting->id, $resolved->id);
    }

    public function test_multiple_active_acting_assignments_are_rejected(): void
    {
        $first = $this->createUser([3], 1);
        $second = $this->createUser([3], 1);
        $this->insertManagerAssignment(
            $first->id,
            1,
            'ACTING',
            now()->subDay(),
            now()->addDay()
        );
        $this->insertManagerAssignment(
            $second->id,
            1,
            'ACTING',
            now()->subDay(),
            now()->addDay()
        );

        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Department Manager',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 3,
        ]);

        try {
            app(WorkflowStepAssigneeResolver::class)->resolve(
                $step,
                $this->createUser([], 1)
            );
            $this->fail('Ambiguous Acting assignments were accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
    }

    public function test_expired_and_not_yet_effective_acting_managers_are_excluded(): void
    {
        $expired = $this->createUser([3], 1);
        $future = $this->createUser([3], 1);
        $this->insertManagerAssignment(
            $expired->id,
            1,
            'ACTING',
            now()->subDays(10)->startOfSecond(),
            now()->subDay()->startOfSecond()
        );
        $this->insertManagerAssignment(
            $future->id,
            1,
            'ACTING',
            now()->addDay()->startOfSecond(),
            now()->addDays(10)->startOfSecond()
        );

        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Department Manager',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 3,
        ]);

        try {
            app(WorkflowStepAssigneeResolver::class)->resolve(
                $step,
                $this->createUser([], 1)
            );
            $this->fail('Expired or future acting managers were accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
    }

    public function test_backup_manager_is_not_resolved(): void
    {
        $backup = $this->createUser([3], 1);
        $this->insertManagerAssignment($backup->id, 1, 'BACKUP');

        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Department Manager',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 3,
        ]);

        try {
            app(WorkflowStepAssigneeResolver::class)->resolve(
                $step,
                $this->createUser([], 1)
            );
            $this->fail('Backup manager was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
    }

    public function test_acting_manager_without_effective_period_is_not_resolved(): void
    {
        $acting = $this->createUser([3], 1);
        $this->insertManagerAssignment($acting->id, 1, 'ACTING');
        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Department Manager',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 3,
        ]);

        try {
            app(WorkflowStepAssigneeResolver::class)->resolve(
                $step,
                $this->createUser([], 1)
            );
            $this->fail('An Acting assignment without an effective period was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
    }

    public function test_requester_cannot_be_resolved_as_department_manager(): void
    {
        $requester = $this->createUser([3], 1);
        $this->insertManagerAssignment($requester->id, 1, 'PRIMARY');

        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Department Manager',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 3,
        ]);

        try {
            app(WorkflowStepAssigneeResolver::class)->resolve($step, $requester);
            $this->fail('Requester was resolved as self approver.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
    }

    public function test_non_department_manager_role_resolution_is_unchanged(): void
    {
        $approver = $this->createUser([1], 1);
        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Employee approver',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 1,
        ]);

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve(
            $step,
            $this->createUser([], 1)
        );

        $this->assertSame($approver->id, $resolved->id);
    }

    public function test_final_approver_role_resolves_across_departments(): void
    {
        $roleId = DB::table('roles')->insertGetId([
            'role_name' => 'Final Approver',
            'is_active' => true,
        ]);
        $role = Role::query()->findOrFail($roleId);
        $approver = $this->createUser([$roleId], 2);
        $step = WorkflowStep::query()->create([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'Final approval',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => $role->id,
        ]);

        $resolved = app(WorkflowStepAssigneeResolver::class)->resolve(
            $step,
            $this->createUser([], 1)
        );

        $this->assertSame($approver->id, $resolved->id);
    }

    private function insertManagerAssignment(
        int $userId,
        int $departmentId,
        string $type,
        ?\Illuminate\Support\Carbon $effectiveStart = null,
        ?\Illuminate\Support\Carbon $effectiveEnd = null
    ): void {
        DB::table('department_manager_assignments')->insert([
            'user_id' => $userId,
            'department_id' => $departmentId,
            'status_id' => 4,
            'assignment_type' => $type,
            'start_date' => null,
            'end_date' => null,
            'effective_start_at' => $effectiveStart?->toDateTimeString(),
            'effective_end_at' => $effectiveEnd?->toDateTimeString(),
        ]);
    }

    private function postDirectUserStep(User $assignee, int $eligibilityRoleId = 1)
    {
        return $this->actingAs($this->actor())->post(
            route('workflows.versions.steps.store', [
                'workflow' => 1,
                'version' => 1,
            ]),
            [
                'step_name' => 'Direct review',
                'assignee_type' => 'USER',
                'assigned_user_id' => $assignee->id,
                'filter_role_id' => $eligibilityRoleId,
                'filter_department_id' => 1,
            ]
        );
    }

    private function actor(): User
    {
        if ($this->workflowManager) {
            return $this->workflowManager;
        }

        $this->workflowManager = $this->createUser([4], 1);

        return $this->workflowManager;
    }

    private function createUser(array $roleIds, int $departmentId, int $statusId = 1): User
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Employee '.(DB::table('users')->count() + 1),
            'employee_number' => 'EMP'.(DB::table('users')->count() + 1),
            'department_id' => $departmentId,
            'account_status_id' => $statusId,
        ]);

        foreach ($roleIds as $roleId) {
            DB::table('role_user')->insert([
                'user_id' => $userId,
                'role_id' => $roleId,
            ]);
        }

        return User::query()->findOrFail($userId);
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
            $table->boolean('is_active')->default(true);
        });

        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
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
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedInteger('status_id');
            $table->string('assignment_type');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->dateTime('effective_start_at')->nullable();
            $table->dateTime('effective_end_at')->nullable();
        });

        Schema::create('workflows', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id')->nullable();
            $table->string('workflow_name');
            $table->unsignedInteger('status_id')->nullable();
        });

        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_id');
            $table->unsignedInteger('version_number');
            $table->unsignedInteger('status_id');
            $table->timestamps();
        });

        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('step_order');
            $table->string('step_name');
            $table->string('assignee_type');
            $table->unsignedInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->unsignedInteger('eligibility_role_id')->nullable();
            $table->unsignedBigInteger('eligibility_department_id')->nullable();
            $table->timestamps();
            $table->unique(['workflow_version_id', 'step_order']);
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
    }

    private function seedBaseRecords(): void
    {
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'ACCOUNT_STATUS', 'is_active' => true],
            ['id' => 2, 'category_code' => 'WORKFLOW_VERSION_STATUS', 'is_active' => true],
            ['id' => 3, 'category_code' => 'MANAGER_ASSIGNMENT_STATUS', 'is_active' => true],
        ]);

        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'ACTIVE', 'is_active' => true],
            ['id' => 2, 'category_id' => 1, 'value_code' => 'INACTIVE', 'is_active' => true],
            ['id' => 3, 'category_id' => 2, 'value_code' => 'DRAFT', 'is_active' => true],
            ['id' => 4, 'category_id' => 3, 'value_code' => 'ACTIVE', 'is_active' => true],
        ]);

        DB::table('departments')->insert([
            ['id' => 1, 'department_name' => 'Finance', 'is_active' => true],
            ['id' => 2, 'department_name' => 'Operations', 'is_active' => true],
        ]);

        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'Employee Approver', 'is_active' => true],
            ['id' => 2, 'role_name' => 'Other Approver', 'is_active' => true],
            ['id' => 3, 'role_name' => 'Department Manager', 'is_active' => true],
            ['id' => 4, 'role_name' => 'Workflow Manager', 'is_active' => true],
        ]);

        DB::table('permissions')->insert([
            'id' => 1,
            'permission_name' => 'workflows.update',
        ]);
        DB::table('permission_role')->insert([
            'role_id' => 4,
            'permission_id' => 1,
        ]);

        DB::table('workflows')->insert([
            'id' => 1,
            'request_type_id' => 1,
            'workflow_name' => 'Test workflow',
            'status_id' => 3,
        ]);
        DB::table('workflow_versions')->insert([
            'id' => 1,
            'workflow_id' => 1,
            'version_number' => 1,
            'status_id' => 3,
        ]);
    }
}
