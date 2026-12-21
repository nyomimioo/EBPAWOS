<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    private function isSystemAdministrator(User $user): bool
    {
        return $user->hasSelectedRole('System Administrator');
    }

    public function viewAny(User $user): bool
    {
        return $this->isSystemAdministrator($user)
            && $user->hasPermission('roles.view');
    }

    public function view(User $user, Role $role): bool
    {
        return $this->isSystemAdministrator($user)
            && $user->hasPermission('roles.view');
    }

    public function create(User $user): bool
    {
        return $this->isSystemAdministrator($user)
            && $user->hasPermission('roles.create');
    }

    public function update(User $user, Role $role): bool
    {
        return $this->isSystemAdministrator($user)
            && $user->hasPermission('roles.update');
    }

    public function updatePermissions(User $user, Role $role): bool
    {
        return $this->isSystemAdministrator($user)
            && ! $user->roles()->where('roles.id', $role->id)->exists()
            && $user->hasPermission('roles.update');
    }

    public function delete(User $user, Role $role): bool
    {
        return false;
    }

    public function restore(User $user, Role $role): bool
    {
        return false;
    }

    public function forceDelete(User $user, Role $role): bool
    {
        return false;
    }
}