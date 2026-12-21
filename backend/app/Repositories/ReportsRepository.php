<?php

namespace App\Repositories;

use App\Contracts\ReportsRepositoryInterface;
use App\Models\ApprovalAction;
use App\Models\EmployeeInvitation;
use App\Models\LookupValue;
use App\Models\Role;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestType;
use App\Models\User;
use App\Services\DataAccessScopeService;
use Illuminate\Database\Eloquent\Builder;

class ReportsRepository implements ReportsRepositoryInterface
{
    public function __construct(
        private readonly DataAccessScopeService $dataAccessScope
    ) {}

    public function getReportData(
        User $user,
        Role $selectedRole,
        array $filters = []
    ): array {
        $isAdmin = $this->dataAccessScope->isSystemAdministrator($selectedRole);
        $isHr = $selectedRole->role_name === 'HR Officer';
        $requests = $this->scopedRequestQuery(
            $user,
            $selectedRole,
            $filters
        );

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
            ->selectRaw("SUBSTR(submitted_at, 1, 7) as period")
            ->selectRaw('COUNT(*) as total')
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->map(fn ($row) => [
                'period' => $row->period,
                'total' => (int) $row->total,
            ]);

        $approvalActivity = $this->dataAccessScope
            ->approvals($user, $selectedRole)
            ->whereHas('workflowInstance.request', fn (Builder $query) =>
                $this->applyRequestFilters($query, $filters)
            )
            ->when(
                ! empty($filters['date_from']),
                fn (Builder $query) => $query->whereDate('acted_at', '>=', $filters['date_from'])
            )
            ->when(
                ! empty($filters['date_to']),
                fn (Builder $query) => $query->whereDate('acted_at', '<=', $filters['date_to'])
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
                ? $this->getOnboardingSummary($user, $selectedRole, $filters)
                : [],
            'show_request_reports' => true,
            'show_onboarding_reports' => $isHr,
            'aggregate_only' => $isAdmin,
        ];
    }

    public function getFilterOptions(User $user, Role $selectedRole): array
    {
        $requests = $this->scopedRequestQuery($user, $selectedRole, []);
        $departments = $this->dataAccessScope
            ->departments($user, $selectedRole)
            ->where('is_active', true)
            ->orderBy('department_name')
            ->get(['id', 'department_name']);

        $requestTypeIds = (clone $requests)
            ->distinct()
            ->pluck('request_type_id');

        $requestTypes = RequestType::query()
            ->whereIn('id', $requestTypeIds)
            ->where('is_active', true)
            ->orderBy('type_name')
            ->get(['id', 'type_name']);

        $statusIds = (clone $requests)
            ->whereNotNull('status_id')
            ->distinct()
            ->pluck('status_id');

        $statuses = LookupValue::query()
            ->whereHas('category', fn (Builder $query) =>
                $query->where('category_code', 'REQUEST_STATUS')
            )
            ->whereIn('id', $statusIds)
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
        Role $selectedRole,
        array $filters
    ): Builder {
        $query = $this->dataAccessScope->reportRequests($user, $selectedRole);
        $this->applyRequestFilters($query, $filters);

        return $query;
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

    private function getOnboardingSummary(
        User $user,
        Role $selectedRole,
        array $filters
    ): array
    {
        $employees = $this->dataAccessScope
            ->employees($user, $selectedRole)
            ->whereNotNull('employee_number')
            ->when(
                ! empty($filters['department_id']),
                fn (Builder $query) =>
                    $query->where('department_id', $filters['department_id'])
            )
            ->when(
                ! empty($filters['date_from']),
                fn (Builder $query) =>
                    $query->whereDate('created_at', '>=', $filters['date_from'])
            )
            ->when(
                ! empty($filters['date_to']),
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
            ->whereIn(
                'user_id',
                (clone $employees)->select('users.id')
            )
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

}