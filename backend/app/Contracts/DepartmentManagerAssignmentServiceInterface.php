<?php

namespace App\Contracts;

use App\Models\DepartmentManagerAssignment;
use App\Models\User;
use Illuminate\Support\Collection;

interface DepartmentManagerAssignmentServiceInterface
{
    public function getAssignments(?int $departmentId = null): Collection;

    public function getPrimaryManager(int $departmentId): ?DepartmentManagerAssignment;

    public function getEligibleActingCandidates(int $departmentId): Collection;

    public function getHistory(int $assignmentId): Collection;

    public function createActingAssignment(
        array $data,
        User $actor,
        string $ipAddress
    ): DepartmentManagerAssignment;

    public function revokeActingAssignment(
        DepartmentManagerAssignment $assignment,
        string $reason,
        User $actor,
        string $ipAddress
    ): DepartmentManagerAssignment;
}
