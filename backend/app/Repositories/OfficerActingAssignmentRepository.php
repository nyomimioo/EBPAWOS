<?php

namespace App\Repositories;

use App\Contracts\OfficerActingAssignmentRepositoryInterface;
use App\Models\OfficerActingAssignment;
use App\Models\OfficerActingAssignmentHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class OfficerActingAssignmentRepository extends BaseRepository implements OfficerActingAssignmentRepositoryInterface
{
    public function __construct(
        OfficerActingAssignment $model,
        private readonly OfficerActingAssignmentHistory $historyModel
    ) {
        parent::__construct($model);
    }

    public function getAssignments(?int $departmentId): Collection
    {
        return $this->model->newQuery()
            ->with(['department', 'officerRole', 'originalOfficer', 'actingOfficer', 'assignedBy', 'revokedBy', 'status'])
            ->when($departmentId !== null, fn (Builder $query) => $query->where('department_id', $departmentId))
            ->orderByDesc('effective_start_at')
            ->orderByDesc('id')
            ->get();
    }

    public function getHistory(int $assignmentId): Collection
    {
        return $this->historyModel->newQuery()
            ->with(['department', 'officerRole', 'originalOfficer', 'actingOfficer', 'performer', 'status'])
            ->where('officer_acting_assignment_id', $assignmentId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function lockAssignments(int $departmentId, int $officerRoleId, int $activeStatusId): Collection
    {
        return $this->model->newQuery()
            ->where('department_id', $departmentId)
            ->where('officer_role_id', $officerRoleId)
            ->where('status_id', $activeStatusId)
            ->lockForUpdate()
            ->get();
    }

    public function findForUpdate(int $assignmentId): OfficerActingAssignment
    {
        return $this->model->newQuery()
            ->with(['department', 'officerRole', 'originalOfficer', 'actingOfficer', 'status'])
            ->lockForUpdate()
            ->findOrFail($assignmentId);
    }

    public function createAssignment(array $data): OfficerActingAssignment
    {
        return $this->model->newQuery()->create($data);
    }

    public function updateAssignment(OfficerActingAssignment $assignment, array $data): OfficerActingAssignment
    {
        $assignment->update($data);
        return $assignment->refresh();
    }

    public function createHistory(array $data): OfficerActingAssignmentHistory
    {
        return $this->historyModel->newQuery()->create($data);
    }
}
