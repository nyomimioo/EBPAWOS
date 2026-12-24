<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesSystemMessageFixtures;
use Tests\TestCase;

class SelectedRoleAuthorizationTest extends TestCase
{
    use CreatesSystemMessageFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
        ]);
        \DB::purge('sqlite');

        $this->createSchema();
        $this->createSystemMessageFixtures();

        Route::middleware(['web', 'auth', 'selected.role', 'can:reports.view'])
            ->get('/__tests/selected-role-permission', fn () => response()->noContent())
            ->name('test.selected-role-permission');

        Route::middleware(['web', 'auth', 'selected.role', 'can:approvals.approve'])
            ->get('/__tests/system-admin-approval', fn () => response()->noContent())
            ->name('test.system-admin-approval');
    }

    public function test_single_active_role_is_selected_automatically(): void
    {
        $user = $this->createUser();
        $role = $this->createRole($user, 'Reports');
        $this->grant($role, 'reports.view');

        $this->actingAs($user)
            ->get('/__tests/selected-role-permission')
            ->assertNoContent()
            ->assertSessionHas('selected_role_id', $role->id);
    }

    public function test_multiple_active_roles_require_explicit_selection(): void
    {
        $user = $this->createUser();
        $this->createRole($user, 'Reports');
        $this->createRole($user, 'Requests');

        $this->actingAs($user)
            ->get('/__tests/selected-role-permission')
            ->assertRedirect(route('role-context.show'))
            ->assertSessionMissing('selected_role_id');
    }

    public function test_role_selection_page_lists_only_the_users_active_roles(): void
    {
        $user = $this->createUser();
        $this->createRole($user, 'Active role');
        $this->createRole($user, 'Inactive role', false);

        $this->actingAs($user)
            ->get(route('role-context.show'))
            ->assertOk()
            ->assertSee('Active role')
            ->assertDontSee('Inactive role');
    }

    public function test_user_cannot_select_a_role_assigned_to_another_user(): void
    {
        $user = $this->createUser();
        $ownRole = $this->createRole($user, 'Own role');
        $otherUser = $this->createUser();
        $foreignRole = $this->createRole($otherUser, 'Foreign role');

        $this->actingAs($user)
            ->from(route('role-context.show'))
            ->post(route('role-context.store'), ['role_id' => $foreignRole->id])
            ->assertSessionHasErrors('role_id')
            ->assertSessionHas('selected_role_id', $ownRole->id);
    }

    public function test_inactive_role_cannot_be_selected(): void
    {
        $user = $this->createUser();
        $activeRole = $this->createRole($user, 'Active role');
        $inactiveRole = $this->createRole($user, 'Inactive role', false);

        $this->actingAs($user)
            ->from(route('role-context.show'))
            ->post(route('role-context.store'), ['role_id' => $inactiveRole->id])
            ->assertSessionHasErrors('role_id')
            ->assertSessionHas('selected_role_id', $activeRole->id);
    }

    public function test_role_switching_changes_the_effective_permissions(): void
    {
        $user = $this->createUser();
        $requestsRole = $this->createRole($user, 'Requests');
        $reportsRole = $this->createRole($user, 'Reports');
        $this->grant($requestsRole, 'requests.view');
        $this->grant($reportsRole, 'reports.view');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $requestsRole->id])
            ->get('/__tests/selected-role-permission')
            ->assertForbidden();

        $this->post(route('role-context.store'), ['role_id' => $reportsRole->id])
            ->assertRedirect(route('role-context.show'))
            ->assertSessionHas('selected_role_id', $reportsRole->id);

        $this->get('/__tests/selected-role-permission')->assertNoContent();
    }

    public function test_permission_from_an_unselected_role_is_denied(): void
    {
        $user = $this->createUser();
        $selectedRole = $this->createRole($user, 'Requests');
        $otherRole = $this->createRole($user, 'Reports');
        $this->grant($otherRole, 'reports.view');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $selectedRole->id])
            ->get('/__tests/selected-role-permission')
            ->assertForbidden();
    }

    public function test_selected_role_permission_is_allowed(): void
    {
        $user = $this->createUser();
        $role = $this->createRole($user, 'Reports');
        $this->grant($role, 'reports.view');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $role->id])
            ->get('/__tests/selected-role-permission')
            ->assertNoContent();
    }

    public function test_session_role_id_cannot_grant_a_foreign_roles_permission(): void
    {
        $user = $this->createUser();
        $this->createRole($user, 'Requests');
        $this->createRole($user, 'Reports');
        $foreignUser = $this->createUser();
        $foreignRole = $this->createRole($foreignUser, 'Foreign reports');
        $this->grant($foreignRole, 'reports.view');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $foreignRole->id])
            ->get('/__tests/selected-role-permission')
            ->assertRedirect(route('role-context.show'))
            ->assertSessionMissing('selected_role_id');
    }

    public function test_request_parameter_cannot_override_the_selected_role(): void
    {
        $user = $this->createUser();
        $selectedRole = $this->createRole($user, 'Requests');
        $reportsRole = $this->createRole($user, 'Reports');
        $this->grant($reportsRole, 'reports.view');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $selectedRole->id])
            ->get('/__tests/selected-role-permission?role_id='.$reportsRole->id)
            ->assertForbidden();
    }

    public function test_users_without_active_roles_cannot_access_modules(): void
    {
        $user = $this->createUser();
        $this->createRole($user, 'Inactive', false);

        $this->actingAs($user)
            ->get('/__tests/selected-role-permission')
            ->assertForbidden();
    }

    public function test_system_administrator_role_does_not_grant_approval_authority(): void
    {
        $user = $this->createUser();
        $adminRole = $this->createRole($user, 'System Administrator');
        $this->grant($adminRole, 'dashboard.view');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $adminRole->id])
            ->get('/__tests/system-admin-approval')
            ->assertForbidden();
    }

    public function test_selected_operational_role_can_approve_when_user_also_holds_admin_role(): void
    {
        $user = $this->createUser();
        $adminRole = $this->createRole($user, 'System Administrator');
        $managerRole = $this->createRole($user, 'Department Manager');
        $this->grant($adminRole, 'dashboard.view');
        $this->grant($managerRole, 'approvals.approve');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $managerRole->id])
            ->get('/__tests/system-admin-approval')
            ->assertNoContent();
    }

    public function test_administrator_cannot_change_permissions_for_a_role_they_hold(): void
    {
        $user = $this->createUser();
        $adminRole = $this->createRole($user, 'System Administrator');
        $heldRole = $this->createRole($user, 'Department Manager');
        $this->grant($adminRole, 'roles.update');
        $this->grant($adminRole, 'roles.view');
        $newPermission = Permission::query()->create([
            'permission_name' => 'reports.export',
        ]);
        $this->createAuditLogsTable();

        $adminSession = $this->actingAs($user)
            ->withSession(['selected_role_id' => $adminRole->id]);

        $adminSession
            ->get(route('access-control.roles.edit', $heldRole))
            ->assertOk()
            ->assertSee('Role Access Details');

        $adminSession
            ->put(route('access-control.roles.update', $heldRole), [
                'permissions' => [$newPermission->id],
            ])
            ->assertForbidden();

        $this->assertFalse(
            $heldRole->permissions()->whereKey($newPermission->id)->exists()
        );
    }

    public function test_administrator_can_manage_permissions_for_a_role_they_do_not_hold(): void
    {
        $user = $this->createUser();
        $adminRole = $this->createRole($user, 'System Administrator');
        $targetRole = Role::query()->create([
            'role_name' => 'Finance Officer',
            'is_active' => true,
        ]);
        $this->grant($adminRole, 'roles.update');
        $this->grant($adminRole, 'roles.view');
        $permission = Permission::query()->create([
            'permission_name' => 'reports.export',
        ]);
        $grantedPermission = Permission::query()->create([
            'permission_name' => 'requests.view',
        ]);
        $targetRole->permissions()->attach($grantedPermission->id);
        $this->createAuditLogsTable();

        $adminSession = $this->actingAs($user)
            ->withSession(['selected_role_id' => $adminRole->id]);

        $adminSession->get(route('access-control.index'))
            ->assertOk()
            ->assertSee('Access Control')
        ->assertSee('Role Access Details');

        $adminSession->get(route('access-control.roles.edit', $targetRole))
            ->assertOk()
        ->assertSee('requests.view')
        ->assertDontSee('reports.export')
        ->assertDontSee('Save Permissions');

        $adminSession
            ->put(route('access-control.roles.update', $targetRole), [
                'permissions' => [$permission->id],
            ])
            ->assertRedirect(route('access-control.roles.edit', $targetRole));

        $this->assertTrue(
            $targetRole->permissions()->whereKey($permission->id)->exists()
        );
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ROLE_PERMISSIONS_UPDATED',
            'target_id' => $targetRole->id,
        ]);
    }

    public function test_unauthenticated_users_remain_protected(): void
    {
        $this->get('/__tests/selected-role-permission')
            ->assertRedirect(route('login'));
    }

    private function createAuditLogsTable(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('user_id');
            $table->string('action');
            $table->string('module');
            $table->text('description');
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('company_email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->dateTime('assigned_at')->nullable();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('permission_id');
            $table->unsignedInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
    }

    private function createUser(): User
    {
        static $counter = 0;
        $counter++;

        return User::query()->create([
            'name' => "User {$counter}",
            'company_email' => "user{$counter}@example.test",
            'password' => 'password',
        ]);
    }

    private function createRole(
        User $user,
        string $name,
        bool $active = true
    ): Role {
        $role = Role::query()->create([
            'role_name' => $name,
            'is_active' => $active,
        ]);

        $user->roles()->attach($role->id);

        return $role;
    }

    private function grant(Role $role, string $permissionName): void
    {
        $permission = Permission::query()->create([
            'permission_name' => $permissionName,
        ]);

        $role->permissions()->attach($permission->id);
    }
}
