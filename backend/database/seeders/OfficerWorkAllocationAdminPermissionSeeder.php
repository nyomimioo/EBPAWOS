<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OfficerWorkAllocationAdminPermissionSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $role = Role::query()
                ->where('role_name', 'System Administrator')
                ->where('is_active', true)
                ->firstOrFail();
            $permission = Permission::query()->firstOrCreate(
                ['permission_name' => 'officer-work-allocations.manage-non-hr'],
                ['description' => 'Manage non-HR officer work allocation configuration']
            );

            $role->permissions()->syncWithoutDetaching([$permission->id]);
        });
    }
}
