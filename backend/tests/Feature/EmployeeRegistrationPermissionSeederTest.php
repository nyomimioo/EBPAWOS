<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\EmployeeRegistrationPermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeRegistrationPermissionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_adds_only_registration_permissions_and_intended_role_mappings(): void
    {
        $this->seed(RoleSeeder::class);

        $departmentManager = Role::query()
            ->where('role_name', 'Department Manager')
            ->firstOrFail();
        $customPermission = Permission::query()->create([
            'permission_name' => 'custom.application.permission',
            'description' => 'Custom permission retained by this seeder.',
        ]);
        $departmentManager->permissions()->attach($customPermission->id);

        Permission::query()->create([
            'permission_name' => 'employee-registrations.create',
            'description' => 'Locally managed description.',
        ]);
        $permissionCountBeforeSeed = Permission::query()->count();
        $mappingCountBeforeSeed = DB::table('permission_role')->count();

        $seeder = new EmployeeRegistrationPermissionSeeder;
        $seeder->run();
        $seeder->run();

        $targetPermissionNames = [
            'employee-registration-settings.manage',
            'employee-registrations.create',
            'employee-registrations.view',
            'employee-registrations.review',
        ];

        $this->assertSame(
            $permissionCountBeforeSeed + 3,
            Permission::query()->count(),
            'The seeder must create only its four permissions and preserve the existing custom permission.'
        );
        $this->assertSame(
            'Locally managed description.',
            Permission::query()
                ->where('permission_name', 'employee-registrations.create')
                ->value('description')
        );
        $this->assertDatabaseHas('permissions', [
            'permission_name' => 'custom.application.permission',
        ]);
        $this->assertDatabaseHas('permission_role', [
            'role_id' => $departmentManager->id,
            'permission_id' => $customPermission->id,
        ]);

        $actualMappings = DB::table('permission_role')
            ->join('roles', 'roles.id', '=', 'permission_role.role_id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->whereIn('permissions.permission_name', $targetPermissionNames)
            ->orderBy('roles.role_name')
            ->orderBy('permissions.permission_name')
            ->get(['roles.role_name', 'permissions.permission_name'])
            ->map(fn (object $mapping): string => $mapping->role_name.':'.$mapping->permission_name)
            ->all();

        $this->assertSame([
            'HR Officer:employee-registrations.create',
            'HR Officer:employee-registrations.view',
            'IT Officer:employee-registrations.review',
            'System Administrator:employee-registration-settings.manage',
        ], $actualMappings);
        $this->assertSame(
            $mappingCountBeforeSeed + 4,
            DB::table('permission_role')->count()
        );
    }
}
