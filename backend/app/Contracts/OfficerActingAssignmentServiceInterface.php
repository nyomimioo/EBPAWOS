<?php

namespace App\Contracts;

use App\Models\OfficerActingAssignment;
use App\Models\OfficerResponsibility;
use App\Models\User;
use Illuminate\Support\Collection;

interface OfficerActingAssignmentServiceInterface
{
    public function getAssignments(?int $departmentId = null): Collection;
    public function getEligibleCandidates(int $departmentId, int $officerRoleId): Collection;
    public function getResponsibilityCandidates(int $departmentId, int $officerRoleId): Collection;
    public function getResponsibilities(?int $departmentId = null): Collection;
    public function saveResponsibility(array $data, User $actor, string $ipAddress): OfficerResponsibility;
    public function getHistory(int $assignmentId): Collection;
    public function createAssignment(array $data, User $actor, string $ipAddress): OfficerActingAssignment;
    public function revokeAssignment(OfficerActingAssignment $assignment, string $reason, User $actor, string $ipAddress): OfficerActingAssignment;
}
