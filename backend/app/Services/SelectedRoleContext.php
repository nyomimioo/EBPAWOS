<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SelectedRoleContext
{
    public const SESSION_KEY = User::SELECTED_ROLE_SESSION_KEY;

    public function activeRoles(User $user): Collection
    {
        return $user->roles()
            ->where('roles.is_active', true)
            ->orderBy('roles.role_name')
            ->get();
    }

    public function currentRole(User $user, Request $request): ?Role
    {
        $roleId = filter_var(
            $request->session()->get(self::SESSION_KEY),
            FILTER_VALIDATE_INT
        );

        if ($roleId === false || $roleId < 1) {
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }

        $role = $user->roles()
            ->where('roles.id', $roleId)
            ->where('roles.is_active', true)
            ->first();

        if (! $role) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return $role;
    }

    public function selectRole(User $user, int $roleId, Request $request): Role
    {
        $role = $user->roles()
            ->where('roles.id', $roleId)
            ->where('roles.is_active', true)
            ->first();

        if (! $role) {
            throw ValidationException::withMessages([
                'role_id' => 'Choose an active role assigned to your account.',
            ]);
        }

        $previousRoleId = $request->session()->get(self::SESSION_KEY);
        $request->session()->put(self::SESSION_KEY, (int) $role->id);

        if ((int) $previousRoleId !== (int) $role->id) {
            $request->session()->regenerate();
        }

        return $role;
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
