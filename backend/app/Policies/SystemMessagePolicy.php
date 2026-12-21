<?php

namespace App\Policies;

use App\Models\SystemMessage;
use App\Models\User;

class SystemMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManage($user, 'system-messages.view');
    }

    public function view(User $user, SystemMessage $systemMessage): bool
    {
        return $this->canManage($user, 'system-messages.view');
    }

    public function create(User $user): bool
    {
        return $this->canManage($user, 'system-messages.create');
    }

    public function update(User $user, SystemMessage $systemMessage): bool
    {
        return $this->canManage($user, 'system-messages.update');
    }

    public function delete(User $user, SystemMessage $systemMessage): bool
    {
        return false;
    }

    private function canManage(User $user, string $permission): bool
    {
        return $user->hasSelectedRole('System Administrator')
            && $user->hasPermission($permission);
    }
}
