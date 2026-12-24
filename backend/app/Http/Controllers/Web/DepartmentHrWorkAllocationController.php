<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\OfficerActingWorkAllocation;
use App\Models\OfficerResponsibilityDefinition;
use App\Models\OfficerWorkAllocation;
use App\Models\OfficerWorkAllocationHistory;
use App\Models\OfficerWorkAllocationScope;
use App\Models\RequestType;
use App\Models\User;
use App\Services\OfficerWorkAllocationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepartmentHrWorkAllocationController extends Controller
{
    public function __construct(
        private readonly OfficerWorkAllocationService $service
    ) {}

    public function primary(Request $request): View
    {
        return $this->allocations($request, 'PRIMARY');
    }

    public function backups(Request $request): View
    {
        return $this->allocations($request, 'BACKUP');
    }

    private function allocations(Request $request, string $designation): View
    {
        $departmentIds = $this->service->authorizedManagerDepartmentIdsFor($request->user());
        $departmentRoleIds = $this->departmentOfficerRoleIds($departmentIds);
        $roleIds = $departmentRoleIds->filter()->values()->unique()->values();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'department_id' => ['nullable', 'integer'],
            'officer_user_id' => ['nullable', 'integer'],
            'responsibility_id' => ['nullable', 'integer'],
            'request_type_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:ACTIVE,INACTIVE'],
            'edit' => ['nullable', 'integer'],
        ]);
        $departmentId = isset($filters['department_id'])
            ? (int) $filters['department_id']
            : null;
        $this->assertDepartmentFilter($departmentId, $departmentIds);

        $query = OfficerWorkAllocation::query()
            ->with([
                'responsibility.officerRole',
                'officer',
                'assignedBy',
                'status',
                'scopes' => fn ($scope) => $scope
                    ->whereIn('department_id', $departmentIds)
                    ->with(['department', 'requestType']),
            ])
            ->withCount('scopes')
            ->where('designation', $designation)
            ->whereHas('responsibility', fn ($responsibility) => $responsibility
                ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW']))
            ->whereHas('scopes', fn ($scope) => $scope
                ->whereIn('department_id', $departmentIds))
            ->when($departmentId !== null, fn ($allocations) => $allocations
                ->whereHas('scopes', fn ($scope) => $scope
                    ->where('department_id', $departmentId)))
            ->when($filters['officer_user_id'] ?? null, fn ($allocations, $officerId) => $allocations
                ->where('officer_user_id', $officerId))
            ->when($filters['responsibility_id'] ?? null, fn ($allocations, $responsibilityId) => $allocations
                ->where('responsibility_id', $responsibilityId))
            ->when($filters['request_type_id'] ?? null, fn ($allocations, $requestTypeId) => $allocations
                ->whereHas('scopes', fn ($scope) => $scope
                    ->where('request_type_id', $requestTypeId)))
            ->when($filters['status'] ?? null, fn ($allocations, $status) => $allocations
                ->whereHas('status', fn ($statusQuery) => $statusQuery
                    ->where('value_code', $status)))
            ->when($filters['search'] ?? null, function ($allocations, $search): void {
                $allocations->where(function ($searchQuery) use ($search): void {
                    $searchQuery
                        ->whereHas('officer', fn ($officer) => $officer
                            ->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('responsibility', fn ($responsibility) => $responsibility
                            ->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->latest('id');
        $this->whereAllocationMatchesDepartmentRoles($query, $departmentRoleIds);

        $editingAllocation = null;
        if (isset($filters['edit'])) {
            $editingQuery = OfficerWorkAllocation::query()
                ->with([
                    'responsibility.officerRole',
                    'scopes' => fn ($scope) => $scope
                        ->whereIn('department_id', $departmentIds)
                        ->with(['department', 'requestType']),
                ])
                ->whereKey((int) $filters['edit'])
                ->where('designation', $designation)
                ->whereHas('responsibility', fn ($responsibility) => $responsibility
                    ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW']));
            $this->whereAllocationMatchesDepartmentRoles($editingQuery, $departmentRoleIds);
            $editingAllocation = $editingQuery->firstOrFail();

            $scopeDepartmentIds = $editingAllocation->scopes
                ->pluck('department_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();
            abort_unless(
                $scopeDepartmentIds->count() === 1
                    && $editingAllocation->scopes()->count() === $editingAllocation->scopes->count(),
                403
            );
        }

        $responsibilities = $roleIds->isNotEmpty()
            ? OfficerResponsibilityDefinition::query()
                ->where('is_active', true)
                ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW'])
                ->whereIn('officer_role_id', $roleIds)
                ->with('officerRole')
                ->with(['requestTypes' => fn ($types) => $types
                    ->where('is_active', true)])
                ->orderBy('name')
                ->get()
            : collect();
        $requestTypes = $responsibilities
            ->flatMap(fn (OfficerResponsibilityDefinition $responsibility) => $responsibility->requestTypes)
            ->unique('id')
            ->sortBy('type_name')
            ->values();
        $requestTypeIdsByResponsibility = $responsibilities->mapWithKeys(
            fn (OfficerResponsibilityDefinition $responsibility): array => [
                $responsibility->id => $responsibility->requestTypes
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values(),
            ]
        );

        $departments = Department::query()
            ->whereIn('id', $departmentIds)
            ->where('is_active', true)
            ->with('officerRole')
            ->orderBy('department_name')
            ->get();
        $assignableDepartments = $departments
            ->filter(fn (Department $department): bool => $department->officer_role_id !== null)
            ->values();

        return view('department-hr-work-allocations.index', [
            'designation' => $designation,
            'allocations' => $query->paginate(20)->withQueryString(),
            'departments' => $departments,
            'assignableDepartments' => $assignableDepartments,
            'officers' => $roleIds->isNotEmpty()
                ? User::query()
                    ->whereHas('accountStatus', fn ($status) => $status
                        ->where('value_code', 'ACTIVE')
                        ->where('is_active', true)
                        ->whereHas('category', fn ($category) => $category
                            ->where('category_code', 'ACCOUNT_STATUS')
                            ->where('is_active', true)))
                    ->whereHas('roles', fn ($roles) => $roles
                        ->whereIn('roles.id', $roleIds)
                        ->where('roles.is_active', true))
                    ->with('roles:id,role_name')
                    ->orderBy('name')
                    ->get()
                : collect(),
            'responsibilities' => $responsibilities,
            'requestTypes' => $requestTypes,
            'requestTypeIdsByResponsibility' => $requestTypeIdsByResponsibility,
            'editingAllocation' => $editingAllocation,
            'prefilledResponsibilityId' => $filters['responsibility_id'] ?? null,
            'prefilledRequestTypeIds' => isset($filters['request_type_id'])
                ? [(int) $filters['request_type_id']]
                : [],
            'selectedDepartmentId' => $editingAllocation?->scopes->first()?->department_id
                ?? ($departmentId ?? ($assignableDepartments->count() === 1
                    ? $assignableDepartments->first()->id
                    : null)),
            'departmentRoleIds' => $departmentRoleIds,
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $departmentIds = $this->service->authorizedManagerDepartmentIdsFor($request->user());
        $departmentRoleIds = $this->departmentOfficerRoleIds($departmentIds);
        $assignableDepartmentIds = $departmentRoleIds
            ->filter()
            ->keys()
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $officerRoleId = $departmentRoleIds->get((int) $request->input('department_id'));
        $validated = $request->validate([
            'allocation_id' => ['nullable', 'integer', Rule::exists('officer_work_allocations', 'id')],
            'department_id' => ['required', 'integer', Rule::in($assignableDepartmentIds)],
            'responsibility_id' => [
                'required',
                'integer',
                Rule::exists('officer_responsibility_definitions', 'id')
                    ->where('officer_role_id', $officerRoleId)
                    ->where('is_active', true),
            ],
            'officer_user_id' => ['required', 'integer'],
            'designation' => ['required', 'in:PRIMARY,BACKUP'],
            'request_type_ids' => ['required', 'array', 'min:1'],
            'request_type_ids.*' => [
                'required',
                'integer',
                Rule::exists('request_types', 'id')->where('is_active', true),
            ],
            'effective_start_at' => ['required', 'date'],
            'effective_end_at' => ['nullable', 'date', 'after:effective_start_at'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $validated['scopes'] = collect($validated['request_type_ids'])
            ->map(fn ($requestTypeId): array => [
                'department_id' => (int) $validated['department_id'],
                'request_type_id' => (int) $requestTypeId,
            ])
            ->all();

        if (! empty($validated['allocation_id'])) {
            $allocation = OfficerWorkAllocation::query()
                ->findOrFail((int) $validated['allocation_id']);
            $this->service->replaceAllocation(
                $allocation,
                $validated,
                $request->user(),
                $request->ip()
            );
        } else {
            $this->service->createAllocation(
                $validated,
                $request->user(),
                $request->ip()
            );
        }

        return redirect()
            ->route($this->allocationRoute($validated['designation']))
            ->with('success', $this->systemMessageText('OFFICER_RESPONSIBILITIES_SAVED'));
    }

    public function revoke(
        Request $request,
        OfficerWorkAllocation $allocation
    ): RedirectResponse {
        $this->service->authorizedManagerDepartmentIdsFor($request->user());
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $this->service->revokeAllocation(
            $allocation,
            $validated['reason'],
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route($this->allocationRoute($allocation->designation))
            ->with('success', $this->systemMessageText('OFFICER_RESPONSIBILITIES_SAVED'));
    }

    public function acting(Request $request): View
    {
        $departmentIds = $this->service->authorizedManagerDepartmentIdsFor($request->user());
        $departmentRoleIds = $this->departmentOfficerRoleIds($departmentIds);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'department_id' => ['nullable', 'integer'],
            'request_type_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:ACTIVE,INACTIVE'],
        ]);
        $departmentId = isset($filters['department_id'])
            ? (int) $filters['department_id']
            : null;
        $this->assertDepartmentFilter($departmentId, $departmentIds);

        $assignmentsQuery = OfficerActingWorkAllocation::query()
            ->with([
                'primaryAllocation.officer',
                'primaryAllocation.responsibility',
                'backupAllocation.officer',
                'actingScope.department',
                'actingScope.requestType',
                'status',
                'assignedBy',
            ])
            ->whereHas('primaryAllocation.responsibility', fn ($responsibility) => $responsibility
                ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW']))
            ->whereHas('actingScope', fn ($scope) => $scope
                ->whereIn('department_id', $departmentIds))
            ->when($departmentId !== null, fn ($query) => $query
                ->whereHas('actingScope', fn ($scope) => $scope
                    ->where('department_id', $departmentId)))
            ->when($filters['request_type_id'] ?? null, fn ($query, $requestTypeId) => $query
                ->whereHas('actingScope', fn ($scope) => $scope
                    ->where('request_type_id', $requestTypeId)))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query
                ->whereHas('status', fn ($statusQuery) => $statusQuery
                    ->where('value_code', $status)))
            ->when($filters['search'] ?? null, function ($query, $search): void {
                $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery
                        ->whereHas('primaryAllocation.officer', fn ($officer) => $officer
                            ->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('backupAllocation.officer', fn ($officer) => $officer
                            ->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->latest('id');
        $this->whereActingMatchesDepartmentRoles($assignmentsQuery, $departmentRoleIds);
        $assignments = $assignmentsQuery->paginate(20)->withQueryString();

        $eligibleAllocationsQuery = OfficerWorkAllocation::query()
            ->whereIn('designation', ['PRIMARY', 'BACKUP'])
            ->whereNull('revoked_at')
            ->where('effective_start_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('effective_end_at')
                ->orWhere('effective_end_at', '>', now()))
            ->whereHas('status', fn ($status) => $status
                ->where('value_code', 'ACTIVE')
                ->where('is_active', true))
            ->whereHas('responsibility', fn ($responsibility) => $responsibility
                ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW']))
            ->whereHas('scopes', fn ($scope) => $scope
                ->whereIn('department_id', $departmentIds))
            ->with(['officer', 'responsibility', 'scopes' => fn ($scope) => $scope
                ->whereIn('department_id', $departmentIds)
                ->with(['department', 'requestType'])])
            ->orderBy('id');
        $this->whereAllocationMatchesDepartmentRoles($eligibleAllocationsQuery, $departmentRoleIds);
        $eligibleAllocations = $eligibleAllocationsQuery->get();
        $primaryAllocations = $eligibleAllocations
            ->where('designation', 'PRIMARY')
            ->values();
        $backupAllocations = $eligibleAllocations
            ->where('designation', 'BACKUP')
            ->values();
        $scopes = OfficerWorkAllocationScope::query()
            ->whereIn('department_id', $departmentIds)
            ->whereHas('allocation', function ($allocation) use ($departmentRoleIds): void {
                $allocation->where('designation', 'PRIMARY')
                    ->whereNull('revoked_at')
                    ->where('effective_start_at', '<=', now())
                    ->where(fn ($query) => $query->whereNull('effective_end_at')
                        ->orWhere('effective_end_at', '>', now()))
                    ->whereHas('status', fn ($status) => $status
                        ->where('value_code', 'ACTIVE')
                        ->where('is_active', true));
                $this->whereAllocationMatchesDepartmentRoles($allocation, $departmentRoleIds);
            })
            ->with(['department', 'requestType', 'allocation.officer', 'allocation.responsibility'])
            ->orderBy('department_id')
            ->get();
        $requestTypes = $scopes->pluck('requestType')
            ->filter()
            ->unique('id')
            ->sortBy('type_name')
            ->values();

        return view('department-hr-work-allocations.acting', [
            'assignments' => $assignments,
            'departments' => Department::query()
                ->whereIn('id', $departmentIds)
                ->where('is_active', true)
                ->with('officerRole')
                ->orderBy('department_name')
                ->get(),
            'requestTypes' => $requestTypes,
            'primaryAllocations' => $primaryAllocations,
            'backupAllocations' => $backupAllocations,
            'scopes' => $scopes,
        ]);
    }

    public function saveActing(Request $request): RedirectResponse
    {
        $this->service->authorizedManagerDepartmentIdsFor($request->user());
        $validated = $request->validate([
            'primary_allocation_id' => [
                'required',
                'integer',
                Rule::exists('officer_work_allocations', 'id'),
            ],
            'backup_allocation_id' => [
                'required',
                'integer',
                Rule::exists('officer_work_allocations', 'id'),
            ],
            'acting_scope_id' => [
                'required',
                'integer',
                Rule::exists('officer_work_allocation_scopes', 'id'),
            ],
            'effective_start_at' => ['required', 'date'],
            'effective_end_at' => ['required', 'date', 'after:effective_start_at'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $this->service->createActingAllocation(
            $validated,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('department-hr-work-allocations.acting')
            ->with('success', $this->systemMessageText('OFFICER_ACTING_ASSIGNMENT_CREATED'));
    }

    public function revokeActing(
        Request $request,
        OfficerActingWorkAllocation $acting
    ): RedirectResponse {
        $this->service->authorizedManagerDepartmentIdsFor($request->user());
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $this->service->revokeActingAllocation(
            $acting,
            $validated['reason'],
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('department-hr-work-allocations.acting')
            ->with('success', $this->systemMessageText('OFFICER_ACTING_ASSIGNMENT_REVOKED'));
    }

    public function history(Request $request): View
    {
        $departmentIds = $this->service->authorizedManagerDepartmentIdsFor($request->user());
        $departmentRoleIds = $this->departmentOfficerRoleIds($departmentIds);
        $filters = $request->validate(['department_id' => ['nullable', 'integer']]);
        $departmentId = isset($filters['department_id'])
            ? (int) $filters['department_id']
            : null;
        $this->assertDepartmentFilter($departmentId, $departmentIds);
        $historyDepartmentIds = $departmentId === null
            ? $departmentIds
            : [$departmentId];

        $historyRoleIds = $departmentRoleIds->only($historyDepartmentIds);
        $allocationHistoryQuery = OfficerWorkAllocationHistory::query()
            ->with([
                'allocation.officer',
                'allocation.responsibility',
                'allocation.scopes' => fn ($scope) => $scope
                    ->whereIn('department_id', $historyDepartmentIds)
                    ->with(['department', 'requestType']),
                'performedBy',
            ])
            ->whereHas('allocation', function ($allocation) use ($historyDepartmentIds, $historyRoleIds): void {
                $allocation->whereHas('responsibility', fn ($responsibility) => $responsibility
                    ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW']))
                    ->whereHas('scopes', fn ($scope) => $scope
                        ->whereIn('department_id', $historyDepartmentIds));
                $this->whereAllocationMatchesDepartmentRoles($allocation, $historyRoleIds);
            })
            ->latest('created_at');
        $allocationHistory = $allocationHistoryQuery
            ->paginate(20, ['*'], 'allocation_history_page')
            ->withQueryString();
        $snapshots = $allocationHistory->getCollection()
            ->flatMap(fn (OfficerWorkAllocationHistory $event) => $event->scope_snapshot ?? []);
        $snapshotDepartmentIds = $snapshots->pluck('department_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->intersect($historyDepartmentIds)
            ->values();
        $snapshotRequestTypeIds = $snapshots->pluck('request_type_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();
        $departmentNames = Department::query()
            ->whereIn('id', $snapshotDepartmentIds)
            ->pluck('department_name', 'id');
        $requestTypeNames = RequestType::query()
            ->whereIn('id', $snapshotRequestTypeIds)
            ->pluck('type_name', 'id');

        $actingIdsQuery = OfficerActingWorkAllocation::query()
            ->select('officer_acting_work_allocations.id')
            ->whereHas('primaryAllocation.responsibility', fn ($responsibility) => $responsibility
                ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW']))
            ->whereHas('actingScope', fn ($scope) => $scope
                ->whereIn('department_id', $historyDepartmentIds));
        $this->whereActingMatchesDepartmentRoles($actingIdsQuery, $historyRoleIds);
        $actingHistory = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->where('audit_logs.target_type', OfficerActingWorkAllocation::class)
            ->whereIn('audit_logs.target_id', $actingIdsQuery)
            ->whereIn('audit_logs.action', [
                'OFFICER_ACTING_WORK_ALLOCATION_CREATED',
                'OFFICER_ACTING_WORK_ALLOCATION_REVOKED',
            ])
            ->orderByDesc('audit_logs.created_at')
            ->paginate(20, [
                'audit_logs.action',
                'audit_logs.description',
                'audit_logs.target_id',
                'audit_logs.created_at',
                'users.name as actor_name',
            ], 'acting_history_page')
            ->withQueryString();

        return view('department-hr-work-allocations.history', [
            'allocationHistory' => $allocationHistory,
            'actingHistory' => $actingHistory,
            'authorizedDepartmentIds' => $historyDepartmentIds,
            'departmentNames' => $departmentNames,
            'requestTypeNames' => $requestTypeNames,
            'departments' => Department::query()
                ->whereIn('id', $departmentIds)
                ->where('is_active', true)
                ->with('officerRole')
                ->orderBy('department_name')
                ->get(),
            'departmentId' => $departmentId,
        ]);
    }

    private function assertDepartmentFilter(?int $departmentId, array $authorizedDepartmentIds): void
    {
        abort_unless(
            $departmentId === null || in_array($departmentId, $authorizedDepartmentIds, true),
            403
        );
    }

    private function departmentOfficerRoleIds(array $departmentIds): \Illuminate\Support\Collection
    {
        return Department::query()
            ->whereIn('id', $departmentIds)
            ->where('is_active', true)
            ->pluck('officer_role_id', 'id')
            ->map(static fn ($roleId) => $roleId === null ? null : (int) $roleId);
    }

    private function whereAllocationMatchesDepartmentRoles(
        Builder $query,
        \Illuminate\Support\Collection $departmentRoleIds
    ): void {
        $configuredDepartmentRoleIds = $departmentRoleIds
            ->filter(fn ($roleId): bool => $roleId !== null);
        if ($configuredDepartmentRoleIds->isEmpty()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $matches) use ($configuredDepartmentRoleIds): void {
            foreach ($configuredDepartmentRoleIds as $departmentId => $roleId) {
                $matches->orWhere(function (Builder $pair) use ($departmentId, $roleId): void {
                    $pair->whereHas('scopes', fn (Builder $scope) => $scope
                        ->where('department_id', (int) $departmentId))
                        ->whereHas('responsibility', fn (Builder $responsibility) => $responsibility
                            ->where('officer_role_id', (int) $roleId));
                });
            }
        });
    }

    private function whereActingMatchesDepartmentRoles(
        Builder $query,
        \Illuminate\Support\Collection $departmentRoleIds
    ): void {
        $configuredDepartmentRoleIds = $departmentRoleIds
            ->filter(fn ($roleId): bool => $roleId !== null);
        if ($configuredDepartmentRoleIds->isEmpty()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $matches) use ($configuredDepartmentRoleIds): void {
            foreach ($configuredDepartmentRoleIds as $departmentId => $roleId) {
                $matches->orWhere(function (Builder $pair) use ($departmentId, $roleId): void {
                    $pair->whereHas('actingScope', fn (Builder $scope) => $scope
                        ->where('department_id', (int) $departmentId))
                        ->whereHas('primaryAllocation.responsibility', fn (Builder $responsibility) => $responsibility
                            ->where('officer_role_id', (int) $roleId));
                });
            }
        });
    }

    private function allocationRoute(string $designation): string
    {
        return $designation === 'BACKUP'
            ? 'department-hr-work-allocations.backups'
            : 'department-hr-work-allocations.primary';
    }
}
