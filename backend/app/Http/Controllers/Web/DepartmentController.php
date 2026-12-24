<?php

namespace App\Http\Controllers\Web;

use App\Contracts\DepartmentServiceInterface;
use App\Filters\DepartmentFilter;
use App\Filters\FilterInput;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeactivateDepartmentRequest;
use App\Http\Requests\MergeDepartmentRequest;
use App\Http\Requests\ReactivateDepartmentRequest;
use App\Http\Requests\SeparateDepartmentRequest;
use App\Http\Requests\StoreDepartmentRequest;
use App\Http\Requests\UpdateDepartmentRequest;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Services\DataAccessScopeService;
use App\Services\SelectedRoleContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    public function __construct(
        private DepartmentServiceInterface $departmentService,
        private readonly DataAccessScopeService $dataAccessScope,
        private readonly SelectedRoleContext $selectedRoleContext
    ) {}

    public function index(Request $request): View
    {
        $role = $this->selectedRole($request);
        $filter = new DepartmentFilter;
        $baseQuery = $this->dataAccessScope->departments($request->user(), $role);
        $managerIds = (clone $baseQuery)
            ->whereHas('activePrimaryManagerAssignment')
            ->with('activePrimaryManagerAssignment:user_id,active_primary_department_id')
            ->get(['departments.id'])
            ->pluck('activePrimaryManagerAssignment.user_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $filters = FilterInput::validateQuery($request, $filter, [
            'status' => ['nullable', Rule::in(['active', 'inactive', 'merged'])],
            'primary_manager_id' => [
                'nullable',
                'integer',
                Rule::in($managerIds),
            ],
        ]);
        $managerOptions = User::query()
            ->whereIn('id', $managerIds)
            ->orderBy('name')
            ->get(['id', 'name']);
        $mergeCandidates = (clone $baseQuery)
            ->where('departments.is_active', true)
            ->whereNull('departments.merged_into_department_id')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('department_merge_snapshots')
                    ->whereColumn(
                        'department_merge_snapshots.merged_department_id',
                        'departments.id'
                    )
                    ->whereNull('department_merge_snapshots.separated_at');
            })
            ->orderBy('departments.department_name')
            ->get(['departments.id', 'departments.department_name']);
        $mergeManagerOptions = User::query()
            ->whereIn('department_id', $mergeCandidates->pluck('id'))
            ->whereHas('accountStatus', function ($query) {
                $query->where('value_code', 'ACTIVE')
                    ->where('is_active', true)
                    ->whereHas('category', fn ($category) => $category
                        ->where('category_code', 'ACCOUNT_STATUS')
                        ->where('is_active', true));
            })
            ->whereHas('roles', fn ($query) => $query
                ->where('role_name', 'Department Manager')
                ->where('roles.is_active', true))
            ->with('department:id,department_name')
            ->orderBy('name')
            ->get(['id', 'name', 'department_id']);
        $separableDepartmentIds = DB::table('department_merge_snapshots')
            ->whereNull('separated_at')
            ->groupBy('merged_department_id')
            ->havingRaw('COUNT(*) >= 2')
            ->pluck('merged_department_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $activeFilterLabels = array_filter([
            ! empty($filters['search']) ? 'Search applied' : null,
            ! empty($filters['status'])
                ? 'Status: '.ucfirst($filters['status'])
                : null,
            ! empty($filters['primary_manager_id'])
                ? 'Primary Manager: '.($managerOptions->firstWhere(
                    'id',
                    (int) $filters['primary_manager_id']
                )?->name ?? '')
                : null,
            ! empty($filters['sort_by']) && $filters['sort_by'] !== 'department_name'
                ? 'Sort: '.ucwords(str_replace('_', ' ', $filters['sort_by']))
                : null,
            ! empty($filters['sort_direction']) && $filters['sort_direction'] !== 'asc'
                ? 'Direction: '.$filters['sort_direction']
                : null,
            ! empty($filters['per_page']) && (int) $filters['per_page'] !== 15
                ? 'Rows: '.$filters['per_page']
                : null,
        ]);

        return view('departments.index', [
            'departments' => $filter->paginate(
                (clone $baseQuery)
                    ->with(['mergedIntoDepartment', 'officerRole'])
                    ->withCount('mergedDepartments')
                    ->withCount(['users', 'requests']),
                $filters
            ),
            'filters' => $filters,
            'managerOptions' => $managerOptions,
            'mergeCandidates' => $mergeCandidates,
            'mergeManagerOptions' => $mergeManagerOptions,
            'officerRoles' => $this->officerRoles(),
            'separableDepartmentIds' => $separableDepartmentIds,
            'activeFilterLabels' => $activeFilterLabels,
        ]);
    }

    public function create(): View
    {
        return view('departments.create', [
            'officerRoles' => $this->officerRoles(),
        ]);
    }

    public function store(StoreDepartmentRequest $request): RedirectResponse
    {
        $this->departmentService->createDepartment($request->validated());

        return redirect()
            ->route('departments.index')
            ->with('success', $this->systemMessageText('DEPARTMENT_CREATED'));
    }

    public function edit(Department $department, Request $request): View
    {
        $this->ensureDepartmentIsAccessible($department, $request);

        return view('departments.edit', [
            'department' => $department,
            'officerRoles' => $this->officerRoles(),
        ]);
    }

    public function update(
        UpdateDepartmentRequest $request,
        Department $department
    ): RedirectResponse {
        $this->ensureDepartmentIsAccessible($department, $request);
        $this->departmentService->updateDepartment(
            $department,
            $request->validated()
        );

        return redirect()
            ->route('departments.index')
            ->with('success', $this->systemMessageText('DEPARTMENT_UPDATED'));
    }

    public function deactivate(
        DeactivateDepartmentRequest $request,
        Department $department
    ): RedirectResponse {
        $this->ensureDepartmentIsAccessible($department, $request);
        $this->departmentService->deactivateDepartment(
            $department,
            $request->validated('reason'),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('departments.index')
            ->with('success', $this->systemMessageText('DEPARTMENT_DEACTIVATED'));
    }

    public function merge(
        MergeDepartmentRequest $request
    ): RedirectResponse {
        $data = $request->validated();
        $accessibleIds = $this->dataAccessScope
            ->departments($request->user(), $this->selectedRole($request))
            ->whereIn('departments.id', $data['department_ids'])
            ->pluck('departments.id')
            ->map(fn ($id) => (int) $id);

        abort_unless($accessibleIds->count() === count($data['department_ids']), 404);

        $this->departmentService->mergeDepartments($data, $request->user(), $request->ip());

        return redirect()
            ->route('departments.index')
            ->with('success', $this->systemMessageText('DEPARTMENTS_MERGED'));
    }

    public function separate(
        SeparateDepartmentRequest $request,
        Department $department
    ): RedirectResponse {
        $this->ensureDepartmentIsAccessible($department, $request);
        $this->departmentService->separateDepartment(
            $department,
            $request->validated('reason'),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('departments.index')
            ->with('success', 'The original departments and their assignments have been restored.');
    }

    public function reactivate(
        ReactivateDepartmentRequest $request,
        Department $department
    ): RedirectResponse {
        $this->ensureDepartmentIsAccessible($department, $request);
        $this->departmentService->reactivateDepartment(
            $department,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('departments.index')
            ->with('success', $this->systemMessageText('DEPARTMENT_REACTIVATED'));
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

    private function ensureDepartmentIsAccessible(
        Department $department,
        Request $request
    ): void {
        $accessible = $this->dataAccessScope
            ->departments(
                $request->user(),
                $this->selectedRole($request)
            )
            ->whereKey($department->id)
            ->exists();

        abort_unless($accessible, 404);
    }

    private function officerRoles()
    {
        return Role::query()
            ->where('is_active', true)
            ->whereIn('role_name', ['HR Officer', 'IT Officer', 'Finance Officer'])
            ->orderBy('role_name')
            ->get(['id', 'role_name']);
    }
}
