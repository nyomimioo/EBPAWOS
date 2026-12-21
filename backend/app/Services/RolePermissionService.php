<?php

namespace App\Services;

use App\Contracts\RolePermissionRepositoryInterface;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Workflow\WorkflowApprovalAuthority;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RolePermissionService
{
    private const PROTECTED_ADMIN_PERMISSIONS = [
        'dashboard.view',
        'roles.view',
        'roles.update',
        'permissions.view',
        'audit-logs.view',
    ];

    public function __construct(
        private RolePermissionRepositoryInterface $rolePermissionRepository
    ) {}

    public function updateRolePermissions(
        Role $role,
        array $permissionIds,
        User $actor,
        ?string $ipAddress = null
    ): void {
        if (! $actor->hasSelectedRole('System Administrator')) {
            abort(403, 'Only the System Administrator can manage role permissions.');
        }

        DB::transaction(function () use ($role, $permissionIds, $actor, $ipAddress) {
            $lockedRole = Role::query()
                ->whereKey($role->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_if(
                $actor->roles()->where('roles.id', $lockedRole->id)->exists(),
                403,
                'You cannot change permissions for a role assigned to your own account.'
            );

            Gate::authorize('updatePermissions', $lockedRole);

            $permissionIds = collect($permissionIds)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (
                count($permissionIds) !== 0
                && Permission::query()->whereIn('id', $permissionIds)->count()
                    !== count($permissionIds)
            ) {
                throw ValidationException::withMessages([
                    'permissions' => 'One or more selected permissions are invalid.',
                ]);
            }

            $currentPermissions = $this->rolePermissionRepository
                ->getRolePermissions($lockedRole);

            $oldPermissionNames = $currentPermissions
                ->pluck('permission_name')
                ->sort()
                ->values()
                ->all();

            if ($lockedRole->role_name === 'System Administrator') {
                $requestedPermissionNames = Permission::query()
                    ->whereIn('id', $permissionIds)
                    ->pluck('permission_name');

                if ($requestedPermissionNames->contains(
                    fn (string $permissionName): bool => ! WorkflowApprovalAuthority::mayReceivePermission(
                        $lockedRole->role_name,
                        $permissionName
                    )
                )) {
                    throw ValidationException::withMessages([
                        'permissions' => 'The System Administrator role cannot be granted approval permissions.',
                    ]);
                }

                $protectedPermissions = Permission::query()
                    ->whereIn('permission_name', self::PROTECTED_ADMIN_PERMISSIONS)
                    ->get(['id', 'permission_name']);

                if ($protectedPermissions->count() !== count(self::PROTECTED_ADMIN_PERMISSIONS)) {
                    throw new RuntimeException(
                        'One or more protected System Administrator permissions are missing.'
                    );
                }

                $permissionIds = collect($permissionIds)
                    ->merge($protectedPermissions->pluck('id'))
                    ->unique()
                    ->values()
                    ->all();
            }

            $newPermissionNames = Permission::query()
                ->whereIn('id', $permissionIds)
                ->orderBy('permission_name')
                ->pluck('permission_name')
                ->all();

            $oldSorted = $oldPermissionNames;
            $newSorted = $newPermissionNames;

            sort($oldSorted);
            sort($newSorted);

            if ($oldSorted === $newSorted) {
                return;
            }

            $addedPermissions = array_values(
                array_diff($newPermissionNames, $oldPermissionNames)
            );

            $removedPermissions = array_values(
                array_diff($oldPermissionNames, $newPermissionNames)
            );

            $this->rolePermissionRepository->syncRolePermissions(
                $lockedRole,
                $permissionIds
            );

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'ROLE_PERMISSIONS_UPDATED',
                'module' => 'RBAC',
                'description' => sprintf(
                    'Role: %s. Added permissions: [%s]. Removed permissions: [%s].',
                    $lockedRole->role_name,
                    implode(', ', $addedPermissions) ?: 'None',
                    implode(', ', $removedPermissions) ?: 'None'
                ),
                'target_type' => Role::class,
                'target_id' => $lockedRole->id,
                'ip_address' => $ipAddress,
            ]);
        });
    }
}