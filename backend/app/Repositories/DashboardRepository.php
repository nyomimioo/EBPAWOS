<?php

namespace App\Repositories;

use App\Contracts\DashboardRepositoryInterface;
use App\Models\Department;
use App\Models\LookupCategory;
use App\Models\LookupValue;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardRepository extends BaseRepository implements DashboardRepositoryInterface
{
    private const EMPLOYEE_ROLES = [
        'Department Manager',
        'Employee/Requester',
        'Final Approver',
        'Finance Officer',
        'HR Officer',
        'IT Officer',
    ];

    private const PENDING_REQUEST_STATUSES = [
        'SUBMITTED',
        'PENDING_DEPARTMENT_REVIEW',
        'PENDING_SPECIALIST_REVIEW',
        'PENDING_FINAL_APPROVAL',
    ];

    public function __construct()
    {
        parent::__construct(new User());
    }

    public function getOverviewMetrics(): array
    {
        $employeeQuery = User::query()
            ->whereHas('roles', fn ($query) => $query->whereIn('role_name', self::EMPLOYEE_ROLES));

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
            'total_departments' => Department::query()->count(),
            'active_workflows' => Workflow::query()
                ->whereHas('status', fn ($query) => $query->where('value_code', 'ACTIVE')
                    ->whereHas('category', fn ($category) => $category->where('category_code', 'WORKFLOW_STATUS')))
                ->whereHas('versions', fn ($query) => $query->whereHas('status', fn ($status) => $status
                    ->where('value_code', 'PUBLISHED')
                    ->whereHas('category', fn ($category) => $category->where('category_code', 'WORKFLOW_VERSION_STATUS'))))
                ->count(),
            'pending_requests' => DB::table('requests')
                ->whereIn('status_id', $pendingStatusIds)
                ->count(),
        ];
    }

    public function getRecentActivities(int $limit = 8): Collection
    {
        $safeLimit = max(1, min($limit, 20));

        return DB::table('workflow_instance_histories as histories')
            ->leftJoin('users', 'users.id', '=', 'histories.performed_by')
            ->select([
                'histories.id',
                'histories.event_type',
                'histories.description',
                'histories.created_at',
                'users.name as performed_by_name',
            ])
            ->orderByDesc('histories.created_at')
            ->orderByDesc('histories.id')
            ->limit($safeLimit)
            ->get();
    }
}
