<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\EmployeeRegistration;
use App\Models\Role;
use App\Services\EmployeeRegistrationAuthority;
use App\Services\EmployeeRegistrationService;
use App\Services\SelectedRoleContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeRegistrationReviewController extends Controller
{
    public function __construct(
        private readonly EmployeeRegistrationAuthority $authority,
        private readonly EmployeeRegistrationService $registrations,
        private readonly SelectedRoleContext $selectedRoleContext
    ) {}

    public function index(Request $request): View
    {
        $role = $this->selectedRole($request);
        $this->authority->assertCanReview($request->user(), $role);
        $registrations = EmployeeRegistration::query()
            ->where('status', EmployeeRegistration::STATUS_PENDING_IT_REVIEW)
            ->with(['employee', 'department', 'position', 'registeredBy'])
            ->latest('submitted_at')
            ->paginate(20)
            ->withQueryString();

        return view('employee-registrations.review-index', compact('registrations'));
    }

    public function show(Request $request, EmployeeRegistration $registration): View
    {
        $this->authority->assertCanReview(
            $request->user(),
            $this->selectedRole($request)
        );
        $registration->load([
            'employee.accountStatus',
            'department',
            'position',
            'registeredBy',
            'reviewedBy',
        ]);

        return view('employee-registrations.review-show', compact('registration'));
    }

    public function approve(Request $request, EmployeeRegistration $registration): RedirectResponse
    {
        $validated = $request->validate([
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->registrations->review(
            $registration,
            'APPROVE',
            $validated['comments'] ?? null,
            $request->user(),
            $this->selectedRole($request),
            (string) $request->ip()
        );

        return redirect()
            ->route('employee-registrations.review')
            ->with('success', 'Employee registration approved; the activation invitation was sent.');
    }

    public function reject(Request $request, EmployeeRegistration $registration): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $this->registrations->review(
            $registration,
            'REJECT',
            $validated['reason'],
            $request->user(),
            $this->selectedRole($request),
            (string) $request->ip()
        );

        return redirect()
            ->route('employee-registrations.review')
            ->with('success', 'Employee registration rejected.');
    }

    private function selectedRole(Request $request): Role
    {
        $role = $this->selectedRoleContext->currentRole($request->user(), $request);
        abort_unless($role, 403);

        return $role;
    }
}
