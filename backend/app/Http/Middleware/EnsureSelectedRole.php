<?php

namespace App\Http\Middleware;

use App\Services\SelectedRoleContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSelectedRole
{
    public function __construct(
        private readonly SelectedRoleContext $roleContext
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($request->routeIs('logout')) {
            return $next($request);
        }

        $roles = $this->roleContext->activeRoles($user);

        if ($roles->isEmpty()) {
            $this->roleContext->clear($request);
            abort(403, 'No active role is assigned to this account.');
        }

        if ($roles->count() === 1) {
            $this->roleContext->selectRole($user, (int) $roles->first()->id, $request);

            return $next($request);
        }

        if ($this->roleContext->currentRole($user, $request)) {
            return $next($request);
        }

        if ($request->routeIs('role-context.show', 'role-context.store')) {
            return $next($request);
        }

        return redirect()->route('role-context.show');
    }
}
