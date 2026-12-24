<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Filters\DashboardFilter;
use App\Filters\FilterInput;
use App\Models\Role;
use App\Services\DashboardService;
use App\Services\EmployeeRegistrationAuthority;
use App\Services\SelectedRoleContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private DashboardService $dashboardService,
        private readonly SelectedRoleContext $selectedRoleContext,
        private readonly EmployeeRegistrationAuthority $registrationAuthority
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
            'canSubmitRequest' => in_array($role->role_name, [
                'Employee/Requester',
                'Department Manager',
                'HR Officer',
                'Finance Officer',
                'IT Officer',
            ], true)
                && $request->user()->hasPermission('requests.submit'),
            'canRegisterEmployees' => $this->registrationAuthority->canRegister(
                $request->user(),
                $role
            ),
            'canReviewEmployeeRegistrations' => $this->registrationAuthority->canReview(
                $request->user(),
                $role
            ),
            'canManageEmployeeRegistrationSettings' => $role->role_name === 'System Administrator'
                && $request->user()->hasPermission('employee-registration-settings.manage'),
        ]);
    }
}
