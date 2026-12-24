<?php

namespace App\Services;

use App\Contracts\NotificationServiceInterface;
use App\Filters\TaskFilter;
use App\Models\ApprovalAction;
use App\Models\ApprovalRoute;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\LookupValue;
use App\Models\OfficerWorkAllocation;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestFormField;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskAssignmentHistory;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowInstance;
use App\Models\WorkflowInstanceRecovery;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use App\Support\RequestForms\ComputedFieldCalculatorRegistry;
use App\Support\Workflow\WorkflowApprovalAuthority;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WorkflowExecutionService
{
    public function __construct(
        private readonly WorkflowStepAssigneeResolver $assigneeResolver,
        private readonly WorkflowStepAssigneeEligibility $eligibility,
        private readonly OfficerActingAuthorityResolver $officerAuthority,
        private readonly SelectedRoleContext $selectedRoleContext,
        private readonly DataAccessScopeService $dataAccessScope,
        private readonly NotificationServiceInterface $notifications,
        private readonly RequestResubmissionSchemaResolver $resubmissionSchemaResolver,
        private readonly AnnualLeaveBalanceService $annualLeaveBalanceService
    ) {}

    public function actionableTasksFor(
        User $actor,
        Role $selectedRole,
        array $filters = []
    ): LengthAwarePaginator {
        return (new TaskFilter)->paginate(
            $this->actionableTasksQuery($actor, $selectedRole),
            $filters,
            25
        );
    }

    public function actionableTaskFilterOptionsFor(User $actor, Role $selectedRole): array
    {
        $tasks = $this->actionableTasksQuery($actor, $selectedRole);
        $statusIds = (clone $tasks)->distinct()->pluck('tasks.status_id');
        $assigneeIds = (clone $tasks)
            ->whereNotNull('tasks.assigned_to')
            ->distinct()
            ->pluck('tasks.assigned_to');
        $workflowVersionIds = (clone $tasks)
            ->distinct()
            ->pluck('tasks.workflow_version_id');
        $workflowStepIds = (clone $tasks)
            ->distinct()
            ->pluck('tasks.workflow_step_id');
        $workflowIds = WorkflowVersion::query()
            ->whereIn('id', $workflowVersionIds)
            ->distinct()
            ->pluck('workflow_id');
        $stepAssignments = WorkflowStep::query()
            ->whereIn('id', $workflowStepIds)
            ->get(['assigned_role_id', 'eligibility_role_id']);
        $roleIds = $stepAssignments
            ->flatMap(fn (WorkflowStep $step) => [
                $step->assigned_role_id,
                $step->eligibility_role_id,
            ])
            ->filter()
            ->unique()
            ->values();

        return [
            'statuses' => LookupValue::query()
                ->whereIn('id', $statusIds)
                ->orderBy('sort_order')
                ->get(['id', 'label']),
            'roles' => Role::query()
                ->where('is_active', true)
                ->whereIn('id', $roleIds)
                ->orderBy('role_name')
                ->get(['id', 'role_name']),
            'assignees' => User::query()
                ->whereIn('id', $assigneeIds)
                ->orderBy('name')
                ->get(['id', 'name']),
            'workflows' => Workflow::query()
                ->whereIn('id', $workflowIds)
                ->orderBy('workflow_name')
                ->get(['id', 'workflow_name']),
        ];
    }

    private function actionableTasksQuery(User $actor, Role $selectedRole): Builder
    {
        $openStatusIds = $this->lookupIds('TASK_STATUS', ['PENDING', 'IN_PROGRESS']);

        return $this->dataAccessScope
            ->tasks($actor, $selectedRole)
            ->with(['request.requestType', 'workflowStep.assignedRole', 'workflowStep.eligibilityRole'])
            ->whereIn('tasks.status_id', $openStatusIds);
    }

    public function assertCanView(Task $task, User $actor, HttpRequest $request): void
    {
        $role = $this->selectedRoleContext->currentRole($actor, $request);
        if (! $role) {
            throw new AuthorizationException('Select an active role before viewing approval tasks.');
        }

        $this->authorizeTask($task, $actor, $role, 'approvals.view');
    }

    public function reassignPendingOfficerTask(
        int $taskId,
        string $reason,
        User $actor,
        HttpRequest $request
    ): Task {
        $selectedRole = $this->selectedRoleContext->currentRole($actor, $request);
        if (
            ! $selectedRole
            || $selectedRole->role_name !== WorkflowApprovalAuthority::SYSTEM_ADMINISTRATOR_ROLE
            || ! $actor->hasPermission('officer-work-allocations.manage-non-hr')
        ) {
            throw new AuthorizationException(
                'Select the System Administrator role with Officer allocation management permission to reassign this task.'
            );
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required to reassign a pending Officer task.',
            ]);
        }
        $ipAddress = $request->ip();

        return DB::transaction(function () use ($taskId, $reason, $actor, $ipAddress): Task {
            $task = Task::query()
                ->lockForUpdate()
                ->findOrFail($taskId);
            $instance = WorkflowInstance::query()
                ->lockForUpdate()
                ->findOrFail($task->workflow_instance_id);
            $employeeRequest = EmployeeRequest::query()
                ->lockForUpdate()
                ->findOrFail($task->request_id);
            $task->load(['workflowStep.assignedRole', 'workflowStep.eligibilityRole']);
            $instance->load('status');
            $employeeRequest->load(['user', 'requestType']);

            $this->assertTaskIsCurrent($task, $instance, $employeeRequest);
            $step = $task->workflowStep;
            if (! $step || $step->officer_responsibility_id === null) {
                throw ValidationException::withMessages([
                    'task' => 'Only tasks configured with a dynamic Officer responsibility can be reassigned here.',
                ]);
            }

            $stepRole = $step->assignee_type === 'ROLE'
                ? $step->assignedRole
                : $step->eligibilityRole;
            if (! $stepRole || ! $this->officerAuthority->isOfficerRole($stepRole)) {
                throw ValidationException::withMessages([
                    'task' => 'The current workflow step is not configured for an Officer role.',
                ]);
            }

            $openStatusIds = $this->lookupIds('TASK_STATUS', ['PENDING', 'IN_PROGRESS']);
            if (! in_array((int) $task->status_id, $openStatusIds, true)) {
                throw ValidationException::withMessages([
                    'task' => 'Only a pending or in-progress task can be reassigned.',
                ]);
            }

            $activeTaskIds = Task::query()
                ->where('workflow_instance_id', $instance->id)
                ->where('workflow_step_id', $task->workflow_step_id)
                ->whereIn('status_id', $openStatusIds)
                ->lockForUpdate()
                ->pluck('id');
            if ($activeTaskIds->count() !== 1 || (int) $activeTaskIds->first() !== (int) $task->id) {
                throw ValidationException::withMessages([
                    'task' => 'The current workflow step does not have one unique pending task.',
                ]);
            }

            $assignee = $this->assigneeResolver->resolveWithProvenance(
                $step,
                $employeeRequest->user,
                true,
                $employeeRequest->requestType
            );
            if ($assignee->allocationId === null || $assignee->responsibilityId === null) {
                throw ValidationException::withMessages([
                    'task' => 'A dynamic Officer allocation is required to reassign this task.',
                ]);
            }

            $previousAssigneeId = $task->assigned_to;
            $assignedAt = Carbon::now();
            app(TaskAssignmentHistoryWriter::class)->recordReassignment(
                $task,
                $employeeRequest,
                $instance,
                $step,
                $actor,
                $assignee,
                $assignedAt,
                $reason
            );
            DB::table('tasks')
                ->where('id', $task->id)
                ->update(['assigned_to' => $assignee->user->id]);
            $task->assigned_to = $assignee->user->id;

            AuditLog::query()->create([
                'user_id' => $actor->id,
                'action' => 'DYNAMIC_OFFICER_TASK_REASSIGNED',
                'module' => 'OFFICER_WORK_ALLOCATION',
                'description' => json_encode([
                    'task_id' => $task->id,
                    'previous_assigned_to' => $previousAssigneeId,
                    'new_assigned_to' => $assignee->user->id,
                    'allocation_id' => $assignee->allocationId,
                    'acting_allocation_id' => $assignee->actingAllocationId,
                    'responsibility_id' => $assignee->responsibilityId,
                    'assignment_basis' => $assignee->basis,
                    'reason' => $reason,
                ], JSON_THROW_ON_ERROR),
                'target_type' => Task::class,
                'target_id' => $task->id,
                'ip_address' => $ipAddress,
            ]);

            if ((int) $previousAssigneeId !== (int) $assignee->user->id) {
                $this->notifications->createForUserWithSystemMessage(
                    $assignee->user,
                    'TASK_ASSIGNED',
                    'TASK_ASSIGNED',
                    ['reference' => $employeeRequest->reference_number],
                    Task::class,
                    (int) $task->id
                );
            }

            return $task->refresh();
        });
    }

    public function recoverPendingLeaveRequest(
        int $requestId,
        string $reason,
        User $actor,
        Role $selectedRole,
        string $ipAddress
    ): Task {
        if (! Schema::hasTable('workflow_instance_recoveries')) {
            throw ValidationException::withMessages([
                'request' => 'Apply the workflow recovery migration before starting a recovery.',
            ]);
        }

        $actor->loadMissing('accountStatus.category');
        if (
            $actor->accountStatus?->value_code !== 'ACTIVE'
            || ! $actor->accountStatus?->is_active
            || $actor->accountStatus?->category?->category_code !== 'ACCOUNT_STATUS'
            || ! $actor->accountStatus?->category?->is_active
            ||
            $selectedRole->role_name !== WorkflowApprovalAuthority::SYSTEM_ADMINISTRATOR_ROLE
            || ! $selectedRole->is_active
            || ! $actor->roles()
                ->where('roles.id', $selectedRole->id)
                ->where('roles.is_active', true)
                ->whereHas('permissions', fn (Builder $permissions) => $permissions
                    ->where('permission_name', 'workflows.update'))
                ->exists()
        ) {
            throw new AuthorizationException(
                'Select the System Administrator role with workflow update permission to recover a request.'
            );
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required to recover a workflow approval sequence.',
            ]);
        }

        return DB::transaction(function () use (
            $requestId,
            $reason,
            $actor,
            $selectedRole,
            $ipAddress
        ): Task {
            $employeeRequest = EmployeeRequest::query()
                ->with([
                    'user.roles',
                    'user.accountStatus.category',
                    'requestType',
                    'submittedRole',
                    'status',
                    'department',
                ])
                ->lockForUpdate()
                ->findOrFail($requestId);
            $instance = WorkflowInstance::query()
                ->where('request_id', $employeeRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $employeeRequest->requestType?->type_name !== 'Leave Request'
                || ! $employeeRequest->department?->is_active
                || $employeeRequest->status?->value_code !== 'SUBMITTED'
                || $instance->status?->value_code !== 'IN_PROGRESS'
                || (int) $instance->workflow_version_id < 1
                || $instance->approval_route_id === null
            ) {
                throw ValidationException::withMessages([
                    'request' => 'Only a submitted Leave Request on an active pinned workflow can be recovered.',
                ]);
            }

            if (WorkflowInstanceRecovery::query()
                ->where('workflow_instance_id', $instance->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'request' => 'This workflow instance already has a recovery record.',
                ]);
            }

            $requester = $employeeRequest->user;
            if (
                ! $requester
                || $requester->accountStatus?->value_code !== 'ACTIVE'
                || ! $requester->accountStatus?->is_active
                || $requester->accountStatus?->category?->category_code !== 'ACCOUNT_STATUS'
            ) {
                throw ValidationException::withMessages([
                    'request' => 'The requester must be an active employee before recovery.',
                ]);
            }

            $activeRoleNames = $requester->roles
                ->where('is_active', true)
                ->pluck('role_name')
                ->all();
            $isDepartmentManager = in_array('Department Manager', $activeRoleNames, true);
            $isHrOfficer = in_array('HR Officer', $activeRoleNames, true);
            $isOtherOfficer = collect($activeRoleNames)->contains(
                fn (string $roleName): bool => in_array(
                    $roleName,
                    ['Finance Officer', 'IT Officer'],
                    true
                )
            );

            if ($isHrOfficer) {
                throw ValidationException::withMessages([
                    'request' => 'HR Officer leave requests remain on their approved direct-to-Final path.',
                ]);
            }
            if ($isOtherOfficer) {
                throw ValidationException::withMessages([
                    'request' => 'This Officer request must retain its existing approved submission path.',
                ]);
            }
            if (
                ! $isDepartmentManager
                && ! in_array('Employee/Requester', $activeRoleNames, true)
            ) {
                throw ValidationException::withMessages([
                    'request' => 'Only a regular employee or Department Manager leave request can use this recovery path.',
                ]);
            }

            $currentTask = Task::query()
                ->with(['workflowStep.assignedRole'])
                ->where('workflow_instance_id', $instance->id)
                ->where('workflow_step_id', $instance->current_step_id)
                ->whereIn('status_id', $this->lookupIds('TASK_STATUS', ['PENDING', 'IN_PROGRESS']))
                ->lockForUpdate()
                ->first();
            $allTaskCount = Task::query()
                ->where('workflow_instance_id', $instance->id)
                ->count();

            if (
                ! $currentTask
                || (int) $currentTask->status_id !== $this->lookupId('TASK_STATUS', 'PENDING')
                || $allTaskCount !== 1
                || $currentTask->workflowStep?->assignedRole?->role_name !== 'Final Approver'
                || ! $currentTask->workflowStep?->assignedRole?->is_active
                || (int) $currentTask->workflow_version_id !== (int) $instance->workflow_version_id
                || ApprovalAction::query()->where('workflow_instance_id', $instance->id)->exists()
            ) {
                throw ValidationException::withMessages([
                    'request' => 'Recovery is limited to an untouched, single pending Final Approver task.',
                ]);
            }

            $requesterDepartmentManagerRole = Role::query()
                ->where('role_name', 'Department Manager')
                ->where('is_active', true)
                ->first();
            $hrRole = Role::query()
                ->where('role_name', 'HR Officer')
                ->where('is_active', true)
                ->first();

            if (! $requesterDepartmentManagerRole || ! $hrRole) {
                throw ValidationException::withMessages([
                    'workflow' => 'Active Department Manager and HR Officer roles are required for recovery.',
                ]);
            }

            $hrSteps = WorkflowStep::query()
                ->with(['assignedRole', 'officerResponsibility.requestTypes'])
                ->where('workflow_version_id', $instance->workflow_version_id)
                ->where('assignee_type', 'ROLE')
                ->whereHas('assignedRole', fn (Builder $query) => $query
                    ->where('role_name', 'HR Officer')
                    ->where('is_active', true))
                ->whereHas('officerResponsibility', fn (Builder $query) => $query
                    ->where('code', 'HR_LEAVE')
                    ->where('is_active', true)
                    ->whereHas('requestTypes', fn (Builder $types) => $types
                        ->whereKey($employeeRequest->request_type_id)
                        ->where('request_types.is_active', true)))
                ->orderBy('step_order')
                ->get();

            $recoveryPath = $hrSteps->map(function (WorkflowStep $hrStep) use (
                $instance,
                $requesterDepartmentManagerRole
            ): ?array {
                $managerStep = WorkflowStep::query()
                    ->with('assignedRole')
                    ->where('workflow_version_id', $instance->workflow_version_id)
                    ->where('approval_route_id', $hrStep->approval_route_id)
                    ->where('route_step_order', '<', $hrStep->route_step_order)
                    ->where('assignee_type', 'ROLE')
                    ->whereHas('assignedRole', fn (Builder $query) => $query
                        ->whereKey($requesterDepartmentManagerRole->id)
                        ->where('is_active', true))
                    ->orderByDesc('route_step_order')
                    ->first();
                $routeStepCount = WorkflowStep::query()
                    ->where('workflow_version_id', $instance->workflow_version_id)
                    ->where('approval_route_id', $hrStep->approval_route_id)
                    ->count();

                if (
                    ! $managerStep
                    || $routeStepCount !== 2
                    || (int) $managerStep->route_step_order !== 1
                    || (int) $hrStep->route_step_order !== 2
                ) {
                    return null;
                }

                return ['manager' => $managerStep, 'hr' => $hrStep];
            })->filter()->values();

            if ($recoveryPath->count() !== 1) {
                $durationDays = $this->leaveDurationDays($employeeRequest);
                if (
                    $recoveryPath->isEmpty()
                    && $employeeRequest->submittedRole?->role_name === 'Employee/Requester'
                    && $durationDays !== null
                    && $durationDays >= 1
                    && $durationDays <= 3
                ) {
                    return $this->recoverShortEmployeeLeaveToManager(
                        $employeeRequest,
                        $instance,
                        $currentTask,
                        $currentTask->workflowStep,
                        $requesterDepartmentManagerRole,
                        $requester,
                        $actor,
                        $selectedRole,
                        $reason,
                        $ipAddress
                    );
                }

                throw ValidationException::withMessages([
                    'workflow' => 'The pinned workflow must contain one unambiguous Department Manager then HR Leave Request path.',
                ]);
            }

            $managerStep = $recoveryPath->first()['manager'];
            $hrStep = $recoveryPath->first()['hr'];
            $finalStep = $currentTask->workflowStep;

            if (
                (int) $finalStep->workflow_version_id !== (int) $instance->workflow_version_id
                || $finalStep->assignee_type !== 'ROLE'
                || (int) $finalStep->assigned_role_id !== (int) Role::query()
                    ->where('role_name', 'Final Approver')
                    ->where('is_active', true)
                    ->value('id')
            ) {
                throw ValidationException::withMessages([
                    'workflow' => 'The existing pending task is not a valid Final Approver stage.',
                ]);
            }

            $managerAssignee = $this->assigneeResolver->resolveWithProvenance(
                $managerStep,
                $requester,
                true,
                $employeeRequest->requestType
            );
            if (
                (int) $managerAssignee->user->id === (int) $requester->id
                || ($isDepartmentManager && $managerAssignee->basis !== 'ACTING')
            ) {
                throw ValidationException::withMessages([
                    'workflow' => 'A Department Manager requester requires a distinct, formally assigned Acting Department Manager.',
                ]);
            }

            $hrAuthority = $this->resolveRecoveryHrAuthority(
                $hrStep,
                $employeeRequest,
                true
            );
            $holdStatusId = $this->lookupId('TASK_STATUS', 'ON_HOLD');
            $oldTaskStatusId = (int) $currentTask->status_id;
            $now = Carbon::now();

            $recovery = WorkflowInstanceRecovery::query()->create([
                'workflow_instance_id' => $instance->id,
                'request_id' => $employeeRequest->id,
                'workflow_version_id' => $instance->workflow_version_id,
                'original_approval_route_id' => $instance->approval_route_id,
                'recovery_approval_route_id' => $instance->approval_route_id,
                'manager_step_id' => $managerStep->id,
                'hr_step_id' => $hrStep->id,
                'final_step_id' => $finalStep->id,
                'final_task_id' => $currentTask->id,
                'final_assignee_id' => $currentTask->assigned_to,
                'manager_assignee_id' => $managerAssignee->user->id,
                'manager_assignment_basis' => $managerAssignee->basis,
                'hr_assignee_id' => $hrAuthority['assignee']->user->id,
                'hr_allocation_id' => $hrAuthority['assignee']->allocationId,
                'hr_source_department_id' => $hrAuthority['source_department_id'],
                'current_stage' => 'MANAGER',
                'completion_stage' => 'FINAL',
                'status' => 'ACTIVE',
                'reason' => $reason,
                'initiated_by' => $actor->id,
                'initiated_role_id' => $selectedRole->id,
            ]);

            $currentTask->update([
                'status_id' => $holdStatusId,
                'updated_at' => $now,
            ]);
            DB::table('task_status_histories')->insert([
                'task_id' => $currentTask->id,
                'old_status_id' => $oldTaskStatusId,
                'new_status_id' => $holdStatusId,
                'changed_by' => $actor->id,
                'comment' => "Held by approval-sequence recovery {$recovery->id}: {$reason}",
                'changed_at' => $now,
            ]);

            $instance->update(['current_step_id' => $managerStep->id]);
            $oldRequestStatusId = $employeeRequest->status_id;
            $employeeRequest->update([
                'status_id' => $this->statusForStep($managerStep),
            ]);
            DB::table('request_status_histories')->insert([
                'request_id' => $employeeRequest->id,
                'old_status_id' => $oldRequestStatusId,
                'new_status_id' => $employeeRequest->status_id,
                'changed_by' => $actor->id,
                'comment' => "Approval sequence recovery {$recovery->id}: {$reason}",
                'changed_at' => $now,
            ]);

            $managerTask = $this->createTask(
                $instance,
                $employeeRequest,
                $managerStep,
                $managerAssignee,
                $actor,
                $now
            );
            $recovery->update(['manager_task_id' => $managerTask->id]);

            $description = json_encode([
                'recovery_id' => $recovery->id,
                'reason' => $reason,
                'original_workflow_version_id' => $instance->workflow_version_id,
                'original_approval_route_id' => $instance->approval_route_id,
                'held_final_task_id' => $currentTask->id,
                'manager_task_id' => $managerTask->id,
                'manager_assignee_id' => $managerAssignee->user->id,
                'manager_assignment_basis' => $managerAssignee->basis,
                'hr_assignee_id' => $hrAuthority['assignee']->user->id,
                'hr_allocation_id' => $hrAuthority['assignee']->allocationId,
                'hr_source_department_id' => $hrAuthority['source_department_id'],
                'initiated_role_id' => $selectedRole->id,
            ], JSON_THROW_ON_ERROR);

            $this->recordRecoveryEvent(
                $instance,
                $employeeRequest,
                $actor,
                'APPROVAL_SEQUENCE_RECOVERY_STARTED',
                $finalStep->id,
                $managerStep->id,
                $description,
                $ipAddress
            );

            $this->notifications->createForUserWithSystemMessage(
                $managerAssignee->user,
                'TASK_ASSIGNED',
                'TASK_ASSIGNED',
                ['reference' => $employeeRequest->reference_number],
                Task::class,
                (int) $managerTask->id
            );

            return $managerTask;
        });
    }

    public function act(
        int $taskId,
        string $actionCode,
        ?string $comments,
        User $actor,
        HttpRequest $request
    ): Task {
        if (! in_array($actionCode, ['APPROVE', 'REJECT', 'RETURN'], true)) {
            throw new \InvalidArgumentException('Unsupported workflow task action.');
        }

        $role = $this->selectedRoleContext->currentRole($actor, $request);
        if (! $role) {
            throw new AuthorizationException('Select an active role before acting on approval tasks.');
        }

        if (in_array($actionCode, ['REJECT', 'RETURN'], true) && trim((string) $comments) === '') {
            throw ValidationException::withMessages([
                'comments' => 'A reason is required for rejection or return.',
            ]);
        }

        return DB::transaction(function () use (
            $taskId,
            $actionCode,
            $comments,
            $actor,
            $role,
            $request
        ): Task {
            $task = Task::query()->lockForUpdate()->findOrFail($taskId);
            $instance = WorkflowInstance::query()
                ->lockForUpdate()
                ->findOrFail($task->workflow_instance_id);
            $employeeRequest = EmployeeRequest::query()
                ->lockForUpdate()
                ->findOrFail($task->request_id);
            $recovery = Schema::hasTable('workflow_instance_recoveries')
                ? WorkflowInstanceRecovery::query()
                    ->where('workflow_instance_id', $instance->id)
                    ->lockForUpdate()
                    ->first()
                : null;

            $this->assertTaskIsCurrent($task, $instance, $employeeRequest);
            $this->authorizeTask($task, $actor, $role, 'approvals.'.strtolower($actionCode));

            if ($actionCode === 'APPROVE') {
                $employeeRequest->loadMissing(['requestType', 'user']);
                if ($employeeRequest->requestType?->type_name === 'Leave Request') {
                    $requester = User::query()
                        ->lockForUpdate()
                        ->findOrFail($employeeRequest->user_id);
                    $this->annualLeaveBalanceService->assertRequestWithinBalance(
                        $requester,
                        $employeeRequest->request_data ?? []
                    );
                }
            }

            $existingAction = ApprovalAction::query()->where('task_id', $task->id)->exists();
            if ($existingAction) {
                throw ValidationException::withMessages([
                    'task' => 'This task has already been acted on.',
                ]);
            }

            $activeTaskIds = Task::query()
                ->where('workflow_instance_id', $instance->id)
                ->where('workflow_step_id', $task->workflow_step_id)
                ->whereIn('status_id', $this->lookupIds('TASK_STATUS', ['PENDING', 'IN_PROGRESS']))
                ->lockForUpdate()
                ->pluck('id');

            if ($activeTaskIds->count() !== 1 || (int) $activeTaskIds->first() !== (int) $task->id) {
                throw ValidationException::withMessages([
                    'task' => 'The current workflow step does not have one unique active task.',
                ]);
            }

            $now = Carbon::now();
            $actionId = $this->lookupId('APPROVAL_ACTION', $actionCode);
            $completedStatusId = $this->lookupId('TASK_STATUS', 'COMPLETED');
            $oldTaskStatusId = $task->status_id;

            DB::table('approval_actions')->insert([
                'workflow_instance_id' => $instance->id,
                'workflow_version_id' => $instance->workflow_version_id,
                'workflow_step_id' => $task->workflow_step_id,
                'acted_by' => $actor->id,
                'action_id' => $actionId,
                'comments' => $comments,
                'acted_at' => $now,
                'task_id' => $task->id,
                'selected_role_id' => $role->id,
                'department_manager_assignment_id' => $this->actingManagerAssignmentId(
                    $task,
                    $actor,
                    $role
                ),
            ]);

            $task->update([
                'status_id' => $completedStatusId,
                'completed_at' => $now,
            ]);

            DB::table('task_status_histories')->insert([
                'task_id' => $task->id,
                'old_status_id' => $oldTaskStatusId,
                'new_status_id' => $completedStatusId,
                'changed_by' => $actor->id,
                'comment' => $actionCode.($comments ? ': '.$comments : ''),
                'changed_at' => $now,
            ]);

            $fromStepId = $task->workflow_step_id;
            $toStep = null;
            $oldRequestStatusId = $employeeRequest->status_id;

            if ($actionCode === 'APPROVE') {
                if ($recovery?->status === 'ACTIVE') {
                    $toStep = $this->advanceRecoveredSequence(
                        $recovery,
                        $task,
                        $instance,
                        $employeeRequest,
                        $actor,
                        $now,
                        $request->ip()
                    );
                } else {
                    $currentStep = $task->workflowStep;
                    $routeId = $instance->approval_route_id ?? $currentStep?->approval_route_id;
                    $nextStepQuery = WorkflowStep::query()
                        ->where('workflow_version_id', $instance->workflow_version_id);

                    if ($routeId !== null && $currentStep?->route_step_order !== null) {
                        $nextStep = $nextStepQuery
                            ->where('approval_route_id', $routeId)
                            ->where('route_step_order', '>', $currentStep->route_step_order)
                            ->orderBy('route_step_order')
                            ->first();
                    } else {
                        $nextStep = $nextStepQuery
                            ->where('step_order', '>', $currentStep?->step_order ?? 0)
                            ->orderBy('step_order')
                            ->first();
                    }

                    $toStep = $nextStep;
                    if ($toStep) {
                        $nextAssignee = $this->assigneeResolver->resolveWithProvenance(
                            $toStep,
                            $employeeRequest->user,
                            true,
                            $employeeRequest->requestType
                        );
                        $instance->update([
                            'current_step_id' => $toStep->id,
                            'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'IN_PROGRESS'),
                        ]);
                        $employeeRequest->update([
                            'status_id' => $this->statusForStep($toStep),
                        ]);
                        $nextTask = $this->createTask($instance, $employeeRequest, $toStep, $nextAssignee, $actor, $now);
                        $this->notifications->createForUserWithSystemMessage(
                            $nextAssignee->user,
                            'TASK_ASSIGNED',
                            'TASK_ASSIGNED',
                            ['reference' => $employeeRequest->reference_number],
                            Task::class,
                            (int) $nextTask->id
                        );
                    } else {
                        $instance->update([
                            'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'COMPLETED'),
                            'completed_at' => $now,
                        ]);
                        $employeeRequest->update([
                            'status_id' => $this->lookupId('REQUEST_STATUS', 'APPROVED'),
                        ]);
                        $this->notifyRequestOwner(
                            $employeeRequest,
                            'REQUEST_APPROVED',
                            'REQUEST_APPROVED',
                            ['reference' => $employeeRequest->reference_number]
                        );
                    }
                }
            } elseif ($actionCode === 'REJECT') {
                $instance->update([
                    'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'REJECTED'),
                    'completed_at' => $now,
                ]);
                $employeeRequest->update([
                    'status_id' => $this->lookupId('REQUEST_STATUS', 'REJECTED'),
                ]);
                $this->notifyRequestOwner(
                    $employeeRequest,
                    'REQUEST_REJECTED',
                    'REQUEST_REJECTED',
                    [
                        'reference' => $employeeRequest->reference_number,
                        'reason' => (string) $comments,
                    ]
                );
            } else {
                $instance->update([
                    'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'WAITING_FOR_REQUESTER'),
                ]);
                $employeeRequest->update([
                    'status_id' => $this->lookupId('REQUEST_STATUS', 'RETURNED'),
                ]);
                $this->notifyRequestOwner(
                    $employeeRequest,
                    'REQUEST_RETURNED',
                    'REQUEST_RETURNED',
                    [
                        'reference' => $employeeRequest->reference_number,
                        'reason' => (string) $comments,
                    ]
                );
            }

            if ($recovery?->status === 'ACTIVE' && $actionCode !== 'APPROVE') {
                $recovery->update([
                    'status' => 'STOPPED',
                    'completed_at' => $now,
                ]);
                $this->recordRecoveryEvent(
                    $instance,
                    $employeeRequest,
                    $actor,
                    'APPROVAL_SEQUENCE_RECOVERY_STOPPED',
                    $task->workflow_step_id,
                    null,
                    json_encode([
                        'recovery_id' => $recovery->id,
                        'reason' => $comments,
                        'final_task_id' => $recovery->final_task_id,
                        'final_task_status' => 'ON_HOLD',
                    ], JSON_THROW_ON_ERROR),
                    $request->ip()
                );
            }

            $newRequestStatusId = $employeeRequest->status_id;
            if ((int) $oldRequestStatusId !== (int) $newRequestStatusId) {
                DB::table('request_status_histories')->insert([
                    'request_id' => $employeeRequest->id,
                    'old_status_id' => $oldRequestStatusId,
                    'new_status_id' => $newRequestStatusId,
                    'changed_by' => $actor->id,
                    'comment' => $actionCode.($comments ? ': '.$comments : ''),
                    'changed_at' => $now,
                ]);
            }

            DB::table('workflow_instance_histories')->insert([
                'workflow_instance_id' => $instance->id,
                'workflow_version_id' => $instance->workflow_version_id,
                'event_type' => $actionCode,
                'from_step_id' => $fromStepId,
                'to_step_id' => $toStep?->id,
                'performed_by' => $actor->id,
                'description' => $this->historyDescription($actionCode, $task, $actor, $role, $comments),
                'created_at' => $now,
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => $actor->id,
                'action' => 'WORKFLOW_TASK_'.$actionCode,
                'module' => 'APPROVAL',
                'description' => $this->historyDescription($actionCode, $task, $actor, $role, $comments),
                'target_type' => Task::class,
                'target_id' => $task->id,
                'ip_address' => $request->ip(),
                'created_at' => $now,
            ]);

            return $task->fresh();
        });
    }

    public function resubmit(
        EmployeeRequest $requestItem,
        array $data,
        User $actor,
        string $ipAddress
    ): Task {
        if ((int) $requestItem->user_id !== (int) $actor->id || ! $actor->can('requests.resubmit')) {
            throw new AuthorizationException('Only the request owner may resubmit a returned request.');
        }

        return DB::transaction(function () use ($requestItem, $data, $actor, $ipAddress): Task {
            $lockedRequest = EmployeeRequest::query()->lockForUpdate()->findOrFail($requestItem->id);
            $instance = WorkflowInstance::query()
                ->where('request_id', $lockedRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $instance->status?->value_code !== 'WAITING_FOR_REQUESTER'
                || $lockedRequest->status?->value_code !== 'RETURNED'
                || (int) $lockedRequest->user_id !== (int) $actor->id
            ) {
                throw ValidationException::withMessages([
                    'request' => 'Only a returned request owned by you can be resubmitted.',
                ]);
            }

            $step = WorkflowStep::query()
                ->whereKey($instance->current_step_id)
                ->where('workflow_version_id', $instance->workflow_version_id)
                ->firstOrFail();
            $lastReturn = ApprovalAction::query()
                ->where('workflow_instance_id', $instance->id)
                ->where('workflow_step_id', $step->id)
                ->whereHas('action', fn ($query) => $query->where('value_code', 'RETURN'))
                ->latest('acted_at')
                ->first();

            if (! $lastReturn) {
                throw ValidationException::withMessages([
                    'request' => 'The current workflow step has no recorded return action.',
                ]);
            }

            $openTaskExists = Task::query()
                ->where('workflow_instance_id', $instance->id)
                ->whereIn('status_id', $this->lookupIds('TASK_STATUS', ['PENDING', 'IN_PROGRESS']))
                ->lockForUpdate()
                ->exists();
            if ($openTaskExists) {
                throw ValidationException::withMessages([
                    'request' => 'The returned workflow still has an active task.',
                ]);
            }

            if ((int) $data['request_type_id'] !== (int) $lockedRequest->request_type_id) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'A returned request cannot change its request type.',
                ]);
            }

            $schemaResolution = $this->resubmissionSchemaResolver->resolve($lockedRequest);
            $data['request_data'] = $this->resubmissionSchemaResolver
                ->validateRequestData(
                    $schemaResolution,
                    $data['request_data'] ?? null,
                    $lockedRequest->user
                );
            $lockedRequest->loadMissing('requestType');
            if ($lockedRequest->requestType?->type_name === 'Leave Request') {
                $requester = User::query()
                    ->lockForUpdate()
                    ->findOrFail($lockedRequest->user_id);
                $this->annualLeaveBalanceService->assertRequestWithinBalance(
                    $requester,
                    $data['request_data']
                );
            }

            $assignee = $this->assigneeResolver->resolveWithProvenance(
                $step,
                $lockedRequest->user,
                true,
                $lockedRequest->requestType
            );
            $now = Carbon::now();
            $oldStatusId = $lockedRequest->status_id;

            $lockedRequest->update([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'request_data' => $data['request_data'] ?? null,
                'status_id' => $this->statusForStep($step),
                'submitted_at' => $now,
            ]);
            $instance->update([
                'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'IN_PROGRESS'),
                'completed_at' => null,
            ]);

            $task = $this->createTask($instance, $lockedRequest, $step, $assignee, $actor, $now);
            DB::table('request_status_histories')->insert([
                'request_id' => $lockedRequest->id,
                'old_status_id' => $oldStatusId,
                'new_status_id' => $lockedRequest->status_id,
                'changed_by' => $actor->id,
                'comment' => 'Request resubmitted after correction.',
                'changed_at' => $now,
            ]);
            DB::table('workflow_instance_histories')->insert([
                'workflow_instance_id' => $instance->id,
                'workflow_version_id' => $instance->workflow_version_id,
                'event_type' => 'RESUBMITTED',
                'from_step_id' => $step->id,
                'to_step_id' => $step->id,
                'performed_by' => $actor->id,
                'description' => "Request {$lockedRequest->reference_number} was corrected and resubmitted to the returned workflow step.",
                'created_at' => $now,
            ]);
            DB::table('audit_logs')->insert([
                'user_id' => $actor->id,
                'action' => 'WORKFLOW_REQUEST_RESUBMITTED',
                'module' => 'APPROVAL',
                'description' => "Request {$lockedRequest->reference_number} was resubmitted to workflow instance {$instance->id}, step {$step->id}.",
                'target_type' => EmployeeRequest::class,
                'target_id' => $lockedRequest->id,
                'ip_address' => $ipAddress,
                'created_at' => $now,
            ]);
            $this->notifications->createForUserWithSystemMessage(
                $assignee->user,
                'TASK_ASSIGNED',
                'TASK_ASSIGNED',
                ['reference' => $lockedRequest->reference_number],
                Task::class,
                (int) $task->id
            );

            return $task;
        });
    }

    private function assertTaskIsCurrent(
        Task $task,
        WorkflowInstance $instance,
        EmployeeRequest $request
    ): void {
        $pendingStatusIds = $this->lookupIds('TASK_STATUS', ['PENDING', 'IN_PROGRESS']);
        if (! in_array((int) $task->status_id, $pendingStatusIds, true)) {
            throw ValidationException::withMessages([
                'task' => 'This task is no longer active.',
            ]);
        }

        if (
            $instance->status?->value_code !== 'IN_PROGRESS'
            || (int) $instance->request_id !== (int) $request->id
            || (int) $task->workflow_version_id !== (int) $instance->workflow_version_id
            || (int) $instance->current_step_id !== (int) $task->workflow_step_id
        ) {
            throw ValidationException::withMessages([
                'task' => 'This task is not part of the current workflow step.',
            ]);
        }

        $step = $task->workflowStep;
        $recovery = Schema::hasTable('workflow_instance_recoveries')
            ? WorkflowInstanceRecovery::query()
                ->where('workflow_instance_id', $instance->id)
                ->where('status', 'ACTIVE')
                ->first()
            : null;

        if ($recovery) {
            $expectedStepId = match ($recovery->current_stage) {
                'MANAGER' => (int) $recovery->manager_step_id,
                'HR' => (int) $recovery->hr_step_id,
                'FINAL' => (int) $recovery->final_step_id,
                default => 0,
            };
            $expectedTaskId = match ($recovery->current_stage) {
                'MANAGER' => (int) $recovery->manager_task_id,
                'HR' => (int) $recovery->hr_task_id,
                'FINAL' => (int) $recovery->final_task_id,
                default => 0,
            };

            if (
                (int) $recovery->workflow_version_id !== (int) $instance->workflow_version_id
                || (int) $recovery->request_id !== (int) $request->id
                || (int) $instance->approval_route_id !== (int) (
                    $recovery->recovery_approval_route_id
                    ?? $recovery->original_approval_route_id
                )
                || $expectedStepId < 1
                || $expectedTaskId < 1
                || (int) $instance->current_step_id !== $expectedStepId
                || (int) $task->workflow_step_id !== $expectedStepId
                || (int) $task->id !== $expectedTaskId
                || ! $step
                || (int) $step->workflow_version_id !== (int) $instance->workflow_version_id
            ) {
                throw ValidationException::withMessages([
                    'task' => 'This task is not the active step in the audited recovery sequence.',
                ]);
            }

            return;
        }

        if (
            ! $step
            || (int) $step->workflow_version_id !== (int) $instance->workflow_version_id
            || (int) $task->request_id !== (int) $request->id
            || (
                $instance->approval_route_id !== null
                && (int) $instance->approval_route_id !== (int) $step->approval_route_id
            )
        ) {
            throw ValidationException::withMessages([
                'task' => 'This task does not match the request workflow instance.',
            ]);
        }
    }

    private function authorizeTask(
        Task $task,
        User $actor,
        Role $selectedRole,
        string $permission
    ): void {
        if (! $actor->can($permission)) {
            throw new AuthorizationException('Your selected role cannot perform this workflow action.');
        }

        if (
            $permission !== 'approvals.view'
            && $actor->roles()
                ->where('roles.role_name', WorkflowApprovalAuthority::SYSTEM_ADMINISTRATOR_ROLE)
                ->where('roles.is_active', true)
                ->exists()
        ) {
            throw new AuthorizationException('A user assigned the System Administrator role cannot approve, reject, or return workflow tasks.');
        }

        $instance = $task->workflowInstance;
        $request = $task->request;
        if (! $instance || ! $request) {
            throw ValidationException::withMessages([
                'task' => 'The approval task is missing its request or workflow instance.',
            ]);
        }

        $this->assertTaskIsCurrent($task, $instance, $request);
        $step = $task->workflowStep;
        if (! $request || ! $step) {
            throw ValidationException::withMessages([
                'task' => 'The approval task is missing its request or workflow step.',
            ]);
        }

        $role = $step->assignee_type === 'ROLE'
            ? $step->assignedRole
            : ($step->assignee_type === 'USER' ? $step->eligibilityRole : null);

        if (! $role || ! $role->is_active || (int) $selectedRole->id !== (int) $role->id) {
            throw new AuthorizationException('Your selected role is not authorized for this workflow step.');
        }

        if ((int) $request->user_id === (int) $actor->id) {
            throw new AuthorizationException('A requester cannot approve, reject, or return their own request.');
        }

        $latestAssignment = Schema::hasTable('task_assignment_histories')
            ? $task->assignmentHistories()
                ->orderByDesc('assigned_at')
                ->orderByDesc('id')
                ->first()
            : null;
        if (
            $latestAssignment
            && (int) $latestAssignment->new_assigned_to !== (int) $task->assigned_to
        ) {
            throw new AuthorizationException('The task assignment history does not match its assigned user.');
        }

        if ($role->role_name === 'Department Manager') {
            $authorizedUser = $this->assigneeResolver->resolve(
                $step,
                $request->user,
                true,
                $request->requestType
            );
            if ((int) $authorizedUser->id !== (int) $actor->id) {
                throw new AuthorizationException('You are not the current Primary or Acting authority for this department.');
            }

            return;
        }

        if ($this->officerAuthority->isOfficerRole($role)) {
            if ($step->officer_responsibility_id !== null) {
                if ((int) $task->assigned_to !== (int) $actor->id) {
                    throw new AuthorizationException('This task is assigned to another Officer.');
                }

                $recovery = Schema::hasTable('workflow_instance_recoveries')
                    ? WorkflowInstanceRecovery::query()
                        ->where('workflow_instance_id', $task->workflow_instance_id)
                        ->where('status', 'ACTIVE')
                        ->where('current_stage', 'HR')
                        ->where('hr_task_id', $task->id)
                        ->first()
                    : null;
                if ($recovery) {
                    $this->assertRecoveredHrOfficerAuthority(
                        $recovery,
                        $task,
                        $actor,
                        $role,
                        $step,
                        $request
                    );

                    return;
                }

                $this->assertRecordedOfficerAssignment(
                    $task,
                    $actor,
                    $role,
                    $step,
                    $request,
                    $latestAssignment
                );

                return;
            }

            $authorizedUser = $this->assigneeResolver->resolve(
                $step,
                $request->user,
                true,
                $request->requestType
            );
            if ((int) $authorizedUser->id !== (int) $actor->id) {
                throw new AuthorizationException('You are not the current Primary or Acting Officer for this workflow scope.');
            }

            return;
        }

        if ((int) $task->assigned_to !== (int) $actor->id) {
            throw new AuthorizationException('This task is assigned to another user.');
        }

        if ($step->assignee_type === 'USER' && (int) $step->assigned_user_id !== (int) $actor->id) {
            throw new AuthorizationException('This direct-user task is assigned to another user.');
        }

        $department = Department::query()
            ->whereKey($request->department_id)
            ->where('is_active', true)
            ->first();
        if (
            ! $department
            || ! $this->eligibility
                ->eligibleUsersQuery($role, $department)
                ->whereKey($actor->id)
                ->exists()
        ) {
            throw new AuthorizationException('You are not an eligible approver for this request department.');
        }

        if (
            $step->assignee_type === 'USER'
            && (int) $step->eligibility_department_id !== (int) $request->department_id
        ) {
            throw new AuthorizationException('The direct-user step department does not match the request department.');
        }
    }

    private function assertRecordedOfficerAssignment(
        Task $task,
        User $actor,
        Role $role,
        WorkflowStep $step,
        EmployeeRequest $request,
        ?TaskAssignmentHistory $history
    ): void {
        $deny = static function (): never {
            throw new AuthorizationException(
                'The recorded Officer assignment is missing, inconsistent, or no longer effective.'
            );
        };

        $snapshot = $history?->assignment_snapshot;
        if (
            ! $history
            || ! is_array($snapshot)
            || (int) $history->new_assigned_to !== (int) $actor->id
            || (int) $history->officer_responsibility_id !== (int) $step->officer_responsibility_id
            || (int) $history->request_department_id !== (int) $request->department_id
            || (int) $history->request_type_id !== (int) $request->request_type_id
            || ! in_array($history->assignment_basis, ['PRIMARY', 'ACTING'], true)
            || (int) ($snapshot['assigned_user_id'] ?? 0) !== (int) $actor->id
            || ($snapshot['assignment_basis'] ?? null) !== $history->assignment_basis
            || (int) ($snapshot['officer_work_assignment_id'] ?? 0) !== (int) $history->officer_work_assignment_id
            || (int) ($snapshot['officer_responsibility_id'] ?? 0) !== (int) $history->officer_responsibility_id
            || (int) ($snapshot['request_department_id'] ?? $snapshot['department_id'] ?? 0) !== (int) $request->department_id
            || (int) ($snapshot['request_type_id'] ?? 0) !== (int) $request->request_type_id
            || (int) ($snapshot['workflow_instance_id'] ?? 0) !== (int) $task->workflow_instance_id
            || (int) ($snapshot['workflow_version_id'] ?? 0) !== (int) $task->workflow_version_id
            || (int) ($snapshot['workflow_step_id'] ?? 0) !== (int) $task->workflow_step_id
            || (int) ($snapshot['officer_acting_work_assignment_id'] ?? 0)
                !== (int) ($history->officer_acting_work_assignment_id ?? 0)
        ) {
            $deny();
        }

        $allocation = OfficerWorkAllocation::query()
            ->with([
                'responsibility.requestTypes',
                'officer.accountStatus.category',
                'scopes.department',
                'scopes.requestType',
            ])
            ->find($history->officer_work_assignment_id);
        $allocationSourceDepartmentId = $allocation
            ? $this->officerAuthority->allocationScopeDepartmentIdForRequest(
                $allocation,
                $role,
                (int) $step->officer_responsibility_id,
                (int) $request->department_id,
                (int) $request->request_type_id,
                false
            )
            : null;
        if (
            ! $allocation
            || (int) $allocation->responsibility_id !== (int) $step->officer_responsibility_id
            || (int) $allocation->officer_role_id !== (int) $role->id
            || $allocationSourceDepartmentId === null
        ) {
            $deny();
        }

        if ($history->assignment_basis === 'PRIMARY') {
            if (
                $allocation->designation !== 'PRIMARY'
                || (int) $allocation->officer_user_id !== (int) $actor->id
                || $history->officer_acting_work_assignment_id !== null
            ) {
                $deny();
            }

            return;
        }

        if (
            $history->officer_acting_work_assignment_id === null
            || ! $this->officerAuthority->isEffectiveActingAllocation(
                (int) $history->officer_acting_work_assignment_id,
                $actor,
                $role,
                (int) $allocation->id,
                (int) $step->officer_responsibility_id,
                (int) $request->department_id,
                (int) $request->request_type_id
            )
        ) {
            $deny();
        }
    }

    /**
     * @return array{assignee:OfficerAssigneeProvenance,source_department_id:int}
     */
    private function resolveRecoveryHrAuthority(
        WorkflowStep $step,
        EmployeeRequest $request,
        bool $lockForUpdate
    ): array {
        $step->loadMissing(['assignedRole', 'officerResponsibility.requestTypes']);
        $role = $step->assignedRole;
        $responsibility = $step->officerResponsibility;
        $hrDepartments = Department::query()
            ->where('department_name', 'Human Resources')
            ->where('is_active', true)
            ->when($role, fn (Builder $query) => $query
                ->where('officer_role_id', $role->id))
            ->get();

        if (
            ! $role
            || ! $role->is_active
            || $role->role_name !== 'HR Officer'
            || ! $responsibility
            || ! $responsibility->is_active
            || $responsibility->code !== 'HR_LEAVE'
            || ! $responsibility->requestTypes->contains(
                fn ($type): bool => (int) $type->id === (int) $request->request_type_id
                    && $type->is_active
            )
            || $hrDepartments->isEmpty()
        ) {
            throw ValidationException::withMessages([
                'workflow' => 'An active HR Manager-assigned Leave Request Officer is not configured.',
            ]);
        }

        $activeStatusIds = $this->lookupIds('MANAGER_ASSIGNMENT_STATUS', ['ACTIVE']);
        $now = Carbon::now();
        $allocations = OfficerWorkAllocation::query()
            ->where('responsibility_id', $responsibility->id)
            ->where('officer_role_id', $role->id)
            ->where('designation', 'PRIMARY')
            ->whereIn('status_id', $activeStatusIds)
            ->whereNull('revoked_at')
            ->where('effective_start_at', '<=', $now)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('effective_end_at')
                    ->orWhere('effective_end_at', '>', $now);
            })
            ->whereHas('scopes', fn (Builder $query) => $query
                ->whereIn('department_id', $hrDepartments->modelKeys())
                ->where('request_type_id', $request->request_type_id))
            ->with(['officer.accountStatus.category', 'scopes'])
            ->when($lockForUpdate, fn (Builder $query) => $query->lockForUpdate())
            ->get();

        $managerRole = Role::query()
            ->where('role_name', 'Department Manager')
            ->where('is_active', true)
            ->first();

        if (! $managerRole) {
            throw ValidationException::withMessages([
                'workflow' => 'An active Department Manager role is required to validate the HR assignment owner.',
            ]);
        }

        $authorized = $allocations->flatMap(function (OfficerWorkAllocation $allocation) use (
            $hrDepartments,
            $managerRole,
            $request
        ): array {
            $officer = $allocation->officer;
            if (
                ! $officer
                || (int) $officer->id === (int) $request->user_id
                || $officer->accountStatus?->value_code !== 'ACTIVE'
                || ! $officer->accountStatus?->is_active
                || $officer->accountStatus?->category?->category_code !== 'ACCOUNT_STATUS'
                || ! $officer->accountStatus?->category?->is_active
                || ! $officer->roles()
                    ->where('roles.id', $allocation->officer_role_id)
                    ->where('roles.is_active', true)
                    ->exists()
                || $allocation->assigned_by === null
            ) {
                return [];
            }

            $assigner = User::query()->find($allocation->assigned_by);
            if (! $assigner) {
                return [];
            }

            $authorizedDepartmentIds = $hrDepartments
                ->filter(fn (Department $department): bool => $this->eligibility
                    ->departmentManagerEligibleUsersQuery(
                        $managerRole,
                        $department,
                        'PRIMARY'
                    )
                    ->whereKey($assigner->id)
                    ->exists())
                ->modelKeys();

            return $allocation->scopes
                ->filter(function ($scope) use (
                    $hrDepartments,
                    $authorizedDepartmentIds,
                    $request,
                    $officer
                ): bool {
                    $sourceDepartment = $hrDepartments->firstWhere('id', $scope->department_id);

                    return $sourceDepartment !== null
                        && (int) $scope->request_type_id === (int) $request->request_type_id
                        && in_array((int) $sourceDepartment->id, $authorizedDepartmentIds, true)
                        && (int) $officer->department_id === (int) $sourceDepartment->id;
                })
                ->map(fn ($scope): array => [
                    'allocation' => $allocation,
                    'officer' => $officer,
                    'source_department_id' => (int) $scope->department_id,
                ])
                ->all();
        })->values();

        if ($authorized->count() !== 1) {
            throw ValidationException::withMessages([
                'workflow' => 'No unique active Primary HR Officer assigned by the HR Department Manager can approve this Leave Request.',
            ]);
        }

        $authority = $authorized->first();

        return [
            'assignee' => new OfficerAssigneeProvenance(
                $authority['officer'],
                (int) $authority['allocation']->id,
                (int) $responsibility->id,
                basis: 'PRIMARY'
            ),
            'source_department_id' => $authority['source_department_id'],
        ];
    }

    private function assertRecoveredHrOfficerAuthority(
        WorkflowInstanceRecovery $recovery,
        Task $task,
        User $actor,
        Role $role,
        WorkflowStep $step,
        EmployeeRequest $request
    ): void {
        $deny = static function (): never {
            throw new AuthorizationException(
                'The recovered HR assignment is no longer authorized for this request.'
            );
        };

        $history = TaskAssignmentHistory::query()
            ->where('task_id', $task->id)
            ->latest('assigned_at')
            ->first();
        $snapshot = $history?->assignment_snapshot;
        $authority = $this->resolveRecoveryHrAuthority($step, $request, false);

        if (
            ! is_array($snapshot)
            || (int) $recovery->hr_assignee_id !== (int) $actor->id
            || (int) $recovery->hr_allocation_id !== (int) $authority['assignee']->allocationId
            || (int) $authority['assignee']->user->id !== (int) $actor->id
            || (int) $history?->new_assigned_to !== (int) $actor->id
            || (int) $history?->officer_work_assignment_id !== (int) $recovery->hr_allocation_id
            || (int) $history?->officer_responsibility_id !== (int) $step->officer_responsibility_id
            || (int) $history?->request_department_id !== (int) $request->department_id
            || (int) $history?->request_type_id !== (int) $request->request_type_id
            || ($history?->assignment_basis ?? null) !== 'PRIMARY'
            || (int) ($snapshot['assigned_user_id'] ?? 0) !== (int) $actor->id
            || (int) ($snapshot['officer_work_assignment_id'] ?? 0)
                !== (int) $recovery->hr_allocation_id
            || (int) ($snapshot['officer_responsibility_id'] ?? 0)
                !== (int) $step->officer_responsibility_id
            || ($snapshot['assignment_basis'] ?? null) !== 'PRIMARY'
            || (int) ($snapshot['department_id'] ?? 0) !== (int) $request->department_id
            || (int) ($snapshot['request_type_id'] ?? 0) !== (int) $request->request_type_id
            || (int) ($snapshot['workflow_instance_id'] ?? 0)
                !== (int) $task->workflow_instance_id
            || (int) ($snapshot['workflow_version_id'] ?? 0)
                !== (int) $task->workflow_version_id
            || (int) ($snapshot['workflow_step_id'] ?? 0)
                !== (int) $task->workflow_step_id
            || (int) $step->assigned_role_id !== (int) $role->id
            || (int) $step->officer_responsibility_id !== (int) $authority['assignee']->responsibilityId
            || (int) $recovery->hr_source_department_id !== (int) $authority['source_department_id']
            || $history?->officer_acting_work_assignment_id !== null
            || ($snapshot['officer_acting_work_assignment_id'] ?? null) !== null
        ) {
            $deny();
        }
    }

    private function advanceRecoveredSequence(
        WorkflowInstanceRecovery $recovery,
        Task $task,
        WorkflowInstance $instance,
        EmployeeRequest $request,
        User $actor,
        Carbon $now,
        string $ipAddress
    ): ?WorkflowStep {
        if ($recovery->current_stage === 'MANAGER') {
            if (
                (int) $recovery->manager_task_id !== (int) $task->id
                || (int) $recovery->manager_step_id !== (int) $task->workflow_step_id
            ) {
                throw ValidationException::withMessages([
                    'task' => 'The current task does not match the recorded recovery Manager stage.',
                ]);
            }

            if ($recovery->completion_stage === 'MANAGER') {
                $finalTask = Task::query()
                    ->lockForUpdate()
                    ->findOrFail($recovery->final_task_id);
                if (
                    $recovery->hr_step_id !== null
                    || $recovery->hr_task_id !== null
                    || (int) $finalTask->workflow_instance_id !== (int) $instance->id
                    || (int) $finalTask->workflow_version_id !== (int) $instance->workflow_version_id
                    || (int) $finalTask->workflow_step_id !== (int) $recovery->final_step_id
                    || (int) $finalTask->assigned_to !== (int) $recovery->final_assignee_id
                    || (int) $finalTask->status_id !== $this->lookupId('TASK_STATUS', 'ON_HOLD')
                    || ApprovalAction::query()->where('task_id', $finalTask->id)->exists()
                ) {
                    throw ValidationException::withMessages([
                        'task' => 'The preserved Final Approver task changed during short Leave recovery.',
                    ]);
                }

                $recovery->update([
                    'current_stage' => 'COMPLETED',
                    'status' => 'COMPLETED',
                    'completed_at' => $now,
                ]);
                $instance->update([
                    'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'COMPLETED'),
                    'completed_at' => $now,
                ]);
                $request->update([
                    'status_id' => $this->lookupId('REQUEST_STATUS', 'APPROVED'),
                ]);
                $this->notifyRequestOwner(
                    $request,
                    'REQUEST_APPROVED',
                    'REQUEST_APPROVED',
                    ['reference' => $request->reference_number]
                );
                $this->recordRecoveryEvent(
                    $instance,
                    $request,
                    $actor,
                    'APPROVAL_SEQUENCE_RECOVERY_COMPLETED',
                    $task->workflow_step_id,
                    null,
                    json_encode([
                        'recovery_id' => $recovery->id,
                        'manager_task_id' => $task->id,
                        'held_final_task_id' => $finalTask->id,
                    ], JSON_THROW_ON_ERROR),
                    $ipAddress
                );

                return null;
            }

            $hrStep = WorkflowStep::query()
                ->whereKey($recovery->hr_step_id)
                ->where('workflow_version_id', $instance->workflow_version_id)
                ->firstOrFail();
            $hrAuthority = $this->resolveRecoveryHrAuthority($hrStep, $request, true);

            if (
                (int) $recovery->hr_assignee_id !== (int) $hrAuthority['assignee']->user->id
                || (int) $recovery->hr_allocation_id !== (int) $hrAuthority['assignee']->allocationId
            ) {
                throw ValidationException::withMessages([
                    'workflow' => 'The HR Manager-assigned Leave Request Officer changed after recovery began. An administrator must review the recovery before it can continue.',
                ]);
            }

            $hrTask = $this->createTask(
                $instance,
                $request,
                $hrStep,
                $hrAuthority['assignee'],
                $actor,
                $now
            );
            $recovery->update([
                'current_stage' => 'HR',
                'hr_task_id' => $hrTask->id,
            ]);
            $instance->update([
                'current_step_id' => $hrStep->id,
                'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'IN_PROGRESS'),
            ]);
            $request->update(['status_id' => $this->statusForStep($hrStep)]);

            $this->notifications->createForUserWithSystemMessage(
                $hrAuthority['assignee']->user,
                'TASK_ASSIGNED',
                'TASK_ASSIGNED',
                ['reference' => $request->reference_number],
                Task::class,
                (int) $hrTask->id
            );
            $this->recordRecoveryEvent(
                $instance,
                $request,
                $actor,
                'APPROVAL_SEQUENCE_RECOVERY_MANAGER_APPROVED',
                $task->workflow_step_id,
                $hrStep->id,
                json_encode([
                    'recovery_id' => $recovery->id,
                    'manager_task_id' => $task->id,
                    'hr_task_id' => $hrTask->id,
                    'hr_assignee_id' => $hrAuthority['assignee']->user->id,
                    'hr_allocation_id' => $hrAuthority['assignee']->allocationId,
                ], JSON_THROW_ON_ERROR),
                $ipAddress
            );

            return $hrStep;
        }

        if ($recovery->current_stage === 'HR') {
            if (
                (int) $recovery->hr_task_id !== (int) $task->id
                || (int) $recovery->hr_step_id !== (int) $task->workflow_step_id
            ) {
                throw ValidationException::withMessages([
                    'task' => 'The current task does not match the recorded recovery HR stage.',
                ]);
            }

            $finalTask = Task::query()
                ->lockForUpdate()
                ->findOrFail($recovery->final_task_id);
            $holdStatusId = $this->lookupId('TASK_STATUS', 'ON_HOLD');
            $pendingStatusId = $this->lookupId('TASK_STATUS', 'PENDING');

            if (
                (int) $finalTask->workflow_instance_id !== (int) $instance->id
                || (int) $finalTask->workflow_step_id !== (int) $recovery->final_step_id
                || (int) $finalTask->assigned_to !== (int) $recovery->final_assignee_id
                || (int) $finalTask->status_id !== $holdStatusId
                || ApprovalAction::query()->where('task_id', $finalTask->id)->exists()
            ) {
                throw ValidationException::withMessages([
                    'task' => 'The preserved Final Approver task changed while it was on hold; recovery cannot reactivate it safely.',
                ]);
            }

            $finalTask->update([
                'status_id' => $pendingStatusId,
                'updated_at' => $now,
            ]);
            DB::table('task_status_histories')->insert([
                'task_id' => $finalTask->id,
                'old_status_id' => $holdStatusId,
                'new_status_id' => $pendingStatusId,
                'changed_by' => $actor->id,
                'comment' => "Reactivated after Manager and HR approvals in recovery {$recovery->id}.",
                'changed_at' => $now,
            ]);

            $finalStep = WorkflowStep::query()
                ->whereKey($recovery->final_step_id)
                ->where('workflow_version_id', $instance->workflow_version_id)
                ->firstOrFail();
            $recovery->update(['current_stage' => 'FINAL']);
            $instance->update([
                'current_step_id' => $finalStep->id,
                'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'IN_PROGRESS'),
            ]);
            $request->update(['status_id' => $this->statusForStep($finalStep)]);
            $this->recordRecoveryEvent(
                $instance,
                $request,
                $actor,
                'APPROVAL_SEQUENCE_RECOVERY_HR_APPROVED',
                $task->workflow_step_id,
                $finalStep->id,
                json_encode([
                    'recovery_id' => $recovery->id,
                    'hr_task_id' => $task->id,
                    'reactivated_final_task_id' => $finalTask->id,
                    'final_assignee_id' => $finalTask->assigned_to,
                ], JSON_THROW_ON_ERROR),
                $ipAddress
            );

            return $finalStep;
        }

        if (
            $recovery->current_stage === 'FINAL'
            && (int) $recovery->final_task_id === (int) $task->id
            && (int) $recovery->final_step_id === (int) $task->workflow_step_id
        ) {
            $recovery->update([
                'current_stage' => 'COMPLETED',
                'status' => 'COMPLETED',
                'completed_at' => $now,
            ]);
            $instance->update([
                'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'COMPLETED'),
                'completed_at' => $now,
            ]);
            $request->update([
                'status_id' => $this->lookupId('REQUEST_STATUS', 'APPROVED'),
            ]);
            $this->notifyRequestOwner(
                $request,
                'REQUEST_APPROVED',
                'REQUEST_APPROVED',
                ['reference' => $request->reference_number]
            );
            $this->recordRecoveryEvent(
                $instance,
                $request,
                $actor,
                'APPROVAL_SEQUENCE_RECOVERY_COMPLETED',
                $task->workflow_step_id,
                null,
                json_encode([
                    'recovery_id' => $recovery->id,
                    'final_task_id' => $task->id,
                ], JSON_THROW_ON_ERROR),
                $ipAddress
            );

            return null;
        }

        throw ValidationException::withMessages([
            'task' => 'The recovery sequence is in an invalid stage and cannot advance.',
        ]);
    }

    private function recordRecoveryEvent(
        WorkflowInstance $instance,
        EmployeeRequest $request,
        User $actor,
        string $event,
        ?int $fromStepId,
        ?int $toStepId,
        string $description,
        string $ipAddress
    ): void {
        $now = Carbon::now();
        DB::table('workflow_instance_histories')->insert([
            'workflow_instance_id' => $instance->id,
            'workflow_version_id' => $instance->workflow_version_id,
            'event_type' => $event,
            'from_step_id' => $fromStepId,
            'to_step_id' => $toStepId,
            'performed_by' => $actor->id,
            'description' => $description,
            'created_at' => $now,
        ]);
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'action' => $event,
            'module' => 'APPROVAL',
            'description' => $description,
            'target_type' => EmployeeRequest::class,
            'target_id' => $request->id,
            'ip_address' => $ipAddress,
            'created_at' => $now,
        ]);
    }

    private function statusForStep(WorkflowStep $step): int
    {
        $role = $step->assignee_type === 'ROLE'
            ? $step->assignedRole
            : $step->eligibilityRole;
        $status = $role?->role_name === 'Department Manager'
            ? 'PENDING_DEPARTMENT_REVIEW'
            : ($role?->role_name === 'Final Approver'
                ? 'PENDING_FINAL_APPROVAL'
                : 'PENDING_SPECIALIST_REVIEW');

        return $this->lookupId('REQUEST_STATUS', $status);
    }

    private function createTask(
        WorkflowInstance $instance,
        EmployeeRequest $request,
        WorkflowStep $step,
        OfficerAssigneeProvenance $assignee,
        User $createdBy,
        Carbon $createdAt
    ): Task {
        $pendingStatusId = $this->lookupId('TASK_STATUS', 'PENDING');
        $task = Task::query()->create([
            'request_id' => $request->id,
            'assigned_to' => $assignee->user->id,
            'created_by' => $createdBy->id,
            'workflow_instance_id' => $instance->id,
            'workflow_version_id' => $instance->workflow_version_id,
            'workflow_step_id' => $step->id,
            'task_title' => $step->step_name,
            'description' => "Approval for request {$request->reference_number}.",
            'status_id' => $pendingStatusId,
            'priority_id' => $this->lookupId('TASK_PRIORITY', 'NORMAL'),
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        DB::table('task_status_histories')->insert([
            'task_id' => $task->id,
            'old_status_id' => null,
            'new_status_id' => $pendingStatusId,
            'changed_by' => $createdBy->id,
            'comment' => 'Approval task assigned.',
            'changed_at' => $createdAt,
        ]);

        app(TaskAssignmentHistoryWriter::class)->recordInitialAssignment(
            $task,
            $request,
            $instance,
            $step,
            $createdBy,
            $assignee,
            $createdAt
        );

        return $task;
    }

    private function leaveDurationDays(EmployeeRequest $request): ?int
    {
        if ($request->request_form_schema_version_id === null) {
            return null;
        }

        $durationField = RequestFormField::query()
            ->where('request_form_schema_version_id', $request->request_form_schema_version_id)
            ->where('field_key', 'duration_days')
            ->where('source', 'COMPUTED')
            ->where('calculator_key', ComputedFieldCalculatorRegistry::DATE_DURATION_DAYS)
            ->first();
        if (! $durationField) {
            return null;
        }

        return app(ComputedFieldCalculatorRegistry::class)->calculate(
            (string) $durationField->calculator_key,
            $durationField->validation_config ?? [],
            $request->request_data ?? []
        );
    }

    private function recoverShortEmployeeLeaveToManager(
        EmployeeRequest $request,
        WorkflowInstance $instance,
        Task $finalTask,
        WorkflowStep $finalStep,
        ?Role $managerRole,
        User $requester,
        User $actor,
        Role $selectedRole,
        string $reason,
        string $ipAddress
    ): Task {
        if (! $managerRole) {
            throw ValidationException::withMessages([
                'workflow' => 'An active Department Manager role is required for short Leave recovery.',
            ]);
        }

        $route = ApprovalRoute::query()
            ->where('workflow_version_id', $instance->workflow_version_id)
            ->where('route_key', 'employee-short-leave')
            ->where('is_default', false)
            ->where('is_active', true)
            ->first();
        $managerSteps = $route
            ? WorkflowStep::query()
                ->with('assignedRole')
                ->where('workflow_version_id', $instance->workflow_version_id)
                ->where('approval_route_id', $route->id)
                ->orderBy('route_step_order')
                ->get()
            : collect();
        $managerStep = $managerSteps->first();

        if (
            ! $route
            || $managerSteps->count() !== 1
            || $managerStep?->assignee_type !== 'ROLE'
            || (int) $managerStep?->assigned_role_id !== (int) $managerRole->id
            || (int) $managerStep?->route_step_order !== 1
        ) {
            throw ValidationException::withMessages([
                'workflow' => 'The pinned workflow must contain one Department Manager-only Employee Short Leave route for this recovery.',
            ]);
        }

        $managerAssignee = $this->assigneeResolver->resolveWithProvenance(
            $managerStep,
            $requester,
            true,
            $request->requestType
        );
        if ((int) $managerAssignee->user->id === (int) $requester->id) {
            throw ValidationException::withMessages([
                'workflow' => 'The Department Manager assignee must be different from the requester.',
            ]);
        }

        $now = Carbon::now();
        $holdStatusId = $this->lookupId('TASK_STATUS', 'ON_HOLD');
        $oldTaskStatusId = (int) $finalTask->status_id;
        $oldRequestStatusId = (int) $request->status_id;
        $originalRouteId = (int) $instance->approval_route_id;

        $recovery = WorkflowInstanceRecovery::query()->create([
            'workflow_instance_id' => $instance->id,
            'request_id' => $request->id,
            'workflow_version_id' => $instance->workflow_version_id,
            'original_approval_route_id' => $originalRouteId,
            'recovery_approval_route_id' => $route->id,
            'manager_step_id' => $managerStep->id,
            'hr_step_id' => null,
            'final_step_id' => $finalStep->id,
            'final_task_id' => $finalTask->id,
            'final_assignee_id' => $finalTask->assigned_to,
            'manager_assignee_id' => $managerAssignee->user->id,
            'manager_assignment_basis' => $managerAssignee->basis,
            'hr_assignee_id' => null,
            'hr_allocation_id' => null,
            'hr_source_department_id' => null,
            'current_stage' => 'MANAGER',
            'completion_stage' => 'MANAGER',
            'status' => 'ACTIVE',
            'reason' => $reason,
            'initiated_by' => $actor->id,
            'initiated_role_id' => $selectedRole->id,
        ]);

        $finalTask->update([
            'status_id' => $holdStatusId,
            'updated_at' => $now,
        ]);
        DB::table('task_status_histories')->insert([
            'task_id' => $finalTask->id,
            'old_status_id' => $oldTaskStatusId,
            'new_status_id' => $holdStatusId,
            'changed_by' => $actor->id,
            'comment' => "Held by approval-sequence recovery {$recovery->id}: {$reason}",
            'changed_at' => $now,
        ]);

        DB::table('workflow_instances')
            ->where('id', $instance->id)
            ->update(['approval_route_id' => $route->id]);
        $instance->refresh();
        $instance->update(['current_step_id' => $managerStep->id]);

        $request->update(['status_id' => $this->statusForStep($managerStep)]);
        DB::table('request_status_histories')->insert([
            'request_id' => $request->id,
            'old_status_id' => $oldRequestStatusId,
            'new_status_id' => $request->status_id,
            'changed_by' => $actor->id,
            'comment' => "Approval sequence recovery {$recovery->id}: {$reason}",
            'changed_at' => $now,
        ]);

        $managerTask = $this->createTask(
            $instance,
            $request,
            $managerStep,
            $managerAssignee,
            $actor,
            $now
        );
        $recovery->update(['manager_task_id' => $managerTask->id]);

        $description = json_encode([
            'recovery_id' => $recovery->id,
            'reason' => $reason,
            'workflow_version_id' => $instance->workflow_version_id,
            'original_approval_route_id' => $originalRouteId,
            'recovery_approval_route_id' => $route->id,
            'held_final_task_id' => $finalTask->id,
            'manager_task_id' => $managerTask->id,
            'manager_assignee_id' => $managerAssignee->user->id,
            'manager_assignment_basis' => $managerAssignee->basis,
        ], JSON_THROW_ON_ERROR);

        $this->recordRecoveryEvent(
            $instance,
            $request,
            $actor,
            'APPROVAL_SEQUENCE_RECOVERY_STARTED',
            $finalStep->id,
            $managerStep->id,
            $description,
            $ipAddress
        );
        $this->notifications->createForUserWithSystemMessage(
            $managerAssignee->user,
            'TASK_ASSIGNED',
            'TASK_ASSIGNED',
            ['reference' => $request->reference_number],
            Task::class,
            (int) $managerTask->id
        );

        return $managerTask;
    }

    private function actingManagerAssignmentId(Task $task, User $actor, Role $role): ?int
    {
        if ($role->role_name !== 'Department Manager' || ! $task->request) {
            return null;
        }

        $department = Department::query()->find($task->request->department_id);
        if (! $department) {
            return null;
        }

        return $this->eligibility
            ->departmentManagerActingAssignmentsQuery($role, $department)
            ->where('user_id', $actor->id)
            ->value('id');
    }

    private function notifyRequestOwner(
        EmployeeRequest $request,
        string $type,
        string $messageCode,
        array $parameters
    ): void {
        $this->notifications->createForUserWithSystemMessage(
            $request->user,
            $type,
            $messageCode,
            $parameters,
            EmployeeRequest::class,
            (int) $request->id
        );
    }

    private function historyDescription(
        string $action,
        Task $task,
        User $actor,
        Role $role,
        ?string $comments
    ): string {
        $description = "{$action} by user {$actor->id} for task {$task->id}, workflow instance {$task->workflow_instance_id}, selected role {$role->id} ({$role->role_name}).";
        if ($comments !== null && trim($comments) !== '') {
            $description .= ' Reason: '.$comments;
        }

        return $description;
    }

    private function lookupId(string $categoryCode, string $valueCode): int
    {
        return (int) LookupValue::query()
            ->where('value_code', $valueCode)
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query
                ->where('category_code', $categoryCode)
                ->where('is_active', true))
            ->firstOrFail()
            ->id;
    }

    private function lookupIds(string $categoryCode, array $valueCodes): array
    {
        return LookupValue::query()
            ->whereIn('value_code', $valueCodes)
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query
                ->where('category_code', $categoryCode)
                ->where('is_active', true))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
