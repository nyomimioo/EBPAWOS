<?php

namespace App\Services;

use App\Models\ApprovalAction;
use App\Models\Department;
use App\Models\OfficerWorkAllocation;
use App\Models\Position;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskAssignmentHistory;
use App\Models\User;
use App\Models\WorkflowInstanceHistory;
use App\Support\Workflow\WorkflowApprovalAuthority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

            return $query->where(function (Builder $scopeQuery) use (
                $departmentIds,
                $actor
            ): void {
                $scopeQuery->where('requests.user_id', $actor->id);
                if ($departmentIds !== []) {
                    $scopeQuery->orWhere(function (Builder $departmentQuery) use ($departmentIds): void {
                        $departmentQuery
                            ->whereIn('requests.department_id', $departmentIds)
                            ->whereHas('department', fn (Builder $query) => $query
                                ->where('is_active', true));
                    });
                }
            });
        }

        if ($this->officerAuthority->isOfficerRole($selectedRole)) {
            $tuples = $this->authorizedOfficerScopeTuples($actor, $selectedRole);
            if (
                $tuples === []
                && (
                    $selectedRole->role_name !== 'HR Officer'
                    || ! Schema::hasTable('workflow_instance_recoveries')
                )
            ) {
                return $query->where('requests.user_id', $actor->id);
            }

            return $query
                ->where(function (Builder $scopeQuery) use ($tuples, $selectedRole, $actor): void {
                    $scopeQuery->where('requests.user_id', $actor->id)
                        ->orWhere(function (Builder $authorizedQuery) use (
                            $tuples,
                            $selectedRole,
                            $actor
                        ): void {
                            $authorizedQuery
                                ->whereHas('department', fn (Builder $departmentQuery) => $departmentQuery
                                    ->where('is_active', true))
                                ->where(function (Builder $taskScopeQuery) use (
                                    $tuples,
                                    $selectedRole,
                                    $actor
                                ): void {
                                    foreach ($tuples as $tuple) {
                                        $taskScopeQuery->orWhere(function (Builder $tupleQuery) use (
                                            $tuple,
                                            $selectedRole
                                        ): void {
                                            $tupleQuery
                                                ->where('requests.department_id', $tuple['department_id'])
                                                ->where('requests.request_type_id', $tuple['request_type_id'])
                                                ->whereHas('tasks.workflowStep', function (Builder $stepQuery) use (
                                                    $tuple,
                                                    $selectedRole
                                                ): void {
                                                    $this->constrainStepToSelectedRole($stepQuery, $selectedRole);
                                                    $this->constrainStepToResponsibility($stepQuery, $tuple);
                                                });
                                        });
                                    }
                                    $this->whereRecoveredHrRequest($taskScopeQuery, $actor, $selectedRole);
                                });
                        });
                });
        }

        if ($selectedRole->role_name === self::FINAL_APPROVER_ROLE) {
            return $query
                ->where('requests.user_id', '!=', $actor->id)
                ->whereHas('department', fn (Builder $departmentQuery) => $departmentQuery->where('is_active', true)
                )
                ->whereHas('tasks', function (Builder $taskQuery) use ($actor, $selectedRole): void {
                    $taskQuery
                        ->where('assigned_to', $actor->id)
                        ->whereHas('workflowStep', fn (Builder $stepQuery) => $this->constrainStepToSelectedRole($stepQuery, $selectedRole)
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
                    ->whereHas('status', fn (Builder $statusQuery) => $statusQuery->where('value_code', 'IN_PROGRESS')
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
                            })
                            ->when(Schema::hasTable('workflow_instance_recoveries'), function (
                                Builder $query
                            ): void {
                                $query->orWhereExists(function ($recoveryQuery): void {
                                    $recoveryQuery
                                        ->selectRaw('1')
                                        ->from('workflow_instance_recoveries as task_recoveries')
                                        ->whereColumn(
                                            'task_recoveries.workflow_instance_id',
                                            'workflow_instances.id'
                                        )
                                        ->where('task_recoveries.status', 'ACTIVE')
                                        ->where(function ($stageQuery): void {
                                            $stageQuery
                                                ->where(function ($managerQuery): void {
                                                    $managerQuery
                                                        ->where('task_recoveries.current_stage', 'MANAGER')
                                                        ->whereColumn(
                                                            'task_recoveries.manager_task_id',
                                                            'tasks.id'
                                                        );
                                                })
                                                ->orWhere(function ($hrQuery): void {
                                                    $hrQuery
                                                        ->where('task_recoveries.current_stage', 'HR')
                                                        ->whereColumn(
                                                            'task_recoveries.hr_task_id',
                                                            'tasks.id'
                                                        );
                                                })
                                                ->orWhere(function ($finalQuery): void {
                                                    $finalQuery
                                                        ->where('task_recoveries.current_stage', 'FINAL')
                                                        ->whereColumn(
                                                            'task_recoveries.final_task_id',
                                                            'tasks.id'
                                                        );
                                                });
                                        });
                                });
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
                    ->whereHas('department', fn (Builder $departmentQuery) => $departmentQuery->where('is_active', true)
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
            if ($this->officerAuthority->isOfficerRole($selectedRole)) {
                $tuples = $this->authorizedOfficerScopeTuples($actor, $selectedRole);
                if (
                    $tuples === []
                    && (
                        $selectedRole->role_name !== 'HR Officer'
                        || ! Schema::hasTable('workflow_instance_recoveries')
                    )
                ) {
                    return $query->whereRaw('1 = 0');
                }

                $scopedQuery = $query
                    ->where('tasks.assigned_to', $actor->id)
                    ->where(function (Builder $scopeQuery) use (
                        $tuples,
                        $selectedRole,
                        $actor
                    ): void {
                        foreach ($tuples as $tuple) {
                            $scopeQuery->orWhere(function (Builder $tupleQuery) use (
                                $tuple,
                                $selectedRole
                            ): void {
                                $tupleQuery
                                    ->whereHas('request', fn (Builder $requestQuery) => $requestQuery
                                        ->where('requests.department_id', $tuple['department_id'])
                                        ->where('requests.request_type_id', $tuple['request_type_id']))
                                    ->whereHas('workflowStep', function (Builder $stepQuery) use (
                                        $tuple,
                                        $selectedRole
                                    ): void {
                                        $this->constrainStepToSelectedRole($stepQuery, $selectedRole);
                                        $this->constrainStepToResponsibility($stepQuery, $tuple);
                                    });
                            });
                        }

                        $this->whereRecoveredHrTask($scopeQuery, $actor, $selectedRole);
                    });

                $candidateTasks = (clone $scopedQuery)
                    ->with(['request', 'workflowStep'])
                    ->get();
                $allowedTaskIds = [];
                foreach ($candidateTasks as $candidateTask) {
                    if (
                        ! $candidateTask->workflowStep
                    ) {
                        continue;
                    }

                    if ($candidateTask->workflowStep->officer_responsibility_id === null) {
                        $allowedTaskIds[] = (int) $candidateTask->id;

                        continue;
                    }

                    if ($this->isRecoveredHrTask($candidateTask, $actor, $selectedRole)) {
                        $allowedTaskIds[] = (int) $candidateTask->id;

                        continue;
                    }

                    if (! Schema::hasTable('task_assignment_histories')) {
                        continue;
                    }

                    $history = TaskAssignmentHistory::query()
                        ->where('task_id', $candidateTask->id)
                        ->orderByDesc('id')
                        ->first();
                    if ($history && $this->isRecordedDynamicAssignmentEffective(
                        $candidateTask,
                        $history,
                        $actor,
                        $selectedRole
                    )) {
                        $allowedTaskIds[] = (int) $candidateTask->id;
                    }
                }

                return $allowedTaskIds === []
                    ? $scopedQuery->whereRaw('1 = 0')
                    : $scopedQuery->whereIn('tasks.id', $allowedTaskIds);
            }

            $departmentIds = $this->authorizedDepartmentIds($actor, $selectedRole) ?? [];

            return $departmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('request', fn (Builder $requestQuery) => $requestQuery
                    ->whereIn('requests.department_id', $departmentIds)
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
            ->whereHas('request', fn (Builder $requestQuery) => $requestQuery->where('requests.department_id', $actor->department_id)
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

    private function whereRecoveredHrRequest(
        Builder $query,
        User $actor,
        Role $selectedRole
    ): void {
        if (
            $selectedRole->role_name !== 'HR Officer'
            || ! Schema::hasTable('workflow_instance_recoveries')
        ) {
            return;
        }

        $query->orWhereExists(function ($recoveryQuery) use ($actor): void {
            $recoveryQuery
                ->selectRaw('1')
                ->from('workflow_instance_recoveries as request_recoveries')
                ->whereColumn('request_recoveries.request_id', 'requests.id')
                ->where('request_recoveries.status', 'ACTIVE')
                ->where('request_recoveries.current_stage', 'HR')
                ->where('request_recoveries.hr_assignee_id', $actor->id)
                ->where('requests.user_id', '!=', $actor->id);
        });
    }

    private function whereRecoveredHrTask(
        Builder $query,
        User $actor,
        Role $selectedRole
    ): void {
        if (
            $selectedRole->role_name !== 'HR Officer'
            || ! Schema::hasTable('workflow_instance_recoveries')
        ) {
            return;
        }

        $query->orWhereExists(function ($recoveryQuery) use ($actor): void {
            $recoveryQuery
                ->selectRaw('1')
                ->from('workflow_instance_recoveries as task_recoveries')
                ->whereColumn('task_recoveries.hr_task_id', 'tasks.id')
                ->where('task_recoveries.status', 'ACTIVE')
                ->where('task_recoveries.current_stage', 'HR')
                ->where('task_recoveries.hr_assignee_id', $actor->id);
        });
    }

    private function isRecoveredHrTask(
        Task $task,
        User $actor,
        Role $selectedRole
    ): bool {
        return $selectedRole->role_name === 'HR Officer'
            && Schema::hasTable('workflow_instance_recoveries')
            && DB::table('workflow_instance_recoveries')
                ->where('workflow_instance_id', $task->workflow_instance_id)
                ->where('hr_task_id', $task->id)
                ->where('hr_assignee_id', $actor->id)
                ->where('current_stage', 'HR')
                ->where('status', 'ACTIVE')
                ->exists();
    }

    public function approvals(User $actor, Role $selectedRole): Builder
    {
        $requestIds = $this->requests($actor, $selectedRole)
            ->select('requests.id');

        return ApprovalAction::query()
            ->whereHas('workflowInstance', fn (Builder $instanceQuery) => $instanceQuery->whereIn('request_id', $requestIds)
            );
    }

    public function activities(User $actor, Role $selectedRole): Builder
    {
        $requestIds = $this->requests($actor, $selectedRole)
            ->select('requests.id');

        return WorkflowInstanceHistory::query()
            ->whereHas('workflowInstance', fn (Builder $instanceQuery) => $instanceQuery->whereIn('request_id', $requestIds)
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
                ->whereHas('permissions', fn (Builder $permissionQuery) => $permissionQuery->where('permission_name', 'approvals.view')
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

    /**
     * @return list<array{department_id:int,request_type_id:int,responsibility_id:?int}>
     */
    private function authorizedOfficerScopeTuples(User $actor, Role $selectedRole): array
    {
        $tuples = $this->officerAuthority->authorizedScopeTuplesFor($actor, $selectedRole);

        $legacyDepartmentIds = $this->officerAuthority
            ->legacyAuthorizedDepartmentIdsFor($actor, $selectedRole);
        $activeRequestTypeIds = RequestType::query()
            ->where('is_active', true)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        foreach ($legacyDepartmentIds as $departmentId) {
            foreach ($activeRequestTypeIds as $requestTypeId) {
                $tuples[] = [
                    'department_id' => (int) $departmentId,
                    'request_type_id' => $requestTypeId,
                    'responsibility_id' => null,
                ];
            }
        }

        $assignedTasks = Task::query()
            ->where('assigned_to', $actor->id)
            ->whereHas('workflowStep', fn (Builder $stepQuery) => $this->constrainStepToSelectedRole($stepQuery, $selectedRole)
            )
            ->with(['request:id,department_id,request_type_id', 'workflowStep'])
            ->get();

        foreach ($assignedTasks as $task) {
            if (
                ! $task->request
                || ! $task->workflowStep
                || ! Schema::hasTable('task_assignment_histories')
            ) {
                continue;
            }

            $history = TaskAssignmentHistory::query()
                ->where('task_id', $task->id)
                ->orderByDesc('id')
                ->first();
            if (! $history || ! $this->isRecordedDynamicAssignmentEffective(
                $task,
                $history,
                $actor,
                $selectedRole
            )) {
                continue;
            }

            $tuples[] = [
                'department_id' => (int) $task->request->department_id,
                'request_type_id' => (int) $task->request->request_type_id,
                'responsibility_id' => $task->workflowStep->officer_responsibility_id === null
                    ? null
                    : (int) $task->workflowStep->officer_responsibility_id,
            ];
        }

        return collect($tuples)
            ->unique(fn (array $tuple): string => implode(':', [
                $tuple['department_id'],
                $tuple['request_type_id'],
                $tuple['responsibility_id'] ?? 'legacy',
            ]))
            ->values()
            ->all();
    }

    private function isRecordedDynamicAssignmentEffective(
        Task $task,
        TaskAssignmentHistory $history,
        User $actor,
        Role $selectedRole
    ): bool {
        $request = $task->request;
        $step = $task->workflowStep;
        $snapshot = $history->assignment_snapshot;
        if (
            ! $request
            || ! $step
            || ! is_array($snapshot)
            || ! in_array($history->assignment_basis, ['PRIMARY', 'ACTING'], true)
            || (int) $history->new_assigned_to !== (int) $actor->id
            || (int) $task->assigned_to !== (int) $actor->id
            || (int) $history->officer_responsibility_id
                !== (int) $step->officer_responsibility_id
            || (int) $history->request_department_id !== (int) $request->department_id
            || (int) $history->request_type_id !== (int) $request->request_type_id
            || (int) ($snapshot['assigned_user_id'] ?? 0) !== (int) $actor->id
            || ($snapshot['assignment_basis'] ?? null) !== $history->assignment_basis
            || (int) ($snapshot['officer_work_assignment_id'] ?? 0)
                !== (int) $history->officer_work_assignment_id
            || (int) ($snapshot['officer_responsibility_id'] ?? 0)
                !== (int) $history->officer_responsibility_id
            || (int) ($snapshot['request_department_id'] ?? $snapshot['department_id'] ?? 0)
                !== (int) $request->department_id
            || (int) ($snapshot['request_type_id'] ?? 0) !== (int) $request->request_type_id
            || (int) ($snapshot['workflow_instance_id'] ?? 0)
                !== (int) $task->workflow_instance_id
            || (int) ($snapshot['workflow_version_id'] ?? 0)
                !== (int) $task->workflow_version_id
            || (int) ($snapshot['workflow_step_id'] ?? 0) !== (int) $task->workflow_step_id
            || (int) ($snapshot['officer_acting_work_assignment_id'] ?? 0)
                !== (int) ($history->officer_acting_work_assignment_id ?? 0)
        ) {
            return false;
        }

        $allocationId = (int) $history->officer_work_assignment_id;
        $responsibilityId = (int) $step->officer_responsibility_id;
        if ($allocationId < 1 || $responsibilityId < 1) {
            return false;
        }

        $allocation = OfficerWorkAllocation::query()
            ->with([
                'responsibility.requestTypes',
                'officer.accountStatus.category',
                'scopes.department',
                'scopes.requestType',
            ])
            ->find($allocationId);
        $allocationSourceDepartmentId = $allocation
            ? $this->officerAuthority->allocationScopeDepartmentIdForRequest(
                $allocation,
                $selectedRole,
                $responsibilityId,
                (int) $request->department_id,
                (int) $request->request_type_id,
                false
            )
            : null;
        if (
            ! $allocation
            || (int) $allocation->responsibility_id !== $responsibilityId
            || (int) $allocation->officer_role_id !== (int) $selectedRole->id
            || $allocationSourceDepartmentId === null
        ) {
            return false;
        }

        if ($history->assignment_basis === 'PRIMARY') {
            return $allocation->designation === 'PRIMARY'
                && (int) $allocation->officer_user_id === (int) $actor->id
                && $history->officer_acting_work_assignment_id === null;
        }

        return $history->officer_acting_work_assignment_id !== null
            && $this->officerAuthority->isEffectiveActingAllocation(
                (int) $history->officer_acting_work_assignment_id,
                $actor,
                $selectedRole,
                (int) $allocation->id,
                $responsibilityId,
                (int) $request->department_id,
                (int) $request->request_type_id
            );
    }

    /**
     * @param  array{responsibility_id:?int}  $tuple
     */
    private function constrainStepToResponsibility(
        Builder $stepQuery,
        array $tuple
    ): void {
        if (! Schema::hasColumn('workflow_steps', 'officer_responsibility_id')) {
            return;
        }

        if ($tuple['responsibility_id'] === null) {
            $stepQuery->whereNull('workflow_steps.officer_responsibility_id');

            return;
        }

        $stepQuery->where(
            'workflow_steps.officer_responsibility_id',
            $tuple['responsibility_id']
        );
    }
}
