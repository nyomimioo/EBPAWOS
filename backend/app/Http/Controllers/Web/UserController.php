<?php

namespace App\Http\Controllers\Web;

use App\Contracts\DepartmentServiceInterface;
use App\Contracts\PositionServiceInterface;
use App\Contracts\UserServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterEmployeeRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(
        protected UserServiceInterface $userService,
        protected DepartmentServiceInterface $departmentService,
        protected PositionServiceInterface $positionService
    ) {}

    public function create(): View
    {
        $departments = $this->departmentService
            ->getDepartments()
            ->filter(fn ($department) =>
                $department->is_active
                && $department->merged_into_department_id === null
            )
            ->values();

        return view('users.create', compact('departments'));
    }

    public function store(RegisterEmployeeRequest $request): RedirectResponse
    {
        $this->userService->registerEmployee(
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('users.index')
            ->with('success', 'Employee registered successfully.');
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', User::class);

        $accountStatuses = $this->userService->getAccountStatuses();

        $positionRule = Rule::exists('positions', 'id');

        if ($request->filled('department_id')) {
            $positionRule->where(
                'department_id',
                (int) $request->input('department_id')
            );
        }

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'position_id' => ['nullable', 'integer', $positionRule],
            'account_status_id' => [
                'nullable',
                'integer',
                Rule::in($accountStatuses->pluck('id')->all()),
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
            $search,
            $departmentId,
            $positionId,
            $accountStatusId
        );

        $departments = $this->departmentService
            ->getDepartments()
            ->filter(fn ($department) =>
                $department->is_active
                && $department->merged_into_department_id === null
            )
            ->values();

        $positions = $this->positionService
            ->getPositions('', null, true)
            ->filter(fn ($position) =>
                $position->department
                && $position->department->is_active
                && $position->department->merged_into_department_id === null
            )
            ->values();

        return view('users.index', compact(
            'users',
            'search',
            'departmentId',
            'positionId',
            'accountStatusId',
            'departments',
            'positions',
            'accountStatuses'
        ));
    }
    public function show(int $user)
    {
        $employee = $this->userService->getUserDetails($user);

        $this->authorize('view', $employee);

        return view('users.show', compact('employee'));
    }
}