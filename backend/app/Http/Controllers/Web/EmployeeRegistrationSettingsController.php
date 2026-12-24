<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\EmployeeRegistrationHrAssignmentService;
use App\Services\SelectedRoleContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeRegistrationSettingsController extends Controller
{
    public function __construct(
        private readonly EmployeeRegistrationHrAssignmentService $assignments,
        private readonly SelectedRoleContext $selectedRoleContext
    ) {}

    public function index(Request $request): View
    {
        $role = $this->selectedRole($request);
        $this->assignments->assertCanManage($request->user(), $role);
        $schemaInstalled = $this->assignments->schemaInstalled();

        return view('employee-registration-settings.index', [
            'schemaInstalled' => $schemaInstalled,
            'currentAssignment' => $schemaInstalled ? $this->assignments->current() : null,
            'history' => $schemaInstalled ? $this->assignments->history() : null,
            'eligibleOfficers' => $this->assignments->eligibleOfficers(),
        ]);
    }

    public function assign(Request $request): RedirectResponse
    {
        $role = $this->selectedRole($request);
        $this->assignments->assertCanManage($request->user(), $role);
        $validated = $request->validate([
            'hr_officer_user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id'),
            ],
        ]);

        $this->assignments->assign(
            $request->user(),
            $role,
            (int) $validated['hr_officer_user_id'],
            (string) $request->ip()
        );

        return redirect()
            ->route('employee-registration-settings.index')
            ->with('success', 'The Employee Registration HR Officer assignment was saved.');
    }

    public function revoke(Request $request): RedirectResponse
    {
        $role = $this->selectedRole($request);
        $this->assignments->assertCanManage($request->user(), $role);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $this->assignments->revoke(
            $request->user(),
            $role,
            $validated['reason'],
            (string) $request->ip()
        );

        return redirect()
            ->route('employee-registration-settings.index')
            ->with('success', 'The Employee Registration HR Officer assignment was revoked.');
    }

    private function selectedRole(Request $request): Role
    {
        $role = $this->selectedRoleContext->currentRole($request->user(), $request);
        abort_unless($role, 403);

        return $role;
    }
}
