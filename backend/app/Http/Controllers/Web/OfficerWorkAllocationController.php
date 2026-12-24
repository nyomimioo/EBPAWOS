<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\OfficerActingWorkAllocation;
use App\Models\OfficerResponsibilityDefinition;
use App\Models\OfficerWorkAllocation;
use App\Models\OfficerWorkAllocationScope;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Services\OfficerWorkAllocationService;
use App\Services\WorkflowExecutionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OfficerWorkAllocationController extends Controller
{
    public function __construct(
        private readonly OfficerWorkAllocationService $service,
        private readonly WorkflowExecutionService $workflowExecution
    ) {}

    public function responsibilities(Request $request): View
    {
        $this->authorizeAdministrator($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'officer_role_id' => ['nullable', 'integer'],
            'request_type_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:ACTIVE,INACTIVE'],
        ]);
        $editingResponsibility = $request->filled('edit')
            ? OfficerResponsibilityDefinition::query()
                ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW'])
                ->with('requestTypes')
                ->findOrFail((int) $request->integer('edit'))
            : null;

        $responsibilityHistory = $editingResponsibility
            ? DB::table('audit_logs')
                ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
                ->where('audit_logs.target_type', OfficerResponsibilityDefinition::class)
                ->where('audit_logs.target_id', $editingResponsibility->id)
                ->orderByDesc('audit_logs.created_at')
                ->limit(50)
                ->get([
                    'audit_logs.action',
                    'audit_logs.description',
                    'audit_logs.created_at',
                    'users.name as actor_name',
                ])
            : collect();

        $responsibilitiesQuery = OfficerResponsibilityDefinition::query()
            ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW'])
            ->with(['officerRole', 'requestTypes'])
            ->when($filters['search'] ?? null, fn ($query, $search) => $query
                ->where(function ($query) use ($search): void {
                    $query->where('code', 'like', '%'.$search.'%')
                        ->orWhere('name', 'like', '%'.$search.'%');
                }))
            ->when($filters['officer_role_id'] ?? null, fn ($query, $roleId) => $query
                ->where('officer_role_id', $roleId))
            ->when($filters['request_type_id'] ?? null, fn ($query, $requestTypeId) => $query
                ->whereHas('requestTypes', fn ($requestTypes) => $requestTypes
                    ->whereKey($requestTypeId)))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query
                ->where('is_active', $status === 'ACTIVE'))
            ->orderBy('name');

        return view('officer-work-allocations.responsibilities', [
            'responsibilities' => $responsibilitiesQuery->paginate(25)->withQueryString(),
            'roles' => Role::query()
                ->where('is_active', true)
                ->whereIn('role_name', ['HR Officer', 'Finance Officer', 'IT Officer'])
                ->orderBy('role_name')
                ->get(),
            'requestTypes' => RequestType::query()
                ->where('is_active', true)
                ->orderBy('type_name')
                ->get(),
            'editingResponsibility' => $editingResponsibility,
            'responsibilityHistory' => $responsibilityHistory,
            'newResponsibilityDefaults' => [],
        ]);
    }

    public function saveResponsibility(Request $request): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        $validated = $request->validate([
            'id' => ['nullable', 'integer'],
            'code' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:150'],
            'officer_role_id' => ['required', 'integer'],
            'request_type_ids' => ['required', 'array', 'min:1'],
            'request_type_ids.*' => [
                'integer',
                Rule::exists('request_types', 'id')->where('is_active', true),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $validated['is_active'] = $request->boolean('is_active');
        $this->service->saveResponsibility($validated, $request->user(), $request->ip());

        return redirect()
            ->route('officer-work-allocations.responsibilities')
            ->with('success', 'Officer responsibility saved.');
    }

    public function allocations(Request $request): View
    {
        $this->authorizeAdministrator($request);

        $query = OfficerWorkAllocation::query()
            ->with([
                'responsibility.officerRole',
                'responsibility.requestTypes',
                'officerRole',
                'officer',
                'scopes.department',
                'scopes.requestType',
                'status',
                'histories',
            ]);
        $query->whereHas('responsibility', fn ($responsibility) => $responsibility
            ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW']));

        if ($request->filled('officer_role_id')) {
            $query->where('officer_role_id', (int) $request->integer('officer_role_id'));
        }
        if ($request->filled('officer_user_id')) {
            $query->where('officer_user_id', (int) $request->integer('officer_user_id'));
        }
        if ($request->filled('designation')) {
            $query->where('designation', strtoupper((string) $request->query('designation')));
        }
        if ($request->filled('responsibility_id')) {
            $query->where('responsibility_id', $request->integer('responsibility_id'));
        }
        if ($request->filled('department_id')) {
            $query->whereHas('scopes', fn ($scope) => $scope
                ->where('department_id', $request->integer('department_id')));
        }
        if ($request->filled('request_type_id')) {
            $query->whereHas('scopes', fn ($scope) => $scope
                ->where('request_type_id', $request->integer('request_type_id')));
        }
        if ($request->filled('status')) {
            $query->whereHas('status', fn ($status) => $status
                ->where('value_code', strtoupper((string) $request->query('status'))));
        }

        $editingAllocation = $request->filled('edit')
            ? OfficerWorkAllocation::query()
                ->with(['scopes', 'responsibility.officerRole', 'histories'])
                ->whereHas('responsibility', fn ($responsibility) => $responsibility
                    ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW']))
                ->findOrFail((int) $request->integer('edit'))
            : null;

        return view('officer-work-allocations.allocations', [
            'allocations' => $query->latest()->paginate(25)->withQueryString(),
            'roles' => Role::query()
                ->where('is_active', true)
                ->whereIn('role_name', ['HR Officer', 'Finance Officer', 'IT Officer'])
                ->orderBy('role_name')
                ->get(),
            'officers' => User::query()
                ->whereHas('accountStatus', fn ($status) => $status
                    ->where('value_code', 'ACTIVE')
                    ->where('is_active', true))
                ->whereHas('roles', fn ($query) => $query
                    ->whereIn('roles.role_name', ['Finance Officer', 'IT Officer'])
                    ->where('roles.is_active', true))
                ->orderBy('name')
                ->get(),
            'filterOfficers' => User::query()
                ->whereHas('accountStatus', fn ($status) => $status
                    ->where('value_code', 'ACTIVE')
                    ->where('is_active', true))
                ->whereHas('roles', fn ($query) => $query
                    ->whereIn('roles.role_name', ['HR Officer', 'Finance Officer', 'IT Officer'])
                    ->where('roles.is_active', true))
                ->orderBy('name')
                ->get(),
            'responsibilities' => OfficerResponsibilityDefinition::query()
                ->where('is_active', true)
                ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW'])
                ->whereHas('officerRole', fn ($role) => $role
                    ->whereIn('role_name', ['Finance Officer', 'IT Officer']))
                ->orderBy('name')
                ->get(),
            'filterResponsibilities' => OfficerResponsibilityDefinition::query()
                ->where('is_active', true)
                ->whereNotIn('code', ['EMPLOYEE_REGISTRATION', 'EMPLOYEE_REGISTRATION_REVIEW'])
                ->orderBy('name')
                ->get(),
            'departments' => Department::query()->where('is_active', true)->orderBy('department_name')->get(),
            'requestTypes' => RequestType::query()->where('is_active', true)->orderBy('type_name')->get(),
            'editingAllocation' => $editingAllocation,
        ]);
    }

    public function saveAllocation(Request $request): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        $validated = $request->validate([
            'allocation_id' => [
                'nullable',
                'integer',
                Rule::exists('officer_work_allocations', 'id'),
            ],
            'responsibility_id' => ['required', 'integer'],
            'officer_user_id' => ['required', 'integer'],
            'designation' => ['required', 'in:PRIMARY,BACKUP'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*.department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ],
            'scopes.*.request_type_id' => [
                'required',
                'integer',
                Rule::exists('request_types', 'id')->where('is_active', true),
            ],
            'effective_start_at' => ['required', 'date'],
            'effective_end_at' => ['nullable', 'date', 'after:effective_start_at'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        if (! empty($validated['allocation_id'])) {
            $allocation = $this->service->replaceAllocation(
                OfficerWorkAllocation::query()->findOrFail((int) $validated['allocation_id']),
                $validated,
                $request->user(),
                $request->ip()
            );
        } else {
            $allocation = $this->service->createAllocation($validated, $request->user(), $request->ip());
        }

        return redirect()
            ->route('officer-work-allocations.allocations')
            ->with('success', 'Officer work allocation saved.');
    }

    public function revokeAllocation(Request $request, OfficerWorkAllocation $allocation): RedirectResponse
    {
        $this->authorizeAdministrator($request);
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
            ->route('officer-work-allocations.allocations')
            ->with('success', 'Officer work allocation revoked.');
    }

    public function acting(Request $request): View
    {
        $this->authorizeAdministrator($request);
        $filters = $request->validate([
            'acting_search' => ['nullable', 'string', 'max:150'],
            'acting_status' => ['nullable', 'in:ACTIVE,INACTIVE'],
            'acting_department_id' => ['nullable', 'integer'],
            'acting_request_type_id' => ['nullable', 'integer'],
        ]);
        $assignmentsQuery = OfficerActingWorkAllocation::query()
            ->with([
                'primaryAllocation.officer',
                'primaryAllocation.responsibility.officerRole',
                'backupAllocation.officer',
                'actingScope.department',
                'actingScope.requestType',
                'status',
            ])
            ->when($filters['acting_search'] ?? null, fn ($query, $search) => $query
                ->where(function ($query) use ($search): void {
                    $query->whereHas('primaryAllocation.officer', fn ($officer) => $officer
                        ->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('backupAllocation.officer', fn ($officer) => $officer
                            ->where('name', 'like', '%'.$search.'%'));
                }))
            ->when($filters['acting_status'] ?? null, fn ($query, $status) => $query
                ->whereHas('status', fn ($statusQuery) => $statusQuery
                    ->where('value_code', $status)))
            ->when($filters['acting_department_id'] ?? null, fn ($query, $departmentId) => $query
                ->whereHas('actingScope', fn ($scope) => $scope
                    ->where('department_id', $departmentId)))
            ->when($filters['acting_request_type_id'] ?? null, fn ($query, $requestTypeId) => $query
                ->whereHas('actingScope', fn ($scope) => $scope
                    ->where('request_type_id', $requestTypeId)))
            ->latest();

        return view('officer-work-allocations.acting', [
            'assignments' => $assignmentsQuery->paginate(25)->withQueryString(),
            'primaryAllocations' => OfficerWorkAllocation::query()
                ->where('designation', 'PRIMARY')
                ->whereHas('responsibility.officerRole', fn ($role) => $role
                    ->whereIn('role_name', ['Finance Officer', 'IT Officer']))
                ->with(['officer', 'scopes.department', 'scopes.requestType'])
                ->whereHas('status', fn ($status) => $status
                    ->where('value_code', 'ACTIVE')
                    ->where('is_active', true))
                ->whereNull('revoked_at')
                ->where(function ($query): void {
                    $query->whereNull('effective_end_at')
                        ->orWhere('effective_end_at', '>', now());
                })
                ->orderByDesc('id')
                ->get(),
            'backupAllocations' => OfficerWorkAllocation::query()
                ->where('designation', 'BACKUP')
                ->whereHas('responsibility.officerRole', fn ($role) => $role
                    ->whereIn('role_name', ['Finance Officer', 'IT Officer']))
                ->with(['officer', 'scopes.department', 'scopes.requestType'])
                ->whereHas('status', fn ($status) => $status
                    ->where('value_code', 'ACTIVE')
                    ->where('is_active', true))
                ->whereNull('revoked_at')
                ->where(function ($query): void {
                    $query->whereNull('effective_end_at')
                        ->orWhere('effective_end_at', '>', now());
                })
                ->orderByDesc('id')
                ->get(),
            'scopes' => OfficerWorkAllocationScope::query()
                ->whereHas('allocation', fn ($allocation) => $allocation
                    ->where('designation', 'PRIMARY')
                    ->whereHas('responsibility.officerRole', fn ($role) => $role
                        ->whereIn('role_name', ['Finance Officer', 'IT Officer'])))
                ->with(['department', 'requestType', 'allocation.officer'])
                ->orderBy('department_id')
                ->get(),
            'departments' => Department::query()->where('is_active', true)->orderBy('department_name')->get(),
            'requestTypes' => RequestType::query()->where('is_active', true)->orderBy('type_name')->get(),
            'auditHistory' => DB::table('audit_logs')
                ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
                ->where('audit_logs.target_type', OfficerActingWorkAllocation::class)
                ->orderByDesc('audit_logs.created_at')
                ->paginate(25, [
                    'audit_logs.action',
                    'audit_logs.description',
                    'audit_logs.target_id',
                    'audit_logs.created_at',
                    'users.name as actor_name',
                ]),
        ]);
    }

    public function saveActing(Request $request): RedirectResponse
    {
        $this->authorizeAdministrator($request);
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
        $this->service->createActingAllocation($validated, $request->user(), $request->ip());

        return redirect()
            ->route('officer-work-allocations.acting')
            ->with('success', 'Formal Acting assignment created.');
    }

    public function revokeActing(Request $request, OfficerActingWorkAllocation $acting): RedirectResponse
    {
        $this->authorizeAdministrator($request);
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
            ->route('officer-work-allocations.acting')
            ->with('success', 'Formal Acting assignment revoked.');
    }

    public function pendingOfficerTasks(Request $request): View
    {
        $this->authorizeAdministrator($request);
        $openStatuses = ['PENDING', 'IN_PROGRESS'];

        $tasks = Task::query()
            ->with([
                'request.requestType',
                'request.department',
                'workflowStep.assignedRole',
                'workflowStep.eligibilityRole',
                'assignee',
                'assignmentHistories.newAssignee',
                'assignmentHistories.previousAssignee',
                'assignmentHistories.reassignedBy',
            ])
            ->whereHas('status', fn ($status) => $status
                ->whereIn('value_code', $openStatuses))
            ->whereHas('workflowStep', fn ($step) => $step
                ->whereNotNull('officer_responsibility_id'))
            ->whereHas('workflowInstance', function ($instance): void {
                $instance
                    ->whereHas('status', fn ($status) => $status
                        ->where('value_code', 'IN_PROGRESS'))
                    ->whereColumn('workflow_instances.current_step_id', 'tasks.workflow_step_id')
                    ->whereColumn('workflow_instances.request_id', 'tasks.request_id')
                    ->whereColumn(
                        'workflow_instances.workflow_version_id',
                        'tasks.workflow_version_id'
                    )
                    ->where(function ($route): void {
                        $route
                            ->whereNull('workflow_instances.approval_route_id')
                            ->orWhereExists(function ($routeStep): void {
                                $routeStep
                                    ->selectRaw('1')
                                    ->from('workflow_steps as route_steps')
                                    ->whereColumn('route_steps.id', 'tasks.workflow_step_id')
                                    ->whereColumn(
                                        'route_steps.approval_route_id',
                                        'workflow_instances.approval_route_id'
                                    );
                            });
                    });
            })
            ->latest('tasks.created_at')
            ->paginate(25)
            ->withQueryString();

        return view('officer-work-allocations.pending-tasks', compact('tasks'));
    }

    public function reassignOfficerTask(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $this->workflowExecution->reassignPendingOfficerTask(
            (int) $task->id,
            $validated['reason'],
            $request->user(),
            $request
        );

        return redirect()
            ->route('officer-work-allocations.tasks')
            ->with('success', 'Task assignment updated with the current authorized Officer.');
    }

    private function authorizeAdministrator(Request $request): void
    {
        abort_unless(
            $request->user()
                && $request->user()->hasSelectedRole('System Administrator')
            && $request->user()->hasPermission('officer-work-allocations.manage-non-hr'),
            403
        );
    }
}
