<?php

namespace App\Http\Controllers\Web;

use App\Contracts\UserServiceInterface;
use App\Filters\EmployeeFilter;
use App\Filters\FilterInput;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterEmployeeRequest;
use App\Models\Role;
use App\Models\LookupValue;
use App\Models\User;
use App\Services\DataAccessScopeService;
use App\Services\EmployeeFieldVisibilityService;
use App\Services\SelectedRoleContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(
        protected UserServiceInterface $userService,
        private readonly DataAccessScopeService $dataAccessScope,
        private readonly EmployeeFieldVisibilityService $employeeFieldVisibility,
        private readonly SelectedRoleContext $selectedRoleContext
    ) {}

    public function create(Request $request): View
    {
        $role = $this->selectedRole($request);
        $this->authorize('create', User::class);
        $departments = $this->activeDepartments($request->user(), $role);

        return view('users.create', compact('departments'));
    }

    public function store(RegisterEmployeeRequest $request): RedirectResponse
    {
        $this->userService->registerEmployee(
            $request->validated(),
            $request->user(),
            $this->selectedRole($request),
            $request->ip()
        );

        return redirect()
            ->route('users.index')
            ->with('success', $this->systemMessageText('EMPLOYEE_REGISTERED'));
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', User::class);
        $role = $this->selectedRole($request);
        $viewer = $request->user();

        $accountStatuses = $this->userService->getAccountStatuses();
        $onboardingStatuses = LookupValue::query()
            ->whereHas('category', fn ($query) => $query
                ->where('category_code', 'ONBOARDING_STATUS')
                ->where('is_active', true))
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
        $departments = $this->activeDepartments($viewer, $role);
        $positions = $this->activePositions($viewer, $role);
        $allowedPositionIds = $positions
            ->when($request->filled('department_id'), fn ($available) => $available
                ->where('department_id', (int) $request->query('department_id')))
            ->pluck('id')
            ->all();
        $filter = new EmployeeFilter;
        $validated = FilterInput::validateQuery($request, $filter, [
            'department_id' => [
                'nullable',
                'integer',
                Rule::in($departments->modelKeys()),
            ],
            'position_id' => [
                'nullable',
                'integer',
                Rule::in($allowedPositionIds),
            ],
            'account_status_id' => [
                'nullable',
                'integer',
                Rule::in($accountStatuses->pluck('id')->all()),
            ],
            'onboarding_status_id' => [
                'nullable',
                'integer',
                Rule::in($onboardingStatuses->pluck('id')->all()),
            ],
        ]);

        $search = trim($validated['search'] ?? '');

        $departmentId = isset($validated['department_id'])
            ? (int) $validated['department_id']
            : null;

        $positionId = isset($validated['position_id'])
            ? (int) $validated['position_id']
            : null;

        $accountStatusId = isset($validated['account_status_id'])
            ? (int) $validated['account_status_id']
            : null;

        $users = $this->userService->getUsers(
            $viewer,
            $role,
            $search,
            $departmentId,
            $positionId,
            $accountStatusId,
            $validated
        );
        $users = $this->employeeFieldVisibility->protectPage(
            $users,
            $viewer,
            $role
        );

        $activeFilterLabels = array_filter([
            $search !== '' ? 'Search applied' : null,
            $departmentId !== null
                ? 'Department: '.($departments->firstWhere('id', $departmentId)?->department_name ?? '')
                : null,
            $positionId !== null
                ? 'Position: '.($positions->firstWhere('id', $positionId)?->position_name ?? '')
                : null,
            $accountStatusId !== null
                ? 'Account status: '.($accountStatuses->firstWhere('id', $accountStatusId)?->label ?? '')
                : null,
            ! empty($validated['onboarding_status_id'])
                ? 'Onboarding status: '.($onboardingStatuses->firstWhere(
                    'id',
                    (int) $validated['onboarding_status_id']
                )?->label ?? '')
                : null,
            ! empty($validated['date_from']) ? 'From: '.$validated['date_from'] : null,
            ! empty($validated['date_to']) ? 'To: '.$validated['date_to'] : null,
            ! empty($validated['sort_by']) && $validated['sort_by'] !== 'employee_number'
                ? 'Sort: '.ucwords(str_replace('_', ' ', $validated['sort_by']))
                : null,
            ! empty($validated['sort_direction']) && $validated['sort_direction'] !== 'asc'
                ? 'Direction: '.$validated['sort_direction']
                : null,
            ! empty($validated['per_page']) && (int) $validated['per_page'] !== 15
                ? 'Rows: '.$validated['per_page']
                : null,
        ]);

        return view('users.index', compact(
            'users',
            'search',
            'departmentId',
            'positionId',
            'accountStatusId',
            'departments',
            'positions',
            'accountStatuses',
            'onboardingStatuses',
            'validated',
            'activeFilterLabels'
        ));
    }
    public function show(int $user, Request $request)
    {
        $role = $this->selectedRole($request);
        $employee = $this->userService->getUserDetails(
            $user,
            $request->user(),
            $role
        );

        $this->authorize('view', $employee);
        $employee = $this->employeeFieldVisibility->protectEmployee(
            $request->user(),
            $role,
            $employee
        );
        $canViewPersonalInformation = (bool) $employee
            ->getAttribute('can_view_personal_information');

        return view('users.show', compact(
            'employee',
            'canViewPersonalInformation'
        ));
    }

    private function selectedRole(Request $request): Role
    {
        $role = $this->selectedRoleContext->currentRole(
            $request->user(),
            $request
        );

        abort_unless($role, 403);

        return $role;
    }

    private function activeDepartments(User $viewer, Role $role)
    {
        return $this->dataAccessScope
            ->departments($viewer, $role)
            ->where('departments.is_active', true)
            ->whereNull('departments.merged_into_department_id')
            ->orderBy('departments.department_name')
            ->get();
    }

    private function activePositions(User $viewer, Role $role)
    {
        return $this->dataAccessScope
            ->positions($viewer, $role)
            ->with('department')
            ->where('positions.is_active', true)
            ->whereHas('department', fn ($query) => $query
                ->where('is_active', true)
                ->whereNull('merged_into_department_id'))
            ->orderBy('positions.position_name')
            ->get();
    }
}