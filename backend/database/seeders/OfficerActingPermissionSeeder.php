<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class OfficerActingPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'officer-acting-assignments.view',
            'officer-acting-assignments.create',
            'officer-acting-assignments.revoke',
            'officer-acting-assignments.history',
            'officer-acting-assignments.manage',
        ];

        $permissionIds = [];
        foreach ($names as $name) {
            $permissionIds[] = Permission::updateOrCreate(
                ['permission_name' => $name],
                ['description' => ucwords(str_replace(['.', '-'], [' ', ' '], $name))]
            )->id;
        }

        Role::query()
            ->where('role_name', 'Department Manager')
            ->firstOrFail()
            ->permissions()
            ->syncWithoutDetaching($permissionIds);
    }
}
