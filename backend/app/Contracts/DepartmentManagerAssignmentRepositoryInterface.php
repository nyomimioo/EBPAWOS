<?php

namespace App\Contracts;

use App\Models\DepartmentManagerAssignment;
use App\Models\DepartmentManagerAssignmentHistory;
use Illuminate\Support\Collection;

interface DepartmentManagerAssignmentRepositoryInterface extends BaseRepositoryInterface
{
    public function getAssignments(?int $departmentId): Collection;

    public function getHistory(int $assignmentId): Collection;

    public function findPrimaryForDepartment(
        int $departmentId,
        int $activeStatusId
    ): ?DepartmentManagerAssignment;

    public function lockPrimaryForDepartment(
        int $departmentId,
        int $activeStatusId
    ): ?DepartmentManagerAssignment;

    public function lockActingAssignmentsForDepartment(
        int $departmentId,
        int $activeStatusId
    ): Collection;

    public function eligibleActingCandidates(
        int $departmentId,
        int $departmentManagerRoleId,
        int $primaryUserId
    ): Collection;

    public function findForUpdate(int $assignmentId): DepartmentManagerAssignment;

    public function createAssignment(array $data): DepartmentManagerAssignment;

    public function createHistory(array $data): DepartmentManagerAssignmentHistory;
}
