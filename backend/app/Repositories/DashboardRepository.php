<?php

namespace App\Repositories;

use App\Contracts\DashboardRepositoryInterface;
use App\Filters\RequestFilter;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DepartmentManagerAssignment;
use App\Models\LookupValue;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowInstanceHistory;
use App\Models\WorkflowVersion;
use App\Services\DataAccessScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DashboardRepository extends BaseRepository implements DashboardRepositoryInterface
{
    private const OPERATIONAL_DASHBOARD_KEYS = [
        'department_manager',
        'hr',
        'finance',
        'it',
        'final_approver',
    ];

    private const PENDING_REQUEST_STATUSES = [
        'SUBMITTED',
        'PENDING_DEPARTMENT_REVIEW',
        'PENDING_SPECIALIST_REVIEW',
        'PENDING_FINAL_APPROVAL',
    ];

    public function __construct(
        private readonly DataAccessScopeService $dataAccessScope
    ) {
        parent::__construct(new User);
    }

    public function getDashboardData(
        User $actor,
        Role $selectedRole,
        array $filters = []
    ): array {
        $roleName = $selectedRole->role_name;
        $dashboardKey = match ($roleName) {
            'System Administrator' => 'administrator',
            'Employee/Requester' => 'employee',
            'Department Manager' => 'department_manager',
            'HR Officer' => 'hr',
            'Finance Officer' => 'finance',
            'IT Officer' => 'it',
            'Final Approver' => 'final_approver',
            default => 'restricted',
        };
        if ($dashboardKey === 'restricted') {
            return [
                'dashboard' => [
                    'key' => 'restricted',
                    'title' => 'Role Overview',
                    'description' => 'No dashboard is available for this selected role.',
                    'activityTitle' => 'Recent activity',
                ],
                'cards' => [],
                'statusBreakdown' => [],
                'requestTypeBreakdown' => [],
                'monthlyTrend' => [],
                'recentRequests' => collect(),
                'recentTasks' => collect(),
                'recentActivities' => collect(),
                'notifications' => collect(),
                'workflowSummary' => [],
                'managerAssignmentSummary' => [],
                'systemActivity' => [],
                'actingAssignments' => collect(),
                'filters' => $filters,
                'filterOptions' => [
                    'departments' => collect(),
                    'requestTypes' => collect(),
                    'statuses' => collect(),
                    'showDepartment' => false,
                ],
                'showRequestData' => false,
                'showTaskData' => false,
                'showNotifications' => false,
                'showActingAssignments' => false,
                'showSystemData' => false,
                'showOnboarding' => false,
            ];
        }

        $requests = $this->filteredRequests($actor, $selectedRole, $filters);
        $statusBreakdown = $this->statusBreakdown($requests);
        $statusTotals = collect($statusBreakdown)
            ->pluck('total', 'code')
            ->all();
        $requestTypeBreakdown = $this->requestTypeBreakdown($requests);
        $monthlyTrend = $this->monthlyTrend($requests, $filters);
        $recentRequests = $this->recentRequests($requests);
        $showTaskData = in_array($dashboardKey, self::OPERATIONAL_DASHBOARD_KEYS, true);
        $pendingTasks = $showTaskData
            ? $this->pendingTasks($actor, $selectedRole, $filters)
            : Task::query()->whereRaw('1 = 0');
        $completedTasks = $showTaskData
            ? $this->completedTaskCount($actor, $selectedRole, $filters)
            : 0;

        $employeeQuery = $this->filteredEmployees(
            $actor,
            $selectedRole,
            $filters
        );
        $activeAccountStatusId = $this->lookupId('ACCOUNT_STATUS', 'ACTIVE');
        $employeeTotal = (clone $employeeQuery)
            ->whereNotNull('users.employee_number')
            ->distinct()
            ->count('users.id');
        $activeEmployeeTotal = $activeAccountStatusId
            ? (clone $employeeQuery)
                ->whereNotNull('users.employee_number')
                ->where('users.account_status_id', $activeAccountStatusId)
                ->distinct()
                ->count('users.id')
            : 0;
        $departmentTotal = $this->filteredDepartments(
            $actor,
            $selectedRole,
            $filters
        )->count();
        $workflowSummary = $dashboardKey === 'administrator'
            ? $this->workflowSummary()
            : [];
        $managerAssignmentSummary = $dashboardKey === 'administrator'
            ? $this->managerAssignmentSummary($filters)
            : [];
        $systemActivity = $dashboardKey === 'administrator'
            ? $this->systemActivity($filters, $requests)
            : [];
        $recentActivities = $dashboardKey === 'administrator'
            ? $systemActivity['recent']
            : $this->recentActivities(
                $actor,
                $selectedRole,
                $filters,
                $dashboardKey
            );
        $recentTasks = $showTaskData
            ? $this->recentTasks($pendingTasks)
            : collect();
        $notifications = $dashboardKey === 'employee'
            ? $this->recentNotifications($actor)
            : collect();
        $actingAssignments = $dashboardKey === 'department_manager'
            ? $this->actingManagerAssignments($actor)
            : collect();

        $pendingRequestTotal = $this->countStatuses(
            $statusTotals,
            self::PENDING_REQUEST_STATUSES
        );

        $cards = match ($dashboardKey) {
            'administrator' => [
                $this->card('Total employees', $employeeTotal, 'Employee accounts in the organization'),
                $this->card('Active employees', $activeEmployeeTotal, 'Accounts currently active'),
                $this->card('Inactive employees', max(0, $employeeTotal - $activeEmployeeTotal), 'Accounts not currently active'),
                $this->card('Departments', $departmentTotal, 'Organization units'),
                $this->card('Active workflows', $workflowSummary['active_workflows'], 'Active with a published version'),
            ],
            'employee' => [
                $this->card('My requests', array_sum($statusTotals), 'Requests submitted by you'),
                $this->card('Draft requests', $statusTotals['DRAFT'] ?? 0, 'Not yet submitted'),
                $this->card('Pending requests', $pendingRequestTotal, 'Awaiting processing'),
                $this->card('Approved requests', $statusTotals['APPROVED'] ?? 0, 'Completed successfully'),
                $this->card('Rejected requests', $statusTotals['REJECTED'] ?? 0, 'Requests not approved'),
            ],
            'department_manager' => [
                $this->card('Department employees', $employeeTotal, 'Employees in your authorized department scope'),
                $this->card('Awaiting my approval', $pendingTasks->count(), 'Current eligible approval tasks'),
                $this->card('Approved requests', $statusTotals['APPROVED'] ?? 0, 'In your authorized departments'),
                $this->card('Rejected requests', $statusTotals['REJECTED'] ?? 0, 'In your authorized departments'),
            ],
            'hr', 'finance', 'it' => [
                $this->card('Pending tasks', $pendingTasks->count(), 'Current tasks in your responsibility scope'),
                $this->card('Assigned to me', (clone $pendingTasks)->where('tasks.assigned_to', $actor->id)->count(), 'Open tasks assigned to your account'),
                $this->card('Completed by me', $completedTasks, 'Actions recorded under your selected role'),
                $this->card('Pending requests', $pendingRequestTotal, 'Requests in your responsibility scope'),
            ],
            'final_approver' => [
                $this->card('Awaiting final approval', $pendingTasks->count(), 'Current final-approval tasks assigned to you'),
                $this->card('Approved requests', $statusTotals['APPROVED'] ?? 0, 'Final requests in your scope'),
                $this->card('Rejected requests', $statusTotals['REJECTED'] ?? 0, 'Final requests in your scope'),
                $this->card('Completed by me', $completedTasks, 'Final actions recorded under your selected role'),
            ],
            default => [],
        };

        return [
            'dashboard' => [
                'key' => $dashboardKey,
                'title' => match ($dashboardKey) {
                    'administrator' => 'System Administration',
                    'employee' => 'My Requests',
                    'department_manager' => 'Department Overview',
                    'hr' => 'HR Operations',
                    'finance' => 'Finance Operations',
                    'it' => 'IT Operations',
                    'final_approver' => 'Final Approval',
                    default => 'Role Overview',
                },
                'description' => match ($dashboardKey) {
                    'administrator' => 'System-wide administration, workflow health, and audit activity.',
                    'employee' => 'Track your requests, notifications, and request history.',
                    'department_manager' => 'Department activity and approval work within your current authority.',
                    'hr' => 'HR requests and tasks within your assigned responsibility.',
                    'finance' => 'Finance requests and tasks within your assigned responsibility.',
                    'it' => 'IT requests and tasks within your assigned responsibility.',
                    'final_approver' => 'Final approval tasks and outcomes assigned to you.',
                    default => 'Data is limited to the currently selected active role.',
                },
                'activityTitle' => match ($dashboardKey) {
                    'administrator' => 'Recent audit activity',
                    'employee' => 'Recent request activity',
                    'department_manager' => 'Recent department activity',
                    'hr' => 'Recent HR activity',
                    'finance' => 'Recent finance activity',
                    'it' => 'Recent IT activity',
                    'final_approver' => 'Recent final approval activity',
                    default => 'Recent activity',
                },
            ],
            'cards' => $cards,
            'statusBreakdown' => $statusBreakdown,
            'requestTypeBreakdown' => $requestTypeBreakdown,
            'monthlyTrend' => $monthlyTrend,
            'recentRequests' => $recentRequests,
            'recentTasks' => $recentTasks,
            'recentActivities' => $recentActivities,
            'notifications' => $notifications,
            'workflowSummary' => $workflowSummary,
            'managerAssignmentSummary' => $managerAssignmentSummary,
            'systemActivity' => $systemActivity,
            'actingAssignments' => $actingAssignments,
            'filters' => $filters,
            'filterOptions' => $this->filterOptions($actor, $selectedRole),
            'showRequestData' => $dashboardKey !== 'administrator' && $dashboardKey !== 'restricted',
            'showTaskData' => $showTaskData,
            'showNotifications' => $dashboardKey === 'employee',
            'showActingAssignments' => $dashboardKey === 'department_manager',
            'showSystemData' => $dashboardKey === 'administrator',
            'showOnboarding' => $dashboardKey === 'hr',
        ];
    }

    public function getOverviewMetrics(User $actor, Role $selectedRole): array
    {
        $employeeQuery = $this->dataAccessScope
            ->employees($actor, $selectedRole)
            ->whereNotNull('users.employee_number');

        $activeStatusId = LookupValue::query()
            ->whereHas('category', fn ($query) => $query->where('category_code', 'ACCOUNT_STATUS'))
            ->where('value_code', 'ACTIVE')
            ->value('id');

        $activeEmployees = $activeStatusId
            ? (clone $employeeQuery)->where('account_status_id', $activeStatusId)->distinct()->count('users.id')
            : 0;

        $pendingStatusIds = LookupValue::query()
            ->whereHas('category', fn ($query) => $query->where('category_code', 'REQUEST_STATUS'))
            ->whereIn('value_code', self::PENDING_REQUEST_STATUSES)
            ->pluck('id');

        return [
            'total_employees' => (clone $employeeQuery)->distinct()->count('users.id'),
            'active_employees' => $activeEmployees,
            'total_departments' => $this->dataAccessScope
                ->departments($actor, $selectedRole)
                ->count(),
            'active_workflows' => $this->dataAccessScope
                ->isSystemAdministrator($selectedRole)
                ? Workflow::query()
                    ->whereHas('status', fn ($query) => $query->where('value_code', 'ACTIVE')
                        ->whereHas('category', fn ($category) => $category->where('category_code', 'WORKFLOW_STATUS')))
                    ->whereHas('versions', fn ($query) => $query->whereHas('status', fn ($status) => $status
                        ->where('value_code', 'PUBLISHED')
                        ->whereHas('category', fn ($category) => $category->where('category_code', 'WORKFLOW_VERSION_STATUS'))))
                    ->count()
                : 0,
            'pending_requests' => $this->dataAccessScope
                ->requests($actor, $selectedRole)
                ->whereIn('status_id', $pendingStatusIds)
                ->count(),
        ];
    }

    public function getRecentActivities(
        User $actor,
        Role $selectedRole,
        int $limit = 8
    ): Collection {
        $safeLimit = max(1, min($limit, 20));

        return $this->dataAccessScope
            ->activities($actor, $selectedRole)
            ->with('performer:id,name')
            ->orderByDesc('workflow_instance_histories.created_at')
            ->orderByDesc('workflow_instance_histories.id')
            ->limit($safeLimit)
            ->get()
            ->map(fn (WorkflowInstanceHistory $history) => (object) [
                'id' => $history->id,
                'event_type' => $history->event_type,
                'description' => $history->description,
                'created_at' => $history->created_at,
                'performed_by_name' => $history->performer?->name,
            ]);
    }

    private function filteredRequests(
        User $actor,
        Role $selectedRole,
        array $filters
    ): Builder {
        $query = $this->dataAccessScope->requests($actor, $selectedRole);

        $this->applyRequestFilters($query, $filters);

        return $query;
    }

    private function filteredEmployees(
        User $actor,
        Role $selectedRole,
        array $filters
    ): Builder {
        return $this->dataAccessScope
            ->employees($actor, $selectedRole)
            ->when(
                ! empty($filters['department_id']),
                fn (Builder $query) => $query->where(
                    'users.department_id',
                    (int) $filters['department_id']
                )
            );
    }

    private function filteredDepartments(
        User $actor,
        Role $selectedRole,
        array $filters
    ): Builder {
        return $this->dataAccessScope
            ->departments($actor, $selectedRole)
            ->when(
                ! empty($filters['department_id']),
                fn (Builder $query) => $query->where(
                    'departments.id',
                    (int) $filters['department_id']
                )
            );
    }

    private function applyRequestFilters(Builder $query, array $filters): void
    {
        (new RequestFilter)->filter($query, $filters);
    }

    private function statusBreakdown(Builder $requests): array
    {
        return (clone $requests)
            ->select('status_id')
            ->selectRaw('COUNT(*) as total')
            ->with('status:id,label,value_code')
            ->groupBy('status_id')
            ->get()
            ->map(fn (EmployeeRequest $request) => [
                'code' => $request->status?->value_code ?? 'UNKNOWN',
                'label' => $request->status?->label ?? 'Unknown',
                'total' => (int) $request->total,
            ])
            ->values()
            ->all();
    }

    private function requestTypeBreakdown(Builder $requests): array
    {
        return (clone $requests)
            ->select('request_type_id')
            ->selectRaw('COUNT(*) as total')
            ->with('requestType:id,type_name')
            ->groupBy('request_type_id')
            ->get()
            ->map(fn (EmployeeRequest $request) => [
                'label' => $request->requestType?->type_name ?? 'Unknown',
                'total' => (int) $request->total,
            ])
            ->values()
            ->all();
    }

    private function monthlyTrend(Builder $requests, array $filters): array
    {
        $query = clone $requests;
        if (empty($filters['date_from']) && empty($filters['date_to'])) {
            $query->where(
                'submitted_at',
                '>=',
                now()->subMonths(5)->startOfMonth()
            );
        }

        return $query
            ->whereNotNull('submitted_at')
            ->selectRaw('SUBSTR(submitted_at, 1, 7) as period')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->map(fn ($row) => [
                'period' => $row->period,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    private function recentRequests(Builder $requests): Collection
    {
        return (clone $requests)
            ->with(['status:id,label,value_code', 'requestType:id,type_name'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('created_at')
            ->limit(6)
            ->get([
                'id',
                'reference_number',
                'title',
                'request_type_id',
                'status_id',
                'submitted_at',
                'created_at',
            ]);
    }

    private function pendingTasks(
        User $actor,
        Role $selectedRole,
        array $filters
    ): Builder {
        $query = $this->dataAccessScope->tasks($actor, $selectedRole);
        $openStatusIds = $this->lookupIds('TASK_STATUS', ['PENDING', 'IN_PROGRESS']);

        if ($openStatusIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereIn('tasks.status_id', $openStatusIds)
            ->whereHas('request', function (Builder $requestQuery) use ($filters): void {
                $this->applyRequestFilters($requestQuery, $filters);
            });
    }

    private function recentTasks(Builder $pendingTasks): Collection
    {
        return (clone $pendingTasks)
            ->with([
                'request:id,reference_number,title,request_type_id,status_id',
                'request.requestType:id,type_name',
                'status:id,label',
            ])
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')
            ->orderByDesc('tasks.created_at')
            ->limit(6)
            ->get([
                'tasks.id',
                'tasks.request_id',
                'tasks.task_title',
                'tasks.status_id',
                'tasks.due_date',
                'tasks.created_at',
            ]);
    }

    private function completedTaskCount(
        User $actor,
        Role $selectedRole,
        array $filters
    ): int {
        $query = $this->dataAccessScope
            ->approvals($actor, $selectedRole)
            ->where('acted_by', $actor->id)
            ->where('selected_role_id', $selectedRole->id)
            ->whereNotNull('acted_at')
            ->whereIn(
                'action_id',
                $this->lookupIds('APPROVAL_ACTION', ['APPROVE', 'REJECT', 'RETURN'])
            )
            ->whereHas('workflowInstance.request', function (Builder $requestQuery) use ($filters): void {
                $this->applyRequestFilters($requestQuery, $filters);
            });

        if (! empty($filters['date_from'])) {
            $query->whereDate('acted_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('acted_at', '<=', $filters['date_to']);
        }

        return $query->count();
    }

    private function recentActivities(
        User $actor,
        Role $selectedRole,
        array $filters,
        string $dashboardKey
    ): Collection {
        $query = $this->dataAccessScope
            ->activities($actor, $selectedRole)
            ->whereHas('workflowInstance.request', function (Builder $requestQuery) use ($filters): void {
                $this->applyRequestFilters($requestQuery, $filters);
            });

        if ($dashboardKey !== 'employee') {
            $stepScope = function (Builder $stepQuery) use ($selectedRole): void {
                $stepQuery->where(function (Builder $query) use ($selectedRole): void {
                    $query
                        ->where('assigned_role_id', $selectedRole->id)
                        ->orWhere('eligibility_role_id', $selectedRole->id);
                });
            };
            $query->where(function (Builder $historyQuery) use ($stepScope): void {
                $historyQuery
                    ->whereHas('fromStep', $stepScope)
                    ->orWhereHas('toStep', $stepScope);
            });
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('workflow_instance_histories.created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('workflow_instance_histories.created_at', '<=', $filters['date_to']);
        }

        return $query
            ->with([
                'performer:id,name',
                'workflowInstance:id,request_id',
            ])
            ->orderByDesc('workflow_instance_histories.created_at')
            ->orderByDesc('workflow_instance_histories.id')
            ->limit(8)
            ->get();
    }

    private function recentNotifications(User $actor): Collection
    {
        return $this->dataAccessScope
            ->notifications($actor)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get(['id', 'title', 'message', 'read_at', 'created_at']);
    }

    private function workflowSummary(): array
    {
        $activeWorkflowStatusId = $this->lookupId('WORKFLOW_STATUS', 'ACTIVE');
        $publishedVersionStatusId = $this->lookupId(
            'WORKFLOW_VERSION_STATUS',
            'PUBLISHED'
        );
        $workflowVersionStatusIds = LookupValue::query()
            ->whereHas('category', fn (Builder $query) => $query->where('category_code', 'WORKFLOW_VERSION_STATUS')
            )
            ->pluck('id', 'value_code');

        $activeWorkflows = $activeWorkflowStatusId && $publishedVersionStatusId
            ? Workflow::query()
                ->where('status_id', $activeWorkflowStatusId)
                ->whereHas('versions', fn (Builder $query) => $query->where('status_id', $publishedVersionStatusId)
                )
                ->count()
            : 0;

        $publishedWorkflows = $publishedVersionStatusId
            ? WorkflowVersion::query()
                ->where('status_id', $publishedVersionStatusId)
                ->distinct()
                ->count('workflow_id')
            : 0;

        $versionCounts = WorkflowVersion::query()
            ->select('status_id')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status_id')
            ->pluck('total', 'status_id');

        return [
            'active_workflows' => $activeWorkflows,
            'published_workflows' => $publishedWorkflows,
            'draft_versions' => (int) ($versionCounts[$workflowVersionStatusIds['DRAFT'] ?? 0] ?? 0),
            'superseded_versions' => (int) ($versionCounts[$workflowVersionStatusIds['SUPERSEDED'] ?? 0] ?? 0),
        ];
    }

    private function managerAssignmentSummary(array $filters): array
    {
        $activeStatusId = $this->lookupId(
            'MANAGER_ASSIGNMENT_STATUS',
            'ACTIVE'
        );
        if (! $activeStatusId) {
            return ['primary' => 0, 'acting' => 0];
        }

        $now = now();
        $counts = DepartmentManagerAssignment::query()
            ->where('status_id', $activeStatusId)
            ->when(
                ! empty($filters['department_id']),
                fn (Builder $query) => $query->where(
                    'department_id',
                    (int) $filters['department_id']
                )
            )
            ->where(function (Builder $query) use ($now): void {
                $query
                    ->where('assignment_type', '!=', 'ACTING')
                    ->orWhere(function (Builder $actingQuery) use ($now): void {
                        $actingQuery
                            ->where('assignment_type', 'ACTING')
                            ->where('effective_start_at', '<=', $now)
                            ->where('effective_end_at', '>', $now);
                    });
            })
            ->select('assignment_type')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('assignment_type')
            ->pluck('total', 'assignment_type');

        return [
            'primary' => (int) ($counts['PRIMARY'] ?? 0),
            'acting' => (int) ($counts['ACTING'] ?? 0),
        ];
    }

    private function actingManagerAssignments(User $actor): Collection
    {
        $activeStatusId = $this->lookupId(
            'MANAGER_ASSIGNMENT_STATUS',
            'ACTIVE'
        );
        if (! $activeStatusId) {
            return collect();
        }

        return DepartmentManagerAssignment::query()
            ->with('department:id,department_name')
            ->where('assignment_type', 'ACTING')
            ->where('status_id', $activeStatusId)
            ->where(function (Builder $query) use ($actor): void {
                $query
                    ->where('user_id', $actor->id)
                    ->orWhere('previous_primary_user_id', $actor->id);
            })
            ->where('effective_start_at', '<=', now())
            ->where('effective_end_at', '>', now())
            ->orderBy('effective_end_at')
            ->get([
                'id',
                'department_id',
                'user_id',
                'previous_primary_user_id',
                'effective_start_at',
                'effective_end_at',
            ])
            ->map(fn (DepartmentManagerAssignment $assignment) => [
                'department' => $assignment->department?->department_name ?? 'Department',
                'status' => (int) $assignment->user_id === (int) $actor->id
                    ? 'Acting Department Manager'
                    : 'Primary authority delegated',
                'starts_at' => $assignment->effective_start_at,
                'ends_at' => $assignment->effective_end_at,
            ]);
    }

    private function systemActivity(array $filters, Builder $requests): array
    {
        $query = AuditLog::query()->with('user:id,name');
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        } elseif (empty($filters['date_to'])) {
            $query->where('created_at', '>=', now()->subDays(30));
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        if (
            ! empty($filters['department_id'])
            || ! empty($filters['request_type_id'])
            || ! empty($filters['status_id'])
        ) {
            $requestIds = (clone $requests)->select('requests.id');
            $query->where(function (Builder $activityQuery) use (
                $filters,
                $requestIds
            ): void {
                $activityQuery
                    ->where(function (Builder $requestActivity) use ($requestIds): void {
                        $requestActivity
                            ->where('target_type', EmployeeRequest::class)
                            ->whereIn('target_id', $requestIds);
                    });

                if (! empty($filters['department_id'])) {
                    $activityQuery->orWhere(function (Builder $departmentActivity) use ($filters): void {
                        $departmentActivity
                            ->where('target_type', Department::class)
                            ->where('target_id', (int) $filters['department_id']);
                    });
                }
            });
        }

        $eventCount = (clone $query)->count();
        $recent = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (AuditLog $log) => (object) [
                'id' => $log->id,
                'event_type' => $log->action,
                'description' => $log->description,
                'created_at' => $log->created_at,
                'performed_by_name' => $log->user?->name ?? 'System',
            ]);

        return [
            'events_in_period' => $eventCount,
            'recent' => $recent,
        ];
    }

    private function filterOptions(User $actor, Role $selectedRole): array
    {
        $requests = $this->dataAccessScope->requests($actor, $selectedRole);
        $departments = $this->dataAccessScope
            ->departments($actor, $selectedRole)
            ->where('is_active', true)
            ->orderBy('department_name')
            ->get(['departments.id', 'department_name']);
        $requestTypeIds = (clone $requests)
            ->whereNotNull('request_type_id')
            ->distinct()
            ->pluck('request_type_id');
        $statusIds = (clone $requests)
            ->whereNotNull('status_id')
            ->distinct()
            ->pluck('status_id');

        return [
            'departments' => $departments,
            'requestTypes' => RequestType::query()
                ->whereIn('id', $requestTypeIds)
                ->where('is_active', true)
                ->orderBy('type_name')
                ->get(['id', 'type_name']),
            'statuses' => LookupValue::query()
                ->whereIn('id', $statusIds)
                ->where('is_active', true)
                ->whereHas('category', fn (Builder $query) => $query->where('category_code', 'REQUEST_STATUS')
                )
                ->orderBy('sort_order')
                ->get(['id', 'label']),
            'showDepartment' => $departments->count() > 1,
        ];
    }

    private function lookupId(string $categoryCode, string $valueCode): ?int
    {
        $id = LookupValue::query()
            ->where('value_code', $valueCode)
            ->whereHas('category', fn (Builder $query) => $query->where('category_code', $categoryCode)
            )
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    private function lookupIds(string $categoryCode, array $valueCodes): array
    {
        return LookupValue::query()
            ->whereIn('value_code', $valueCodes)
            ->whereHas('category', fn (Builder $query) => $query->where('category_code', $categoryCode)
            )
            ->pluck('id')
            ->all();
    }

    private function countStatuses(array $totals, array $codes): int
    {
        return collect($codes)->sum(
            fn (string $code): int => (int) ($totals[$code] ?? 0)
        );
    }

    private function card(string $label, int $value, string $description): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'description' => $description,
        ];
    }
}
