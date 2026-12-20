<?php

namespace App\Services;

use App\Contracts\NotificationServiceInterface;
use App\Models\ApprovalAction;
use App\Models\Department;
use App\Models\LookupValue;
use App\Models\Request as EmployeeRequest;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkflowExecutionService
{
    public function __construct(
        private readonly WorkflowStepAssigneeResolver $assigneeResolver,
        private readonly WorkflowStepAssigneeEligibility $eligibility,
        private readonly OfficerActingAuthorityResolver $officerAuthority,
        private readonly SelectedRoleContext $selectedRoleContext,
        private readonly NotificationServiceInterface $notifications,
        private readonly RequestResubmissionSchemaResolver $resubmissionSchemaResolver
    ) {}

    public function actionableTasksFor(User $actor, Role $selectedRole): LengthAwarePaginator
    {
        $openStatusIds = $this->lookupIds('TASK_STATUS', ['PENDING', 'IN_PROGRESS']);

        $candidates = Task::query()
            ->with(['request.requestType', 'workflowStep.assignedRole', 'workflowStep.eligibilityRole'])
            ->whereIn('status_id', $openStatusIds)
            ->where(function ($query) use ($actor, $selectedRole): void {
                $query->where('assigned_to', $actor->id)
                    ->orWhere(function ($delegated) use ($actor, $selectedRole): void {
                        $delegated
                            ->whereHas('request', fn ($request) => $request
                                ->where('department_id', $actor->department_id))
                            ->whereHas('workflowStep', function ($step) use ($selectedRole): void {
                                $step->where(function ($target) use ($selectedRole): void {
                                    $target->where(function ($role) use ($selectedRole): void {
                                        $role->where('assignee_type', 'ROLE')
                                            ->where('assigned_role_id', $selectedRole->id);
                                    })->orWhere(function ($role) use ($selectedRole): void {
                                        $role->where('assignee_type', 'USER')
                                            ->where('eligibility_role_id', $selectedRole->id);
                                    });
                                });
                            });
                    });
            })
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $candidates->setCollection($candidates->getCollection()->filter(function (Task $task) use ($actor, $selectedRole): bool {
            try {
                $this->authorizeTask($task, $actor, $selectedRole, 'approvals.view');

                return true;
            } catch (AuthorizationException|ValidationException) {
                return false;
            }
        })->values());

        return $candidates;
    }

    public function assertCanView(Task $task, User $actor, HttpRequest $request): void
    {
        $role = $this->selectedRoleContext->currentRole($actor, $request);
        if (! $role) {
            throw new AuthorizationException('Select an active role before viewing approval tasks.');
        }

        $this->authorizeTask($task, $actor, $role, 'approvals.view');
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

            $this->assertTaskIsCurrent($task, $instance, $employeeRequest);
            $this->authorizeTask($task, $actor, $role, 'approvals.'.strtolower($actionCode));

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
                    $nextAssignee = $this->assigneeResolver->resolve($toStep, $employeeRequest->user);
                    $instance->update([
                        'current_step_id' => $toStep->id,
                        'status_id' => $this->lookupId('WORKFLOW_INSTANCE_STATUS', 'IN_PROGRESS'),
                    ]);
                    $employeeRequest->update([
                        'status_id' => $this->statusForStep($toStep),
                    ]);
                    $nextTask = $this->createTask($instance, $employeeRequest, $toStep, $nextAssignee, $actor, $now);
                    $this->notifications->createForUser(
                        $nextAssignee,
                        'TASK_ASSIGNED',
                        'Approval task assigned',
                        "A new approval task is ready for request {$employeeRequest->reference_number}.",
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
                        'Request approved',
                        "Your request {$employeeRequest->reference_number} has been approved."
                    );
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
                    'Request rejected',
                    "Your request {$employeeRequest->reference_number} was rejected. Reason: {$comments}"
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
                    'Request returned for correction',
                    "Your request {$employeeRequest->reference_number} was returned. Reason: {$comments}"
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
                ->validateRequestData($schemaResolution, $data['request_data'] ?? null);

            $assignee = $this->assigneeResolver->resolve($step, $lockedRequest->user);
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
            $this->notifications->createForUser(
                $assignee,
                'TASK_ASSIGNED',
                'Approval task assigned',
                "A corrected request {$lockedRequest->reference_number} is ready for review.",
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

        if ($role->role_name === 'Department Manager' || $this->officerAuthority->isOfficerRole($role)) {
            $authorizedUser = $this->assigneeResolver->resolve($step, $request->user);
            if ((int) $authorizedUser->id !== (int) $actor->id) {
                throw new AuthorizationException('You are not the current Primary or Acting authority for this department.');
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
        User $assignee,
        User $createdBy,
        Carbon $createdAt
    ): Task {
        $pendingStatusId = $this->lookupId('TASK_STATUS', 'PENDING');
        $task = Task::query()->create([
            'request_id' => $request->id,
            'assigned_to' => $assignee->id,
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

        return $task;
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
        string $title,
        string $message
    ): void {
        $this->notifications->createForUser(
            $request->user,
            $type,
            $title,
            $message,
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
