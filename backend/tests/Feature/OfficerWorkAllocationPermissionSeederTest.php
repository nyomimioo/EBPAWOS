<?php

namespace Tests\Feature;

use Database\Seeders\OfficerWorkAllocationAdminPermissionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OfficerWorkAllocationPermissionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_permission_seeder_changes_only_its_permission_and_system_administrator_mapping(): void
    {
        $this->seed(RoleSeeder::class);
        $administratorRoleId = (int) DB::table('roles')
            ->where('role_name', 'System Administrator')
            ->value('id');
        $departmentManagerRoleId = (int) DB::table('roles')
            ->where('role_name', 'Department Manager')
            ->value('id');
        $customPermissionId = (int) DB::table('permissions')->insertGetId([
            'permission_name' => 'custom.department.permission',
            'description' => 'Keep this permission unchanged',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('permission_role')->insert([
            'role_id' => $departmentManagerRoleId,
            'permission_id' => $customPermissionId,
        ]);
        $permissionCountBefore = DB::table('permissions')->count();
        $mappingCountBefore = DB::table('permission_role')->count();

        $this->seed(OfficerWorkAllocationAdminPermissionSeeder::class);

        $this->assertDatabaseHas('permissions', [
            'permission_name' => 'officer-work-allocations.manage-non-hr',
        ]);
        $permissionId = (int) DB::table('permissions')
            ->where('permission_name', 'officer-work-allocations.manage-non-hr')
            ->value('id');
        $this->assertDatabaseHas('permission_role', [
            'role_id' => $administratorRoleId,
            'permission_id' => $permissionId,
        ]);
        $this->assertDatabaseHas('permission_role', [
            'role_id' => $departmentManagerRoleId,
            'permission_id' => $customPermissionId,
        ]);
        $this->assertDatabaseMissing('permission_role', [
            'role_id' => $departmentManagerRoleId,
            'permission_id' => $permissionId,
        ]);
        $this->assertDatabaseMissing('permissions', [
            'permission_name' => 'officer-work-allocations.manage',
        ]);
        $this->assertSame($permissionCountBefore + 1, DB::table('permissions')->count());
        $this->assertSame($mappingCountBefore + 1, DB::table('permission_role')->count());
    }

    public function test_non_hr_officer_work_allocation_management_permission_is_seeded(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->assertDatabaseHas('permissions', [
            'permission_name' => 'officer-work-allocations.manage-non-hr',
        ]);

        $this->assertDatabaseMissing('permissions', [
            'permission_name' => 'officer-work-allocations.manage',
        ]);

        $administratorRoleId = DB::table('roles')
            ->where('role_name', 'System Administrator')
            ->value('id');
        $notificationPermissionIds = DB::table('permissions')
            ->whereIn('permission_name', [
                'notifications.view',
                'notifications.mark-read',
            ])
            ->pluck('id');
        $this->assertCount(2, $notificationPermissionIds);
        foreach ($notificationPermissionIds as $notificationPermissionId) {
            $this->assertDatabaseHas('permission_role', [
                'role_id' => $administratorRoleId,
                'permission_id' => $notificationPermissionId,
            ]);
        }

        $permissionId = DB::table('permissions')
            ->where('permission_name', 'officer-work-allocations.manage-non-hr')
            ->value('id');
        $this->assertDatabaseHas('permission_role', [
            'role_id' => $administratorRoleId,
            'permission_id' => $permissionId,
        ]);

        $departmentManagerRoleId = DB::table('roles')
            ->where('role_name', 'Department Manager')
            ->value('id');
        $departmentManagerPermissionId = DB::table('permissions')
            ->where('permission_name', 'officer-acting-assignments.manage')
            ->value('id');
        $this->assertDatabaseHas('permission_role', [
            'role_id' => $departmentManagerRoleId,
            'permission_id' => $departmentManagerPermissionId,
        ]);
        $this->assertDatabaseMissing('permission_role', [
            'role_id' => $departmentManagerRoleId,
            'permission_id' => $permissionId,
        ]);
        $this->assertDatabaseMissing('permissions', [
            'permission_name' => 'officer-work-allocations.manage',
        ]);
    }
}
