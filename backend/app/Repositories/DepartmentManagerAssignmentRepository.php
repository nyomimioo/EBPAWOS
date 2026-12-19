<?php

namespace App\Repositories;

use App\Contracts\DepartmentManagerAssignmentRepositoryInterface;
use App\Models\DepartmentManagerAssignment;
use App\Models\DepartmentManagerAssignmentHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DepartmentManagerAssignmentRepository extends BaseRepository implements DepartmentManagerAssignmentRepositoryInterface
{
    public function __construct(
        DepartmentManagerAssignment $model,
        private readonly DepartmentManagerAssignmentHistory $historyModel
    ) {
        parent::__construct($model);
    }

    public function getAssignments(?int $departmentId): Collection
    {
        return $this->model->newQuery()
            ->with([
                'department.activePrimaryManagerAssignment.user',
                'user.departmentManagerAssignments',
                'assignedBy',
                'previousPrimary',
                'revokedBy',
                'status',
            ])
            ->when($departmentId !== null, fn (Builder $query) => $query
                ->where('department_id', $departmentId))
            ->orderBy('department_id')
            ->orderBy('assignment_type')
            ->orderBy('id')
            ->get();
    }

    public function getHistory(int $assignmentId): Collection
    {
        return $this->historyModel->newQuery()
            ->with(['department', 'actingUser', 'previousPrimary', 'performer', 'status'])
            ->where('department_manager_assignment_id', $assignmentId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function findPrimaryForDepartment(
        int $departmentId,
        int $activeStatusId
    ): ?DepartmentManagerAssignment {
        return $this->model->newQuery()
            ->with(['user', 'status'])
            ->where('department_id', $departmentId)
            ->where('assignment_type', 'PRIMARY')
            ->where('status_id', $activeStatusId)
            ->first();
    }

    public function lockPrimaryForDepartment(
        int $departmentId,
        int $activeStatusId
    ): ?DepartmentManagerAssignment {
        return $this->model->newQuery()
            ->with(['user', 'status'])
            ->where('department_id', $departmentId)
            ->where('assignment_type', 'PRIMARY')
            ->where('status_id', $activeStatusId)
            ->lockForUpdate()
            ->first();
    }

    public function lockActingAssignmentsForDepartment(
        int $departmentId,
        int $activeStatusId
    ): Collection {
        return $this->model->newQuery()
            ->where('department_id', $departmentId)
            ->where('assignment_type', 'ACTING')
            ->where('status_id', $activeStatusId)
            ->lockForUpdate()
            ->get();
    }

    public function eligibleActingCandidates(
        int $departmentId,
        int $departmentManagerRoleId,
        int $primaryUserId
    ): Collection {
        return User::query()
            ->where('department_id', $departmentId)
            ->whereKeyNot($primaryUserId)
            ->whereHas('accountStatus', function (Builder $statusQuery): void {
                $statusQuery
                    ->where('value_code', 'ACTIVE')
                    ->where('is_active', true)
                    ->whereHas('category', function (Builder $categoryQuery): void {
                        $categoryQuery
                            ->where('category_code', 'ACCOUNT_STATUS')
                            ->where('is_active', true);
                    });
            })
            ->whereHas('roles', function (Builder $roleQuery) use ($departmentManagerRoleId): void {
                $roleQuery
                    ->where('roles.id', $departmentManagerRoleId)
                    ->where('roles.is_active', true);
            })
            ->orderBy('name')
            ->get();
    }

    public function findForUpdate(int $assignmentId): DepartmentManagerAssignment
    {
        return $this->model->newQuery()
            ->with(['department', 'user', 'status', 'previousPrimary'])
            ->lockForUpdate()
            ->findOrFail($assignmentId);
    }

    public function createAssignment(array $data): DepartmentManagerAssignment
    {
        return $this->model->newQuery()->create($data);
    }

    public function createHistory(array $data): DepartmentManagerAssignmentHistory
    {
        return $this->historyModel->newQuery()->create($data);
    }
}
