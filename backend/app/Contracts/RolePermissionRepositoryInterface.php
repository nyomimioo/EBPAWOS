<?php

namespace App\Contracts;

use App\Models\Role;
use Illuminate\Support\Collection;

interface RolePermissionRepositoryInterface extends BaseRepositoryInterface
{
    public function getRoles(): Collection;

    public function getRolePermissions(Role $role): Collection;

    public function getAssignablePermissions(): Collection;

    public function syncRolePermissions(Role $role, array $permissionIds): void;
}