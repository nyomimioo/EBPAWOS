<?php

namespace App\Services;

use App\Models\ApprovalAction;
use App\Models\Department;
use App\Models\Position;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowInstanceHistory;
use App\Models\Request as EmployeeRequest;
use App\Support\Workflow\WorkflowApprovalAuthority;
use Illuminate\Database\Eloquent\Builder;

class DataAccessScopeService
{
    private const EMPLOYEE_ROLE = 'Employee/Requester';
    private const DEPARTMENT_MANAGER_ROLE = 'Department Manager';
    private const FINAL_APPROVER_ROLE = 'Final Approver';

    public function __construct(
        private readonly WorkflowStepAssigneeEligibility $managerEligibility,
        private readonly OfficerActingAuthorityResolver $officerAuthority
    ) {}

    public function departments(User $actor, Role $selectedRole): Builder
    {
        $query = Department::query();
        $departmentIds = $this->authorizedDepartmentIds($actor, $selectedRole);

        if ($departmentIds !== null) {
            $departmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereIn('departments.id', $departmentIds);
        }

        return $query;
    }

    public function employees(User $actor, Role $selectedRole): Builder
    {
        $query = User::query();

        if ($this->isSystemAdministrator($selectedRole)) {
            return $query;
        }

        if ($this->isDepartmentScopedRole($selectedRole)) {
            $departmentIds = $this->authorizedDepartmentIds($actor, $selectedRole) ?? [];

            return $departmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereIn('users.department_id', $departmentIds);
        }

        return $query->whereKey($actor->id);
    }

    public function positions(User $actor, Role $selectedRole): Builder
    {
        $query = Position::query();
        $departmentIds = $this->authorizedDepartmentIds($actor, $selectedRole);

        if ($departmentIds !== null) {
            $departmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereIn('positions.department_id', $departmentIds);
        }

        return $query;
    }

    public function requests(User $actor, Role $selectedRole): Builder
    {
        $query = EmployeeRequest::query();

        if ($this->isSystemAdministrator($selectedRole)) {
            return $query;
        }

        if ($selectedRole->role_name === self::DEPARTMENT_MANAGER_ROLE) {
            $departmentIds = $this->authorizedDepartmentIds($actor, $selectedRole) ?? [];

            return $departmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query
                    ->whereIn('requests.department_id', $departmentIds)
                    ->whereHas('department', fn (Builder $departmentQuery) =>
                        $departmentQuery->where('is_active', true)
                    );
        }

        if ($this->officerAuthority->isOfficerRole($selectedRole)) {
            $departmentIds = $this->authorizedDepartmentIds($actor, $selectedRole) ?? [];

            if ($departmentIds === []) {
                return $query->whereRaw('1 = 0');
            }

            return $query
                ->whereIn('requests.department_id', $departmentIds)
                ->whereHas('department', fn (Builder $departmentQuery) =>
                    $departmentQuery->where('is_active', true)
                )
                ->whereHas('tasks.workflowStep', fn (Builder $stepQuery) =>
                    $this->constrainStepToSelectedRole($stepQuery, $selectedRole)
                );
        }

        if ($selectedRole->role_name === self::FINAL_APPROVER_ROLE) {
            return $query
                ->where('requests.user_id', '!=', $actor->id)
                ->whereHas('department', fn (Builder $departmentQuery) =>
                    $departmentQuery->where('is_active', true)
                )
                ->whereHas('tasks', function (Builder $taskQuery) use ($actor, $selectedRole): void {
                    $taskQuery
                        ->where('assigned_to', $actor->id)
                        ->whereHas('workflowStep', fn (Builder $stepQuery) =>
                            $this->constrainStepToSelectedRole($stepQuery, $selectedRole)
                        );
                });
        }

        return $query->where('requests.user_id', $actor->id);
    }

