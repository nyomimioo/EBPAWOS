<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Filters\DashboardFilter;
use App\Filters\FilterInput;
use App\Models\Role;
use App\Services\DashboardService;
use App\Services\SelectedRoleContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private DashboardService $dashboardService,
        private readonly SelectedRoleContext $selectedRoleContext
    ) {}

    public function index(Request $request): View
    {
        $role = $this->selectedRoleContext->currentRole(
            $request->user(),
            $request
        );
        abort_unless($role instanceof Role, 403);

        $filters = FilterInput::validateQuery($request, new DashboardFilter);

        return view('dashboard.index', [
            'user' => $request->user(),
            'selectedRole' => $role,
            ...$this->dashboardService->getDashboardData(
                $request->user(),
                $role,
                $filters
            ),
            'canSubmitRequest' => $role->role_name === 'Employee/Requester'
                && $request->user()->hasPermission('requests.submit'),
        ]);
    }
}
