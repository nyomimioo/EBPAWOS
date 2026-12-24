<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'dashboard' => [
                'view',
            ],
            'users' => [
                'view',
                'register',
                'update',
                'deactivate',
                'record-company-email',
            ],
            'employee-invitations' => [
                'view',
                'send',
            ],
            'employee-registrations' => [
                'create',
                'view',
                'review',
            ],
            'employee-registration-settings' => [
                'manage',
            ],
            'roles' => [
                'view',
                'create',
                'update',
            ],
            'permissions' => [
                'view',
                'create',
                'update',
            ],
            'departments' => [
                'view',
                'create',
                'update',
                'deactivate',
                'merge',
                'reactivate',
            ],
            'department-manager-assignments' => [
                'view',
                'create',
                'revoke',
            ],
            'officer-acting-assignments' => [
                'view',
                'create',
                'revoke',
                'history',
                'manage',
            ],
            'officer-work-allocations' => [
                'manage-non-hr',
            ],
            'positions' => [
                'view',
                'create',
                'update',
                'deactivate',
                'reactivate',
            ],
            'request-types' => [
                'view',
                'create',
                'update',
                'deactivate',
                'reactivate',
            ],
            'master-data' => [
                'view',
                'create',
                'update',
            ],
            'requests' => [
                'view',
                'create',
                'update-draft',
                'submit',
                'correct-returned',
                'resubmit',
                'cancel',
            ],
            'workflows' => [
                'view',
                'create',
                'update',
                'activate',
                'deactivate',
            ],
            'workflow-versions' => [
                'publish',
            ],
            'approvals' => [
                'view',
                'approve',
                'reject',
                'return',
            ],
            'tasks' => [
                'view',
                'assign',
                'update',
                'complete',
            ],
            'reports' => [
                'view',
                'export',
            ],
            'notifications' => [
                'view',
                'mark-read',
            ],
            'audit-logs' => [
                'view',
            ],
            'system-settings' => [
                'view',
                'update',
            ],
            'system-messages' => [
                'view',
                'create',
                'update',
            ],
        ];

        foreach ($permissions as $module => $actions) {
            foreach ($actions as $action) {
                $name = "{$module}.{$action}";

                Permission::updateOrCreate(
                    ['permission_name' => $name],
                    [
                        'description' => ucwords(
                            str_replace('-', ' ', "{$action} {$module}")
                        ),
                    ]
                );
            }
        }
    }
}
