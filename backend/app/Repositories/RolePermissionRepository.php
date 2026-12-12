<?php

namespace App\Repositories;

use App\Contracts\RolePermissionRepositoryInterface;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Collection;

class RolePermissionRepository extends BaseRepository implements RolePermissionRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(new Role());
    }

    public function getRoles(): Collection
    {
        return Role::query()
            ->withCount('permissions')
            ->orderBy('role_name')
            ->get();
    }

    public function getRolePermissions(Role $role): Collection
    {
        return $role->permissions()
            ->orderBy('permission_name')
            ->get();
    }

    public function getAssignablePermissions(): Collection
    {
        return Permission::query()
            ->orderBy('permission_name')
            ->get();
    }

    public function syncRolePermissions(Role $role, array $permissionIds): void
    {
        $role->permissions()->sync($permissionIds);
    }
}