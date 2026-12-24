<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterEmployeeRequest;
use App\Models\Department;
use App\Models\EmployeeRegistration;
use App\Models\Role;
use App\Services\EmployeeRegistrationAuthority;
use App\Services\EmployeeRegistrationService;
use App\Services\SelectedRoleContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeRegistrationController extends Controller
{
    public function __construct(
        private readonly EmployeeRegistrationAuthority $authority,
        private readonly SelectedRoleContext $selectedRoleContext,
        private readonly EmployeeRegistrationService $registrations
    ) {}

    public function create(Request $request): View
    {
        $role = $this->selectedRole($request);
        $this->authority->assertCanRegister($request->user(), $role);
        $departments = Department::query()
            ->where('is_active', true)
            ->whereNull('merged_into_department_id')
            ->orderBy('department_name')
            ->get();

        return view('users.create', compact('departments'));
    }

    public function store(RegisterEmployeeRequest $request): RedirectResponse
    {
        $this->registrations->register(
            $request->validated(),
            $request->user(),
            $this->selectedRole($request),
            (string) $request->ip()
        );

        return redirect()
            ->route('employee-registrations.index')
            ->with('success', 'Employee registration submitted for independent IT review.');
    }

    public function index(Request $request): View
    {
        $role = $this->selectedRole($request);
        $this->authority->assertCanRegister($request->user(), $role);
        $registrations = EmployeeRegistration::query()
            ->with(['employee', 'department', 'position', 'registeredBy', 'reviewedBy'])
            ->latest('submitted_at')
            ->paginate(20)
            ->withQueryString();

        return view('employee-registrations.index', compact('registrations'));
    }

    public function show(Request $request, EmployeeRegistration $registration): View
    {
        $role = $this->selectedRole($request);
        $this->authority->assertCanRegister($request->user(), $role);
        $registration->load([
            'employee.accountStatus',
            'employee.onboardingStatus',
            'department',
            'position',
            'registeredBy',
            'reviewedBy',
        ]);
        $canResendInvitation = $registration->status === EmployeeRegistration::STATUS_APPROVED
            && $registration->employee?->accountStatus?->value_code !== 'ACTIVE';

        return view(
            'employee-registrations.show',
            compact('registration', 'canResendInvitation')
        );
    }

    public function resendInvitation(
        Request $request,
        EmployeeRegistration $registration
    ): RedirectResponse {
        $this->registrations->resendInvitation(
            $registration,
            $request->user(),
            $this->selectedRole($request),
            (string) $request->ip()
        );

        return redirect()
            ->route('employee-registrations.show', $registration)
            ->with('success', 'A new activation invitation was sent to the employee personal email address.');
    }

    private function selectedRole(Request $request): Role
    {
        $role = $this->selectedRoleContext->currentRole($request->user(), $request);
        abort_unless($role, 403);

        return $role;
    }
}
