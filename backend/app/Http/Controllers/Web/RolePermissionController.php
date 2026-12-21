<?php

namespace App\Http\Controllers\Web;

use App\Contracts\RolePermissionRepositoryInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateRolePermissionsRequest;
use App\Models\Role;
use App\Services\RolePermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class RolePermissionController extends Controller
{
    public function __construct(
        private RolePermissionRepositoryInterface $rolePermissionRepository,
        private RolePermissionService $rolePermissionService
    ) {}

    public function index(): View
    {
        $this->authorize('viewAny', Role::class);

        $roles = $this->rolePermissionRepository->getRoles();

        return view('roles.permissions.index', compact('roles'));
    }

    public function edit(Role $role): View
    {
        $this->authorize('updatePermissions', $role);

        $permissions = $this->rolePermissionRepository
            ->getAssignablePermissions();

        $assignedPermissionIds = $this->rolePermissionRepository
            ->getRolePermissions($role)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return view('roles.permissions.edit', compact(
            'role',
            'permissions',
            'assignedPermissionIds'
        ));
    }

    public function update(
        UpdateRolePermissionsRequest $request,
        Role $role
    ): RedirectResponse {
        $this->rolePermissionService->updateRolePermissions(
            $role,
            $request->validated('permissions', []),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('roles.permissions.edit', $role)
            ->with('success', $this->systemMessageText('ROLE_PERMISSIONS_UPDATED'));
    }
}