<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use RuntimeException;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $rolePermissions = [
            'System Administrator' => [
                'dashboard.view',
                'users.view',
                'users.update',
                'users.deactivate',
                'roles.view',
                'roles.create',
                'roles.update',
                'permissions.view',
                'permissions.create',
                'permissions.update',
                'departments.view',
                'departments.create',
                'departments.update',
                'departments.deactivate',
                'departments.merge',
                'departments.reactivate',
                'department-manager-assignments.view',
                'department-manager-assignments.create',
                'department-manager-assignments.revoke',
                'positions.view',
                'positions.create',
                'positions.update',
                'positions.deactivate',
                'positions.reactivate',
                'request-types.view',
                'request-types.create',
                'request-types.update',
                'request-types.deactivate',
                'request-types.reactivate',
                'master-data.view',
                'master-data.create',
                'master-data.update',
                'workflows.view',
                'workflows.create',
                'workflows.update',
                'workflows.activate',
                'workflows.deactivate',
                'workflow-versions.publish',
                'reports.view',
                'reports.export',
                'audit-logs.view',
                'notifications.view',
                'notifications.mark-read',
                'system-settings.view',
                'system-settings.update',
                'system-messages.view',
                'system-messages.create',
                'system-messages.update',
                'officer-work-allocations.manage-non-hr',
                'employee-registration-settings.manage',
            ],

            'Employee/Requester' => [
                'dashboard.view',
                'requests.view',
                'requests.create',
                'requests.update-draft',
                'requests.submit',
                'requests.correct-returned',
                'requests.resubmit',
                'requests.cancel',
                'notifications.view',
                'notifications.mark-read',
            ],

            'Department Manager' => [
                'dashboard.view',
                'requests.view',
                'requests.submit',
                'officer-acting-assignments.view',
                'officer-acting-assignments.create',
                'officer-acting-assignments.revoke',
                'officer-acting-assignments.history',
                'officer-acting-assignments.manage',
                'approvals.view',
                'approvals.approve',
                'approvals.reject',
                'approvals.return',
                'tasks.view',
                'tasks.assign',
                'tasks.update',
                'tasks.complete',
                'reports.view',
                'reports.export',
                'notifications.view',
                'notifications.mark-read',
            ],

            'HR Officer' => [
                'dashboard.view',
                'users.view',
                'users.register',
                'employee-registrations.create',
                'employee-registrations.view',
                'users.update',
                'employee-invitations.view',
                'requests.view',
                'requests.submit',
                'approvals.view',
                'approvals.approve',
                'approvals.reject',
                'approvals.return',
                'tasks.view',
                'tasks.update',
                'tasks.complete',
                'reports.view',
                'reports.export',
                'notifications.view',
                'notifications.mark-read',
            ],

            'Finance Officer' => [
                'dashboard.view',
                'requests.view',
                'requests.submit',
                'approvals.view',
                'approvals.approve',
                'approvals.reject',
                'approvals.return',
                'tasks.view',
                'tasks.update',
                'tasks.complete',
                'reports.view',
                'reports.export',
                'notifications.view',
                'notifications.mark-read',
            ],

            'IT Officer' => [
                'dashboard.view',
                'users.view',
                'users.record-company-email',
                'employee-registrations.review',
                'employee-invitations.view',
                'employee-invitations.send',
                'requests.view',
                'requests.submit',
                'approvals.view',
                'approvals.approve',
                'approvals.reject',
                'approvals.return',
                'tasks.view',
                'tasks.update',
                'tasks.complete',
                'notifications.view',
                'notifications.mark-read',
            ],

            'Final Approver' => [
                'dashboard.view',
                'requests.view',
                'approvals.view',
                'approvals.approve',
                'approvals.reject',
                'approvals.return',
                'tasks.view',
                'tasks.update',
                'tasks.complete',
                'notifications.view',
                'notifications.mark-read',
            ],
        ];

        foreach ($rolePermissions as $roleName => $permissionNames) {
            $role = Role::where('role_name', $roleName)->firstOrFail();

            $permissions = Permission::whereIn(
                'permission_name',
                $permissionNames
            )->pluck('id')->all();

            if (count($permissions) !== count($permissionNames)) {
                throw new RuntimeException(
                    "Some permissions are missing for role: {$roleName}"
                );
            }

            // Add initial default permissions without overwriting
            // permissions managed dynamically by the System Administrator.
            $role->permissions()->syncWithoutDetaching($permissions);
        }
    }
}