    public function tasks(User $actor, Role $selectedRole): Builder
    {
        $query = Task::query()
            ->whereHas('workflowInstance', function (Builder $instanceQuery): void {
                $instanceQuery
                    ->whereHas('status', fn (Builder $statusQuery) =>
                        $statusQuery->where('value_code', 'IN_PROGRESS')
                    )
                    ->whereColumn(
                        'workflow_instances.current_step_id',
                        'tasks.workflow_step_id'
                    )
                    ->whereColumn(
                        'workflow_instances.request_id',
                        'tasks.request_id'
                    )
                    ->whereColumn(
                        'workflow_instances.workflow_version_id',
                        'tasks.workflow_version_id'
                    )
                    ->where(function (Builder $routeQuery): void {
                        $routeQuery
                            ->whereNull('workflow_instances.approval_route_id')
                            ->orWhereExists(function ($stepQuery): void {
                                $stepQuery
                                    ->selectRaw('1')
                                    ->from('workflow_steps as route_steps')
                                    ->whereColumn(
                                        'route_steps.id',
                                        'tasks.workflow_step_id'
                                    )
                                    ->whereColumn(
                                        'route_steps.approval_route_id',
                                        'workflow_instances.approval_route_id'
                                    );
                            });
                    });
            })
            ->whereHas('workflowStep', function (Builder $stepQuery) use ($selectedRole): void {
                $stepQuery
                    ->whereColumn(
                        'workflow_steps.workflow_version_id',
                        'tasks.workflow_version_id'
                    );
                $this->constrainStepToSelectedRole($stepQuery, $selectedRole);
            })
            ->whereHas('request', function (Builder $requestQuery) use ($actor): void {
                $requestQuery
                    ->where('requests.user_id', '!=', $actor->id)
                    ->whereHas('department', fn (Builder $departmentQuery) =>
                        $departmentQuery->where('is_active', true)
                    );
            });

        if (
            $this->isSystemAdministrator($selectedRole)
            || ! $this->actorCanViewInSelectedRole($actor, $selectedRole)
        ) {
            return $query->whereRaw('1 = 0');
        }

        if (
            $selectedRole->role_name === self::DEPARTMENT_MANAGER_ROLE
            || $this->officerAuthority->isOfficerRole($selectedRole)
        ) {
            $departmentIds = $this->authorizedDepartmentIds($actor, $selectedRole) ?? [];

            return $departmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('request', fn (Builder $requestQuery) =>
                    $requestQuery->whereIn('requests.department_id', $departmentIds)
                );
        }

        if ($selectedRole->role_name === self::FINAL_APPROVER_ROLE) {
            return $query->where('tasks.assigned_to', $actor->id);
        }

        $department = $actor->department;
        if (
            $selectedRole->role_name === self::EMPLOYEE_ROLE
            || ! $department
            || ! $this->managerEligibility
                ->eligibleUsersQuery($selectedRole, $department)
                ->whereKey($actor->id)
                ->exists()
        ) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('tasks.assigned_to', $actor->id)
            ->whereHas('request', fn (Builder $requestQuery) =>
                $requestQuery->where('requests.department_id', $actor->department_id)
            )
            ->whereHas('workflowStep', function (Builder $stepQuery) use ($actor, $selectedRole): void {
                $stepQuery->where(function (Builder $assigneeQuery) use ($actor, $selectedRole): void {
                    $assigneeQuery
                        ->where(function (Builder $roleQuery) use ($selectedRole): void {
                            $roleQuery
                                ->where('assignee_type', 'ROLE')
                                ->where('assigned_role_id', $selectedRole->id);
                        })
                        ->orWhere(function (Builder $directUserQuery) use ($actor, $selectedRole): void {
                            $directUserQuery
                                ->where('assignee_type', 'USER')
                                ->where('assigned_user_id', $actor->id)
                                ->where('eligibility_role_id', $selectedRole->id)
                                ->where(
                                    'eligibility_department_id',
                                    $actor->department_id
                                );
                        });
                });
            });
    }

    public function approvals(User $actor, Role $selectedRole): Builder
    {
        $requestIds = $this->requests($actor, $selectedRole)
            ->select('requests.id');

        return ApprovalAction::query()
            ->whereHas('workflowInstance', fn (Builder $instanceQuery) =>
                $instanceQuery->whereIn('request_id', $requestIds)
            );
    }

    public function activities(User $actor, Role $selectedRole): Builder
    {
        $requestIds = $this->requests($actor, $selectedRole)
            ->select('requests.id');

        return WorkflowInstanceHistory::query()
            ->whereHas('workflowInstance', fn (Builder $instanceQuery) =>
                $instanceQuery->whereIn('request_id', $requestIds)
            );
    }

    public function notifications(User $actor): Builder
    {
        return $actor->notifications()->getQuery();
    }

    public function reportRequests(User $actor, Role $selectedRole): Builder
    {
        return $this->requests($actor, $selectedRole);
    }

    public function authorizedDepartmentIds(
        User $actor,
        Role $selectedRole
    ): ?array {
        if ($this->isSystemAdministrator($selectedRole)) {
            return null;
        }

        if ($selectedRole->role_name === self::DEPARTMENT_MANAGER_ROLE) {
            return $this->managerEligibility->authorizedDepartmentIdsFor(
                $actor,
                $selectedRole
            );
        }

        if ($this->officerAuthority->isOfficerRole($selectedRole)) {
            return $this->officerAuthority->authorizedDepartmentIdsFor(
                $actor,
                $selectedRole
            );
        }

        if (
            $selectedRole->role_name === self::EMPLOYEE_ROLE
            && $actor->department_id !== null
        ) {
            return Department::query()
                ->whereKey($actor->department_id)
                ->where('is_active', true)
                ->exists()
                ? [(int) $actor->department_id]
                : [];
        }

        return [];
    }

    public function isSystemAdministrator(Role $selectedRole): bool
    {
        return $selectedRole->role_name
            === WorkflowApprovalAuthority::SYSTEM_ADMINISTRATOR_ROLE;
    }

    private function isDepartmentScopedRole(Role $role): bool
    {
        return $role->role_name === self::DEPARTMENT_MANAGER_ROLE
            || $this->officerAuthority->isOfficerRole($role);
    }

    private function actorCanViewInSelectedRole(User $actor, Role $selectedRole): bool
    {
        return (bool) $selectedRole->is_active
            && $actor->roles()
                ->where('roles.id', $selectedRole->id)
                ->where('roles.is_active', true)
                ->whereHas('permissions', fn (Builder $permissionQuery) =>
                    $permissionQuery->where('permission_name', 'approvals.view')
                )
                ->exists();
    }

    private function constrainStepToSelectedRole(
        Builder $stepQuery,
        Role $selectedRole
    ): void {
        $stepQuery->where(function (Builder $assigneeQuery) use ($selectedRole): void {
            $assigneeQuery
                ->where(function (Builder $roleQuery) use ($selectedRole): void {
                    $roleQuery
                        ->where('assignee_type', 'ROLE')
                        ->where('assigned_role_id', $selectedRole->id);
                })
                ->orWhere(function (Builder $directUserQuery) use ($selectedRole): void {
                    $directUserQuery
                        ->where('assignee_type', 'USER')
                        ->where('eligibility_role_id', $selectedRole->id);
                });
        });
    }
}
