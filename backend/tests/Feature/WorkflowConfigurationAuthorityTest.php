<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\WorkflowConfigurationAuthority;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WorkflowConfigurationAuthorityTest extends TestCase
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

        Route::middleware(['web', 'auth'])
            ->get('/__tests/workflow-configuration-authority', function (Request $request) {
                app(WorkflowConfigurationAuthority::class)->authorize(
                    $request->user(),
                    (string) $request->query('permission', 'workflows.update')
                );

                return response()->noContent();
            })
            ->name('test.workflow-configuration-authority');

        Route::middleware([
            'web',
            'auth',
            'selected.role',
            'workflow.config:workflows.update',
            'can:workflows.update',
        ])
            ->get('/__tests/workflow-configuration-route', fn () => response()->noContent())
            ->name('test.workflow-configuration-route');
    }

    public function test_system_administrator_requires_the_active_permission(): void
    {
        $user = $this->createUser();
        $admin = $this->createRole('System Administrator');
        $user->roles()->attach($admin->id);
        $this->grant($admin, 'workflows.update');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $admin->id])
            ->get('/__tests/workflow-configuration-authority')
            ->assertNoContent();

        $this->get('/__tests/workflow-configuration-authority?permission=workflows.publish')
            ->assertForbidden();
    }

    public function test_configuration_is_denied_for_every_non_administrator_role_even_with_permission(): void
    {
        $user = $this->createUser();

        foreach ([
            'Employee/Requester',
            'Department Manager',
            'HR Officer',
            'Finance Officer',
            'IT Officer',
            'Final Approver',
        ] as $roleName) {
            $role = $this->createRole($roleName);
            $user->roles()->attach($role->id);
            $this->grant($role, 'workflows.update');

            $this->actingAs($user)
                ->withSession(['selected_role_id' => $role->id])
                ->get('/__tests/workflow-configuration-authority')
                ->assertForbidden();
        }
    }

    public function test_only_the_selected_role_can_authorize_configuration(): void
    {
        $user = $this->createUser();
        $admin = $this->createRole('System Administrator');
        $hr = $this->createRole('HR Officer');
        $user->roles()->attach([$admin->id, $hr->id]);
        $this->grant($admin, 'workflows.update');
        $this->grant($hr, 'workflows.update');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $admin->id])
            ->get('/__tests/workflow-configuration-authority')
            ->assertNoContent();

        $this->get('/__tests/workflow-configuration-authority')
            ->assertNoContent();

        $this->withSession(['selected_role_id' => $hr->id])
            ->get('/__tests/workflow-configuration-authority')
            ->assertForbidden();
    }

    public function test_inactive_and_foreign_selected_roles_are_denied(): void
    {
        $user = $this->createUser();
        $inactiveAdmin = $this->createRole('System Administrator', false);
        $user->roles()->attach($inactiveAdmin->id);
        $this->grant($inactiveAdmin, 'workflows.update');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $inactiveAdmin->id])
            ->get('/__tests/workflow-configuration-authority')
            ->assertForbidden();

        $foreignUser = $this->createUser();
        $foreignAdmin = $this->createRole('System Administrator');
        $foreignUser->roles()->attach($foreignAdmin->id);
        $this->grant($foreignAdmin, 'workflows.update');

        $this->withSession(['selected_role_id' => $foreignAdmin->id])
            ->get('/__tests/workflow-configuration-authority')
            ->assertForbidden();
    }

    public function test_inactive_permissions_and_unassigned_permissions_are_denied(): void
    {
        $user = $this->createUser();
        $admin = $this->createRole('System Administrator');
        $user->roles()->attach($admin->id);
        $inactivePermission = Permission::query()->create([
            'permission_name' => 'workflows.update',
            'is_active' => false,
        ]);
        $admin->permissions()->attach($inactivePermission->id);
        $this->grant($admin, 'workflows.create');

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $admin->id])
            ->get('/__tests/workflow-configuration-authority')
            ->assertForbidden();

        $this->get('/__tests/workflow-configuration-authority?permission=workflows.create')
            ->assertNoContent();
    }

    public function test_an_unauthenticated_actor_cannot_authorize_configuration(): void
    {
        $this->get('/__tests/workflow-configuration-authority')
            ->assertRedirect(route('login'));
    }

    public function test_route_permission_remapping_cannot_grant_configuration_to_another_role(): void
    {
        Schema::create('route_permission_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('route_name')->unique();
            $table->string('permission_name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $user = $this->createUser();
        $hr = $this->createRole('HR Officer');
        $user->roles()->attach($hr->id);
        $this->grant($hr, 'workflows.update');
        $this->grant($hr, 'reports.export');
        DB::table('route_permission_rules')->insert([
            'route_name' => 'test.workflow-configuration-route',
            'permission_name' => 'reports.export',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->withSession(['selected_role_id' => $hr->id])
            ->get('/__tests/workflow-configuration-route')
            ->assertForbidden();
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
            $table->boolean('is_active')->default(true);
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
        return User::query()->create([
            'name' => 'Workflow Configuration User',
            'company_email' => 'workflow-config-'.uniqid().'@example.test',
            'password' => 'password',
        ]);
    }

    private function createRole(string $roleName, bool $isActive = true): Role
    {
        return Role::query()->create([
            'role_name' => $roleName,
            'is_active' => $isActive,
        ]);
    }

    private function grant(Role $role, string $permissionName): void
    {
        $permission = Permission::query()->firstOrCreate(
            ['permission_name' => $permissionName],
            ['is_active' => true]
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);
    }
}
