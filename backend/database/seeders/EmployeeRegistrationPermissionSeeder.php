<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EmployeeRegistrationPermissionSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $permissionsByRole = [
                'System Administrator' => [
                    'employee-registration-settings.manage' => 'Manage Employee Registration Settings',
                ],
                'HR Officer' => [
                    'employee-registrations.create' => 'Create Employee Registrations',
                    'employee-registrations.view' => 'View Employee Registrations',
                ],
                'IT Officer' => [
                    'employee-registrations.review' => 'Review Employee Registrations',
                ],
            ];

            foreach ($permissionsByRole as $roleName => $permissionDefinitions) {
                $role = Role::query()
                    ->where('role_name', $roleName)
                    ->firstOrFail();

                foreach ($permissionDefinitions as $permissionName => $description) {
                    $permission = Permission::query()->firstOrCreate(
                        ['permission_name' => $permissionName],
                        ['description' => $description]
                    );

                    $role->permissions()->syncWithoutDetaching([$permission->id]);
                }
            }
        });
    }
}
