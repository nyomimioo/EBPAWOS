<?php

namespace App\Repositories;

use App\Contracts\ReportsRepositoryInterface;
use App\Models\ApprovalAction;
use App\Models\Department;
use App\Models\DepartmentManagerAssignment;
use App\Models\EmployeeInvitation;
use App\Models\LookupValue;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ReportsRepository implements ReportsRepositoryInterface
{
    private const FINANCE_REQUEST_TYPES = [
        'Salary Advance',
        'Overtime Pay',
        'Reimbursement',
    ];

    public function getReportData(User $user, array $filters = []): array
    {
        $roles = $user->roles()->pluck('role_name')->all();

        $isAdmin = in_array('System Administrator', $roles, true);
        $isHr = in_array('HR Officer', $roles, true);
        $canViewRequests = $isAdmin || $this->hasAnyRole(
            $roles,
            ['Department Manager', 'Finance Officer']
        );

        $requests = $this->scopedRequestQuery($user, $roles, $filters);

        $totalRequests = (clone $requests)->count();

        $pendingIds = $this->lookupIds('REQUEST_STATUS', [
            'SUBMITTED',
            'PENDING_DEPARTMENT_REVIEW',
            'PENDING_SPECIALIST_REVIEW',
            'PENDING_FINAL_APPROVAL',
        ]);

        $pendingRequests = $pendingIds
            ? (clone $requests)->whereIn('status_id', $pendingIds)->count()
            : 0;

        $statusBreakdown = (clone $requests)
            ->select('status_id')
            ->selectRaw('COUNT(*) as total')
            ->with('status:id,label,value_code')
            ->groupBy('status_id')
            ->get()
            ->map(fn ($row) => [
                'label' => $row->status?->label ?? 'Unknown',
                'total' => (int) $row->total,
            ]);

        $typeBreakdown = (clone $requests)
            ->select('request_type_id')
            ->selectRaw('COUNT(*) as total')
            ->with('requestType:id,type_name')
            ->groupBy('request_type_id')
            ->get()
            ->map(fn ($row) => [
                'label' => $row->requestType?->type_name ?? 'Unknown',
                'total' => (int) $row->total,
            ]);

        $monthlyTrend = (clone $requests)
            ->whereNotNull('submitted_at')
            ->selectRaw("DATE_FORMAT(submitted_at, '%Y-%m') as period")
            ->selectRaw('COUNT(*) as total')
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->map(fn ($row) => [
                'period' => $row->period,
                'total' => (int) $row->total,
            ]);

        $approvalActivity = collect();

        if ($canViewRequests) {
            $approvalActivity = ApprovalAction::query()
                ->whereHas('workflowInstance.request', function (Builder $query) use ($user, $roles, $filters) {
                    $this->applyRequestScope($query, $user, $roles);
                    $this->applyRequestFilters($query, $filters);
                })
                ->when(
                    !empty($filters['date_from']),
                    fn ($query) => $query->whereDate('acted_at', '>=', $filters['date_from'])
                )
                ->when(
                    !empty($filters['date_to']),
                    fn ($query) => $query->whereDate('acted_at', '<=', $filters['date_to'])
                )
                ->select('action_id')
                ->selectRaw('COUNT(*) as total')
                ->with('action:id,label')
                ->groupBy('action_id')
                ->get()
                ->map(fn ($row) => [
                    'label' => $row->action?->label ?? 'Unknown',
                    'total' => (int) $row->total,
                ]);
        }

        return [
            'request_summary' => [
                'total' => $totalRequests,
                'pending' => $pendingRequests,
            ],
            'status_breakdown' => $statusBreakdown,
            'type_breakdown' => $typeBreakdown,
            'monthly_trend' => $monthlyTrend,
            'approval_activity' => $approvalActivity,
            'onboarding' => $isHr
                ? $this->getOnboardingSummary($filters)
                : [],
            'show_request_reports' => $canViewRequests,
            'show_onboarding_reports' => $isHr,
            'aggregate_only' => $isAdmin,
        ];
    }

    public function getFilterOptions(User $user): array
    {
        $roles = $user->roles()->pluck('role_name')->all();

        $requests = $this->scopedRequestQuery($user, $roles, []);

        $departmentIds = (clone $requests)
            ->whereNotNull('department_id')
            ->distinct()
            ->pluck('department_id');

        if (
            in_array('System Administrator', $roles, true) ||
            in_array('HR Officer', $roles, true)
        ) {
            $departments = Department::query()
                ->where('is_active', true)
                ->orderBy('department_name')
                ->get(['id', 'department_name']);
        } else {
            $departments = Department::query()
                ->whereIn('id', $departmentIds)
                ->orderBy('department_name')
                ->get(['id', 'department_name']);
        }

        $requestTypeIds = (clone $requests)
            ->distinct()
            ->pluck('request_type_id');

        $requestTypes = RequestType::query()
            ->whereIn('id', $requestTypeIds)
            ->where('is_active', true)
            ->orderBy('type_name')
            ->get(['id', 'type_name']);

        $statuses = LookupValue::query()
            ->whereHas('category', fn (Builder $query) =>
                $query->where('category_code', 'REQUEST_STATUS')
            )
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'label']);

        return [
            'departments' => $departments,
            'request_types' => $requestTypes,
            'statuses' => $statuses,
        ];
    }

    private function scopedRequestQuery(
        User $user,
        array $roles,
        array $filters
    ): Builder {
        $query = EmployeeRequest::query();

        $this->applyRequestScope($query, $user, $roles);
        $this->applyRequestFilters($query, $filters);

        return $query;
    }

    private function applyRequestScope(
        Builder $query,
        User $user,
        array $roles
    ): void {
        if (in_array('System Administrator', $roles, true)) {
            return;
        }

        $managerDepartmentIds = [];

        if (in_array('Department Manager', $roles, true)) {
            $activeStatusId = $this->lookupId(
                'MANAGER_ASSIGNMENT_STATUS',
                'ACTIVE'
            );

            if ($activeStatusId !== null) {
                $managerDepartmentIds = DepartmentManagerAssignment::query()
                    ->where('user_id', $user->id)
                    ->where('status_id', $activeStatusId)
                    ->whereIn('assignment_type', ['PRIMARY', 'ACTING'])
                    ->pluck('department_id')
                    ->unique()
                    ->all();
            }
        }

        $isFinanceOfficer = in_array('Finance Officer', $roles, true);

        $query->where(function (Builder $scope) use (
            $managerDepartmentIds,
            $isFinanceOfficer,
            $user
        ) {
            if ($managerDepartmentIds !== []) {
                $scope->whereIn('department_id', $managerDepartmentIds);
            }

            if ($isFinanceOfficer) {
                $method = $managerDepartmentIds === [] ? 'where' : 'orWhere';

                $scope->{$method}(function (Builder $financeScope) use ($user) {
                    $financeScope
                        ->whereHas('requestType', fn (Builder $typeQuery) =>
                            $typeQuery->whereIn(
                                'type_name',
                                self::FINANCE_REQUEST_TYPES
                            )
                        )
                        ->whereHas('tasks', fn (Builder $taskQuery) =>
                            $taskQuery->where('assigned_to', $user->id)
                        );
                });
            }

            if ($managerDepartmentIds === [] && !$isFinanceOfficer) {
                $scope->whereRaw('1 = 0');
            }
        });
    }

    private function applyRequestFilters(
        Builder $query,
        array $filters
    ): void {
        $query
            ->when(
                !empty($filters['date_from']),
                fn (Builder $builder) =>
                    $builder->whereDate('submitted_at', '>=', $filters['date_from'])
            )
            ->when(
                !empty($filters['date_to']),
                fn (Builder $builder) =>
                    $builder->whereDate('submitted_at', '<=', $filters['date_to'])
            )
            ->when(
                !empty($filters['department_id']),
                fn (Builder $builder) =>
                    $builder->where('department_id', $filters['department_id'])
            )
            ->when(
                !empty($filters['request_type_id']),
                fn (Builder $builder) =>
                    $builder->where('request_type_id', $filters['request_type_id'])
            )
            ->when(
                !empty($filters['status_id']),
                fn (Builder $builder) =>
                    $builder->where('status_id', $filters['status_id'])
            );
    }

    private function getOnboardingSummary(array $filters): array
    {
        $employees = User::query()
            ->whereNotNull('employee_number')
            ->when(
                !empty($filters['department_id']),
                fn (Builder $query) =>
                    $query->where('department_id', $filters['department_id'])
            )
            ->when(
                !empty($filters['date_from']),
                fn (Builder $query) =>
                    $query->whereDate('created_at', '>=', $filters['date_from'])
            )
            ->when(
                !empty($filters['date_to']),
                fn (Builder $query) =>
                    $query->whereDate('created_at', '<=', $filters['date_to'])
            );

        $activeAccountId = $this->lookupId('ACCOUNT_STATUS', 'ACTIVE');
        $pendingActivationId = $this->lookupId(
            'ONBOARDING_STATUS',
            'PENDING_ACTIVATION'
        );

        $invitations = EmployeeInvitation::query()
            ->whereHas('user', function (Builder $query) use ($filters) {
                $query->whereNotNull('employee_number')
                    ->when(
                        !empty($filters['department_id']),
                        fn (Builder $builder) =>
                            $builder->where('department_id', $filters['department_id'])
                    );
            })
            ->when(
                !empty($filters['date_from']),
                fn (Builder $query) =>
                    $query->whereDate('sent_at', '>=', $filters['date_from'])
            )
            ->when(
                !empty($filters['date_to']),
                fn (Builder $query) =>
                    $query->whereDate('sent_at', '<=', $filters['date_to'])
            );

        $sentStatusId = $this->lookupId('INVITATION_STATUS', 'SENT');
        $pendingStatusId = $this->lookupId('INVITATION_STATUS', 'PENDING');

        return [
            'total_employees' => (clone $employees)->count(),
            'active_accounts' => $activeAccountId
                ? (clone $employees)->where('account_status_id', $activeAccountId)->count()
                : 0,
            'pending_activation' => $pendingActivationId
                ? (clone $employees)->where('onboarding_status_id', $pendingActivationId)->count()
                : 0,
            'invitations_sent' => $sentStatusId
                ? (clone $invitations)->where('invitation_status_id', $sentStatusId)->count()
                : 0,
            'pending_invitations' => $pendingStatusId
                ? (clone $invitations)->where('invitation_status_id', $pendingStatusId)->count()
                : 0,
        ];
    }

    private function lookupId(
        string $categoryCode,
        string $valueCode
    ): ?int {
        $id = LookupValue::query()
            ->where('value_code', $valueCode)
            ->whereHas('category', fn (Builder $query) =>
                $query->where('category_code', $categoryCode)
            )
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    private function lookupIds(
        string $categoryCode,
        array $valueCodes
    ): array {
        return LookupValue::query()
            ->whereIn('value_code', $valueCodes)
            ->whereHas('category', fn (Builder $query) =>
                $query->where('category_code', $categoryCode)
            )
            ->pluck('id')
            ->all();
    }

    private function hasAnyRole(array $roles, array $expected): bool
    {
        return array_intersect($roles, $expected) !== [];
    }
}