<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use App\Services\DataAccessScopeService;
use App\Services\EmployeeRegistrationAuthority;
use App\Services\SelectedRoleContext;
use Illuminate\Http\Request;

class UserPolicy
{
    public function __construct(
        private readonly DataAccessScopeService $dataAccessScope,
        private readonly SelectedRoleContext $selectedRoleContext,
        private readonly EmployeeRegistrationAuthority $registrationAuthority
    ) {}

    public function viewAny(User $user): bool
    {
        if ($user->hasPermission('users.view')) {
            return true;
        }

        $role = $this->selectedRole($user);

        return $role !== null
            && $role->role_name === 'Employee/Requester';
    }

    public function view(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return true;
        }

        if (! $user->hasPermission('users.view')) {
            return false;
        }

        $role = $this->selectedRole($user);

        return $role !== null
            && $this->dataAccessScope
                ->employees($user, $role)
                ->whereKey($model->id)
                ->exists();
    }

    public function create(User $user): bool
    {
        return $this->registrationAuthority->canRegister(
            $user,
            $this->selectedRole($user)
        );
    }

    public function updateProfile(User $user, User $model): bool
    {
        return $user->is($model);
    }

    public function update(User $user, User $model): bool
    {
        if (
            $user->is($model)
            || ! $user->hasPermission('users.update')
        ) {
            return false;
        }

        $role = $this->selectedRole($user);

        return $role !== null
            && $this->dataAccessScope
                ->employees($user, $role)
                ->whereKey($model->id)
                ->exists();
    }

    public function deactivate(User $user, User $model): bool
    {
        if (
            $user->is($model)
            || ! $user->hasPermission('users.deactivate')
        ) {
            return false;
        }

        $role = $this->selectedRole($user);

        return $role !== null
            && $this->dataAccessScope
                ->employees($user, $role)
                ->whereKey($model->id)
                ->exists();
    }

    public function delete(User $user, User $model): bool
    {
        return false;
    }

    public function restore(User $user, User $model): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }

    private function selectedRole(User $user): ?Role
    {
        $request = app(Request::class);

        return $request->hasSession()
            ? $this->selectedRoleContext->currentRole($user, $request)
            : null;
    }
}
