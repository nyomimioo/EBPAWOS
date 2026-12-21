<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\SelectRoleContextRequest;
use App\Services\SelectedRoleContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RoleContextController extends Controller
{
    public function __construct(
        private readonly SelectedRoleContext $roleContext
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('role-context.show', [
            'roles' => $this->roleContext->activeRoles($user),
            'selectedRole' => $this->roleContext->currentRole($user, $request),
        ]);
    }

    public function store(
        SelectRoleContextRequest $request
    ): RedirectResponse {
        $role = $this->roleContext->selectRole(
            $request->user(),
            (int) $request->validated('role_id'),
            $request
        );

        $destination = $request->user()->hasPermission('dashboard.view')
            ? route('dashboard')
            : route('role-context.show');

        return redirect($destination)
            ->with('success', $this->systemMessageText('SELECTED_ROLE_CHANGED', [
                'role' => $role->role_name,
            ]));
    }
}
