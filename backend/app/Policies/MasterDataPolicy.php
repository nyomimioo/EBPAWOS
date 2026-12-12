<?php

namespace App\Policies;

use App\Models\User;

class MasterDataPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('master-data.view');
    }

    public function view(User $user, mixed $model): bool
    {
        return $user->hasPermission('master-data.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('master-data.create');
    }

    public function update(User $user, mixed $model): bool
    {
        return $user->hasPermission('master-data.update');
    }

    public function delete(User $user, mixed $model): bool
    {
        return false;
    }
}
