<?php

namespace App\Services;

use App\Models\Department;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Validation\ValidationException;

class WorkflowStepAssigneeResolver
{
    public function __construct(
        private readonly WorkflowStepAssigneeEligibility $eligibility,
        private readonly OfficerActingAuthorityResolver $officerAuthority
    ) {}

    public function resolve(
        WorkflowStep $step,
        User $requester,
        bool $lockForUpdate = true,
        ?RequestType $requestType = null
    ): User {
        return $this->resolveWithProvenance(
            $step,
            $requester,
            $lockForUpdate,
            $requestType
        )->user;
    }

    public function resolveWithProvenance(
        WorkflowStep $step,
        User $requester,
        bool $lockForUpdate = true,
        ?RequestType $requestType = null
    ): OfficerAssigneeProvenance {
        if ($step->assignee_type === 'USER') {
            if (
                $step->eligibility_role_id === null
                || $step->eligibility_department_id === null
            ) {
                throw ValidationException::withMessages([
                    'workflow' => 'The direct-user approval step is missing saved role and department eligibility restrictions.',
                ]);
            }

            $role = Role::query()
                ->where('is_active', true)
                ->find($step->eligibility_role_id);
            $department = Department::query()
                ->where('is_active', true)
                ->find($step->eligibility_department_id);

            if ($role && $department && $this->officerAuthority->isOfficerRole($role)) {
                return $this->officerAuthority->resolveWithProvenance(
                    $department,
                    $role,
                    $requester,
                    $lockForUpdate,
                    $step->officerResponsibility,
                    $requestType
                );
            }

            $assignee = $role && $department && $step->assigned_user_id !== null
                ? $this->eligibility
                    ->eligibleUsersQuery($role, $department)
                    ->whereKey($step->assigned_user_id)
                    ->whereKeyNot($requester->id)
                    ->first()
                : null;

            if ($assignee) {
                return new OfficerAssigneeProvenance($assignee);
            }

            throw ValidationException::withMessages([
                'workflow' => 'The first approval step has no eligible assignee other than the requester.',
            ]);
        }

        if ($step->assignee_type !== 'ROLE' || $step->assigned_role_id === null) {
            throw ValidationException::withMessages([
                'workflow' => 'The first approval step has an invalid assignee configuration.',
            ]);
        }

        if (
            $requester->department_id === null
            || ! ($department = Department::query()
                ->whereKey($requester->department_id)
                ->where('is_active', true)
                ->first())
        ) {
            throw ValidationException::withMessages([
                'workflow' => 'An active requester department is required to resolve the first approval assignee.',
            ]);
        }

        $role = Role::query()
            ->where('is_active', true)
            ->find($step->assigned_role_id);

        if (! $role) {
            throw ValidationException::withMessages([
                'workflow' => 'The first approval step references an unavailable role.',
            ]);
        }

        if ($role->role_name === 'Department Manager') {
            $actingAssignments = $this->eligibility
                ->departmentManagerActingAssignmentsQuery($role, $department)
                ->where('user_id', '!=', $requester->id)
                ->get();

            if ($actingAssignments->count() > 1) {
                throw ValidationException::withMessages([
                    'workflow' => 'Multiple active Acting Department Manager assignments are ambiguous.',
                ]);
            }

            if ($actingAssignments->count() === 1) {
                return new OfficerAssigneeProvenance(
                    $actingAssignments->first()->user,
                    basis: 'ACTING'
                );
            }

            $primary = $this->eligibility
                ->departmentManagerEligibleUsersQuery($role, $department, 'PRIMARY')
                ->whereKeyNot($requester->id)
                ->orderBy('users.id')
                ->first();

            if ($primary) {
                return new OfficerAssigneeProvenance($primary);
            }

            throw ValidationException::withMessages([
                'workflow' => 'No eligible Primary or acting Department Manager is available for the first approval step.',
            ]);
        }

        if ($this->officerAuthority->isOfficerRole($role)) {
            return $this->officerAuthority->resolveWithProvenance(
                $department,
                $role,
                $requester,
                $lockForUpdate,
                $step->officerResponsibility,
                $requestType
            );
        }

        $assignee = $this->eligibility
            ->eligibleUsersQuery($role, $department)
            ->whereKeyNot($requester->id)
            ->orderBy('users.id')
            ->first();

        if ($assignee) {
            return new OfficerAssigneeProvenance($assignee);
        }

        throw ValidationException::withMessages([
            'workflow' => 'No eligible approver is available for the first approval step.',
        ]);
    }
}
