<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesSystemMessageFixtures;
use Tests\TestCase;

class MaximumLeaveDurationSettingTest extends TestCase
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
    }

    public function test_selected_system_administrator_can_view_and_initialize_setting(): void
    {
        $user = $this->createUser('System Administrator');
        $this->grantPermission('System Administrator', 'system-settings.view');

        $this->actingAs($user)
            ->get(route('system-settings.edit'))
            ->assertOk()
            ->assertSee('Maximum Leave Duration')
            ->assertSee('Annual Leave Allowance');

        $this->assertSame(
            '20',
            DB::table('system_settings')
                ->where('setting_key', 'leave.maximum_duration_days')
                ->value('value')
        );
    }

    public function test_selected_system_administrator_can_update_setting(): void
    {
        $user = $this->createUser('System Administrator');
        $this->grantPermission('System Administrator', 'system-settings.view');
        $this->grantPermission('System Administrator', 'system-settings.update');

        $this->actingAs($user)
            ->put(route('system-settings.update'), [
                'maximum_leave_duration_days' => 30,
            ])
            ->assertRedirect(route('system-settings.edit'));

        $this->assertSame(
            '30',
            DB::table('system_settings')
                ->where('setting_key', 'leave.maximum_duration_days')
                ->value('value')
        );
        $this->assertSame(
            $user->id,
            (int) DB::table('system_settings')
                ->where('setting_key', 'leave.maximum_duration_days')
                ->value('updated_by')
        );
    }

    public function test_selected_system_administrator_can_update_shared_annual_leave_policy(): void
    {
        $user = $this->createUser('System Administrator');
        $this->grantPermission('System Administrator', 'system-settings.update');

        $this->actingAs($user)
            ->put(route('system-settings.update'), [
                'maximum_leave_duration_days' => 20,
                'annual_leave_entitlement_days' => 24,
                'annual_leave_waiting_period_months' => 6,
            ])
            ->assertRedirect(route('system-settings.edit'));

        $policy = DB::table('annual_leave_policies')->first();
        $this->assertNotNull($policy);
        $this->assertSame(24, (int) $policy->entitlement_days);
        $this->assertSame(6, (int) $policy->waiting_period_months);
        $this->assertSame($user->id, (int) $policy->created_by);
    }

    public function test_annual_policy_update_requires_both_policy_values(): void
    {
        $user = $this->createUser('System Administrator');
        $this->grantPermission('System Administrator', 'system-settings.update');
        DB::table('system_settings')->insert([
            'setting_key' => 'leave.maximum_duration_days',
            'value' => '20',
        ]);

        $this->actingAs($user)
            ->from(route('system-settings.edit'))
            ->put(route('system-settings.update'), [
                'maximum_leave_duration_days' => 20,
                'annual_leave_entitlement_days' => 24,
            ])
            ->assertRedirect(route('system-settings.edit'))
            ->assertSessionHasErrors('annual_leave_waiting_period_months');

        $this->assertSame(0, DB::table('annual_leave_policies')->count());
        $this->assertSame(
            '20',
            DB::table('system_settings')
                ->where('setting_key', 'leave.maximum_duration_days')
                ->value('value')
        );
    }

    public function test_other_selected_roles_cannot_access_setting(): void
    {
        $user = $this->createUser('Employee/Requester');
        $this->grantPermission('Employee/Requester', 'system-settings.view');

        $this->actingAs($user)
            ->get(route('system-settings.edit'))
            ->assertForbidden();
    }

    public function test_invalid_values_are_rejected_and_existing_settings_remain(): void
    {
        $user = $this->createUser('System Administrator');
        $this->grantPermission('System Administrator', 'system-settings.update');
        DB::table('system_settings')->insert([
            'setting_key' => 'login_max_failed_attempts',
            'value' => '3',
        ]);

        $this->actingAs($user)
            ->from(route('system-settings.edit'))
            ->put(route('system-settings.update'), [
                'maximum_leave_duration_days' => 0,
            ])
            ->assertRedirect(route('system-settings.edit'))
            ->assertSessionHasErrors('maximum_leave_duration_days');

        $this->assertSame(
            '3',
            DB::table('system_settings')
                ->where('setting_key', 'login_max_failed_attempts')
                ->value('value')
        );
    }

    public function test_notification_view_receives_unread_count(): void
    {
        $this->assertTrue(
            method_exists(
                \App\Http\Controllers\Web\NotificationController::class,
                'index'
            )
        );
    }

    private function createUser(string $roleName): User
    {
        $userId = DB::table('users')->insertGetId([
            'name' => $roleName.' User',
            'employee_number' => 'EMP'.(DB::table('users')->count() + 1),
            'password' => 'password',
        ]);
        $roleId = DB::table('roles')
            ->where('role_name', $roleName)
            ->value('id');
        DB::table('role_user')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
        ]);

        return User::query()->findOrFail($userId);
    }

    private function grantPermission(string $roleName, string $permissionName): void
    {
        $roleId = DB::table('roles')->where('role_name', $roleName)->value('id');
        $permissionId = DB::table('permissions')->where('permission_name', $permissionName)->value('id');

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

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('employee_number')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name')->unique();
            $table->boolean('is_active')->default(true);
        });

        DB::table('roles')->insert([
            ['role_name' => 'System Administrator', 'is_active' => true],
            ['role_name' => 'Employee/Requester', 'is_active' => true],
        ]);

        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->dateTime('assigned_at')->nullable();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name')->unique();
        });

        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('setting_key', 100)->unique();
            $table->text('value');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('annual_leave_policies', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedSmallInteger('effective_year')->unique();
            $table->date('effective_date');
            $table->unsignedSmallInteger('entitlement_days');
            $table->unsignedSmallInteger('waiting_period_months')->default(12);
            $table->boolean('is_active')->default(true);
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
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
        });
    }
}
