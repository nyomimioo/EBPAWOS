<?php

namespace App\Contracts;

use App\Models\OfficerActingAssignment;
use App\Models\OfficerActingAssignmentHistory;
use Illuminate\Support\Collection;

interface OfficerActingAssignmentRepositoryInterface
{
    public function getAssignments(?int $departmentId): Collection;
    public function getHistory(int $assignmentId): Collection;
    public function lockAssignments(int $departmentId, int $officerRoleId, int $activeStatusId): Collection;
    public function findForUpdate(int $assignmentId): OfficerActingAssignment;
    public function createAssignment(array $data): OfficerActingAssignment;
    public function updateAssignment(OfficerActingAssignment $assignment, array $data): OfficerActingAssignment;
    public function createHistory(array $data): OfficerActingAssignmentHistory;
}
