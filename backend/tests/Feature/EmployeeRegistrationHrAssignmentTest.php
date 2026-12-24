<?php

namespace Tests\Feature;

use App\Models\EmployeeRegistrationHrAssignment;
use App\Models\Role;
use App\Models\User;
use App\Services\EmployeeRegistrationAuthority;
use App\Services\EmployeeRegistrationHrAssignmentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeRegistrationHrAssignmentTest extends TestCase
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
        $this->createRecords();
    }

    public function test_system_administrator_assigns_replaces_and_revokes_the_registration_hr_officer(): void
    {
        $administrator = User::query()->findOrFail(1);
        $this->actingAs($administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1]);

        $this->post(route('employee-registration-settings.assign'), [
            'hr_officer_user_id' => 2,
        ])->assertRedirect(route('employee-registration-settings.index'));
        $first = EmployeeRegistrationHrAssignment::query()->where('status', 'ACTIVE')->firstOrFail();
        $this->post(route('employee-registration-settings.assign'), [
            'hr_officer_user_id' => 3,
        ])->assertRedirect(route('employee-registration-settings.index'));
        $replacement = EmployeeRegistrationHrAssignment::query()->where('status', 'ACTIVE')->firstOrFail();

        $this->assertSame(EmployeeRegistrationHrAssignment::STATUS_REPLACED, $first->fresh()->status);
        $this->assertSame(1, (int) $first->fresh()->ended_by);
        $this->assertSame((int) $replacement->id, (int) app(EmployeeRegistrationHrAssignmentService::class)->current()->id);
        $this->assertSame(2, DB::table('employee_registration_hr_assignments')->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'EMPLOYEE_REGISTRATION_HR_REPLACED',
            'target_id' => $replacement->id,
        ]);

        $this->post(route('employee-registration-settings.revoke'), [
            'reason' => 'Assignment concluded.',
        ])->assertRedirect(route('employee-registration-settings.index'));

        $this->assertNull(app(EmployeeRegistrationHrAssignmentService::class)->current());
        $this->assertSame(EmployeeRegistrationHrAssignment::STATUS_REVOKED, $replacement->fresh()->status);
        $this->assertSame('Assignment concluded.', $replacement->fresh()->end_reason);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'EMPLOYEE_REGISTRATION_HR_REVOKED',
            'target_id' => $replacement->id,
        ]);
    }

    public function test_only_system_administrator_can_open_and_change_registration_assignment(): void
    {
        $administrator = User::query()->findOrFail(1);
        $this->actingAs($administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->get(route('employee-registration-settings.index'))
            ->assertOk()
            ->assertSee('Assign Registration HR Officer')
            ->assertSee('Active HR Officer');

        $this->post(route('employee-registration-settings.assign'), [
            'hr_officer_user_id' => 2,
        ])->assertRedirect(route('employee-registration-settings.index'));

        $response = $this->get(route('employee-registration-settings.index'))->assertOk();
        $this->assertSame(
            1,
            substr_count(
                $response->getContent(),
                'The Employee Registration HR Officer assignment was saved.'
            )
        );

        $manager = User::query()->findOrFail(5);
        $this->actingAs($manager)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 3])
            ->get(route('employee-registration-settings.index'))
            ->assertForbidden();
        $this->post(route('employee-registration-settings.assign'), [
            'hr_officer_user_id' => 3,
        ])->assertForbidden();
    }

    public function test_inactive_and_non_hr_users_cannot_be_designated(): void
    {
        $administrator = User::query()->findOrFail(1);
        $this->actingAs($administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1]);

        foreach ([4, 5] as $userId) {
            $this->from(route('employee-registration-settings.index'))
                ->post(route('employee-registration-settings.assign'), [
                    'hr_officer_user_id' => $userId,
                ])
                ->assertSessionHasErrors('hr_officer_user_id');
        }

        $this->assertSame(0, DB::table('employee_registration_hr_assignments')->count());
    }

    public function test_request_allocations_do_not_grant_registration_authority_and_replaced_officer_loses_it(): void
    {
        Schema::create('employee_registrations', function (Blueprint $table): void {
            $table->id();
        });
        DB::table('permissions')->insert([
            ['id' => 2, 'permission_name' => 'employee-registrations.create'],
            ['id' => 3, 'permission_name' => 'employee-registrations.review'],
        ]);
        DB::table('permission_role')->insert([
            'role_id' => 2,
            'permission_id' => 2,
        ]);
        DB::table('role_user')->insert([
            'user_id' => 1,
            'role_id' => 2,
            'assigned_at' => now(),
        ]);
        DB::table('permission_role')->insert([
            'role_id' => 4,
            'permission_id' => 3,
        ]);
        DB::table('roles')->insert([
            'id' => 4,
            'role_name' => 'IT Officer',
            'is_active' => true,
        ]);
        DB::table('users')->insert([
            'id' => 6,
            'name' => 'Independent IT Reviewer',
            'employee_number' => 'EMP-000006',
            'account_status_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('role_user')->insert([
            ['user_id' => 6, 'role_id' => 4, 'assigned_at' => now()],
            ['user_id' => 1, 'role_id' => 4, 'assigned_at' => now()],
        ]);
        $administrator = User::query()->findOrFail(1);
        $authority = app(EmployeeRegistrationAuthority::class);
        $first = User::query()->findOrFail(2);
        $replacement = User::query()->findOrFail(3);

        $this->actingAs($administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1]);
        $this->post(route('employee-registration-settings.assign'), [
            'hr_officer_user_id' => 2,
        ])->assertRedirect(route('employee-registration-settings.index'));
        $this->actingAs($first)->withSession([User::SELECTED_ROLE_SESSION_KEY => 2]);
        $this->assertTrue($authority->canRegister($first, Role::query()->findOrFail(2)));

        $this->actingAs($administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1]);
        $this->post(route('employee-registration-settings.assign'), [
            'hr_officer_user_id' => 3,
        ])->assertRedirect(route('employee-registration-settings.index'));
        $this->assertFalse($authority->canRegister($first, Role::query()->findOrFail(2)));
        $this->actingAs($replacement)->withSession([User::SELECTED_ROLE_SESSION_KEY => 2]);
        $this->assertTrue($authority->canRegister($replacement, Role::query()->findOrFail(2)));

        $this->actingAs(User::query()->findOrFail(5))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 3]);
        $this->assertFalse($authority->canRegister(
            User::query()->findOrFail(5),
            Role::query()->findOrFail(3)
        ));

        $reviewer = User::query()->findOrFail(6);
        $this->actingAs($reviewer)->withSession([User::SELECTED_ROLE_SESSION_KEY => 4]);
        $this->assertTrue($authority->canReview($reviewer, Role::query()->findOrFail(4)));

        $this->actingAs($administrator)->withSession([User::SELECTED_ROLE_SESSION_KEY => 4]);
        $this->assertFalse($authority->canReview($administrator, Role::query()->findOrFail(4)));

        $this->actingAs($administrator)->withSession([User::SELECTED_ROLE_SESSION_KEY => 2]);
        $this->get(route('employee-registrations.create'))->assertForbidden();
        $this->post(route('employee-registrations.store'), [])->assertForbidden();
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
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('employee_number')->nullable();
            $table->unsignedInteger('account_status_id')->nullable();
            $table->timestamps();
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
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name');
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
        });
        Schema::create('employee_registration_hr_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('hr_officer_user_id');
            $table->unsignedBigInteger('assigned_by');
            $table->dateTime('assigned_at');
            $table->string('status');
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->text('end_reason')->nullable();
            $table->unsignedBigInteger('replaced_by')->nullable();
            $table->timestamps();
        });
        Schema::create('employee_registration_hr_assignment_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('current_assignment_id')->nullable()->unique();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('module');
            $table->text('description');
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
    }

    private function createRecords(): void
    {
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'ACCOUNT_STATUS', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'ACTIVE', 'is_active' => true],
            ['id' => 2, 'category_id' => 1, 'value_code' => 'INACTIVE', 'is_active' => true],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'System Administrator', 'is_active' => true],
            ['id' => 2, 'role_name' => 'HR Officer', 'is_active' => true],
            ['id' => 3, 'role_name' => 'Department Manager', 'is_active' => true],
        ]);
        DB::table('permissions')->insert([
            ['id' => 1, 'permission_name' => 'employee-registration-settings.manage'],
        ]);
        DB::table('permission_role')->insert([
            ['role_id' => 1, 'permission_id' => 1],
        ]);
        foreach ([
            [1, 'Administrator', 1, 1],
            [2, 'First HR Officer', 1, 2],
            [3, 'Second HR Officer', 1, 2],
            [4, 'Inactive HR Officer', 2, 2],
            [5, 'Department Manager', 1, 3],
        ] as [$id, $name, $statusId, $roleId]) {
            DB::table('users')->insert([
                'id' => $id,
                'name' => $name,
                'employee_number' => sprintf('EMP-%06d', $id),
                'account_status_id' => $statusId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('role_user')->insert([
                'user_id' => $id,
                'role_id' => $roleId,
                'assigned_at' => now(),
            ]);
        }
        DB::table('employee_registration_hr_assignment_state')->insert([
            'id' => 1,
            'current_assignment_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
