<?php

namespace App\Services;

use App\Contracts\NotificationServiceInterface;
use App\Contracts\RequestSubmissionRepositoryInterface;
use App\Contracts\WorkflowRuleEvaluatorInterface;
use App\Models\LookupValue;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RequestSubmissionService
{
    public function __construct(
        private readonly RequestSubmissionRepositoryInterface $requestRepository,
        private readonly WorkflowRuleEvaluatorInterface $workflowRuleEvaluator,
        private readonly WorkflowStepAssigneeResolver $assigneeResolver,
        private readonly NotificationServiceInterface $notificationService,
        private readonly SystemSettingService $systemSettingService,
        private readonly RequestFormSchemaSubmissionValidator $formSchemaSubmissionValidator,
        private readonly WorkflowReleaseResolver $workflowReleaseResolver,
        private readonly AnnualLeaveBalanceService $annualLeaveBalanceService
    ) {}

    public function submit(
        array $data,
        User $actor,
        Role $submittedRole,
        ?string $ipAddress = null,
        ?int $publishedSchemaVersionId = null
    ): EmployeeRequest {
        return DB::transaction(function () use (
            $data,
            $actor,
            $publishedSchemaVersionId,
            $submittedRole
        ): EmployeeRequest {
            $requester = User::query()
                ->with(['accountStatus.category', 'department'])
                ->lockForUpdate()
                ->findOrFail($actor->id);

            if (
                $requester->accountStatus?->value_code !== 'ACTIVE'
                || $requester->accountStatus?->category?->category_code !== 'ACCOUNT_STATUS'
                || ! $requester->accountStatus?->is_active
                || ! $requester->accountStatus?->category?->is_active
            ) {
                throw ValidationException::withMessages([
                    'request' => 'An active employee account is required to submit a request.',
                ]);
            }

            if (
                $requester->department_id === null
                || ! $requester->department
                || ! $requester->department->is_active
            ) {
                throw ValidationException::withMessages([
                    'request' => 'An active department is required to submit a request.',
                ]);
            }

            $requestType = RequestType::query()
                ->where('is_active', true)
                ->lockForUpdate()
                ->find($data['request_type_id']);

            if (! $requestType) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'Choose an active Request Type.',
                ]);
            }

            $submittedRole = Role::query()
                ->whereKey($submittedRole->id)
                ->where('is_active', true)
                ->whereHas('users', fn ($query) => $query->whereKey($requester->id))
                ->first();
            if (! $submittedRole) {
                throw ValidationException::withMessages([
                    'request' => 'Select an active role assigned to your account before submitting.',
                ]);
            }

            if (! in_array($submittedRole->role_name, [
                'Employee/Requester',
                'Department Manager',
                'HR Officer',
                'Finance Officer',
                'IT Officer',
            ], true)) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'This role cannot submit requests.',
                ]);
            }
            if (
                in_array($submittedRole->role_name, ['Department Manager', 'HR Officer'], true)
                && $requestType->type_name !== 'Leave Request'
            ) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'Department Managers and HR Officers may submit only their own Leave Request.',
                ]);
            }
            if (
                $requestType->type_name === 'Leave Request'
                && $submittedRole->role_name === 'Employee/Requester'
                && $requester->roles()
                    ->where('roles.is_active', true)
                    ->whereIn('roles.role_name', ['Department Manager', 'HR Officer'])
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'Choose your assigned Department Manager or HR Officer role so your Leave Request follows its Final Approver route.',
                ]);
            }

            $releaseVersion = $this->workflowReleaseResolver
                ->publishedWorkflowVersionFor($requestType);
            $schemaVersion = $this->workflowReleaseResolver
                ->publishedFormSchemaVersionFor($requestType);
            if (
                ! $releaseVersion
                || ! $schemaVersion
                || ! $this->formSchemaSubmissionValidator->isUsable($schemaVersion)
                || ! $this->workflowReleaseResolver
                    ->isReadyForNewSubmissions($requestType)
            ) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'This Request Type does not have an active Published Workflow Version linked to a usable Published request form. Contact an administrator.',
                ]);
            }

            if (
                $publishedSchemaVersionId !== null
                && (int) $schemaVersion->id !== $publishedSchemaVersionId
            ) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'The Published request form changed. Reload the form and submit again.',
                ]);
            }

            $data['request_data'] = $this->formSchemaSubmissionValidator
                ->validateRequestData(
                    $schemaVersion,
                    $data['request_data'] ?? null,
                    $requester
                );

            if ($requestType->type_name === 'Leave Request') {
                $requestData = $data['request_data'] ?? [];
                $startDate = $requestData['start_date'] ?? null;
                $endDate = $requestData['end_date'] ?? null;

                try {
                    $start = $startDate
                        ? \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $startDate)
                        : false;
                    $end = $endDate
                        ? \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $endDate)
                        : false;
                } catch (\Throwable) {
                    $start = false;
                    $end = false;
                }

                if (
                    ! $start
                    || ! $end
                    || $start->format('Y-m-d') !== (string) $startDate
                    || $end->format('Y-m-d') !== (string) $endDate
                ) {
                    throw ValidationException::withMessages([
                        'request_data.start_date' => 'Enter valid Leave start and end dates.',
                    ]);
                }

                if ($end < $start) {
                    throw ValidationException::withMessages([
                        'request_data.end_date' => 'Leave end date cannot be earlier than start date.',
                    ]);
                }

                $duration = $start->diff($end)->days + 1;
                $maximum = $this->systemSettingService->readMaximumLeaveDurationDays();

                if ($duration > $maximum) {
                    throw ValidationException::withMessages([
                        'request_data.end_date' => "Requested Leave duration is {$duration} day(s); maximum allowed duration is {$maximum} day(s).",
                    ]);
                }

                $this->annualLeaveBalanceService->assertRequestWithinBalance(
                    $requester,
                    $requestData,
                    $duration
                );
            }

            $requestStatus = $this->findLookupValue('REQUEST_STATUS', 'SUBMITTED');
            $submittedAt = now();
            $request = $this->requestRepository->createRequest([
                'reference_number' => 'REQ-'.Str::upper((string) Str::uuid()),
                'user_id' => $requester->id,
                'submitted_role_id' => $submittedRole->id,
                'request_type_id' => $requestType->id,
                'department_id' => $requester->department_id,
                'title' => trim($data['title']),
                'description' => $this->normalizeDescription($data['description'] ?? null),
                'request_data' => $data['request_data'] ?? [],
                'status_id' => $requestStatus->id,
                'submitted_at' => $submittedAt,
            ]);
            $request->request_form_schema_version_id = $schemaVersion->id;
            $request->save();
            $request->setRelation('requestType', $requestType);
            $request->setRelation('submittedRole', $submittedRole);

            try {
                $resolvedVersion = $this->workflowRuleEvaluator
                    ->resolveWorkflowVersion($request);
            } catch (RuntimeException $exception) {
                throw ValidationException::withMessages([
                    'request_type_id' => $exception->getMessage(),
                ]);
            }

            $version = WorkflowVersion::query()
                ->whereKey($resolvedVersion->id)
                ->with(['status.category', 'workflow.status.category', 'steps'])
                ->lockForUpdate()
                ->first();

            if (
                ! $version
                || $version->status?->value_code !== 'PUBLISHED'
                || $version->status?->category?->category_code !== 'WORKFLOW_VERSION_STATUS'
                || (int) $version->workflow?->request_type_id !== (int) $requestType->id
                || $version->workflow?->status?->value_code !== 'ACTIVE'
                || $version->workflow?->status?->category?->category_code !== 'WORKFLOW_STATUS'
            ) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'No active Published Workflow Version is available for this Request Type.',
                ]);
            }

            if ((int) $version->id !== (int) $releaseVersion->id) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'The active Workflow Version changed. Reload the form and submit again.',
                ]);
            }

            try {
                $route = Schema::hasTable('approval_routes')
                    ? $this->workflowRuleEvaluator->resolveApprovalRoute($request, $version)
                    : null;
            } catch (RuntimeException $exception) {
                throw ValidationException::withMessages([
                    'workflow' => $exception->getMessage(),
                ]);
            }

            $firstStepQuery = $route
                ? $route->steps()->where('route_step_order', 1)
                : $version->steps()->orderBy('step_order');
            $firstStep = $firstStepQuery
                ->lockForUpdate()
                ->first();

            if (
                ! $firstStep
                || (
                    $route !== null
                    && (int) $firstStep->route_step_order !== 1
                )
                || (
                    $route === null
                    && (int) $firstStep->step_order !== 1
                )
            ) {
                throw ValidationException::withMessages([
                    'workflow' => 'The Published Workflow has no usable first approval step.',
                ]);
            }

            $assignee = $this->assigneeResolver->resolveWithProvenance(
                $firstStep,
                $requester,
                true,
                $requestType
            );
            $instanceStatus = $this->findLookupValue(
                'WORKFLOW_INSTANCE_STATUS',
                'IN_PROGRESS'
            );
            $taskStatus = $this->findLookupValue('TASK_STATUS', 'PENDING');
            $taskPriority = $this->findLookupValue('TASK_PRIORITY', 'NORMAL');

            $instanceData = [
                'request_id' => $request->id,
                'workflow_version_id' => $version->id,
                'current_step_id' => $firstStep->id,
                'status_id' => $instanceStatus->id,
                'started_at' => $submittedAt,
            ];
            if (Schema::hasColumn('workflow_instances', 'approval_route_id')) {
                $instanceData['approval_route_id'] = $route?->id;
            }
            $instance = $this->requestRepository->createWorkflowInstance($instanceData);

            $this->requestRepository->createRequestStatusHistory([
                'request_id' => $request->id,
                'old_status_id' => null,
                'new_status_id' => $requestStatus->id,
                'changed_by' => $requester->id,
                'comment' => 'Request submitted.',
                'changed_at' => $submittedAt,
            ]);

            $task = $this->requestRepository->createTask([
                'request_id' => $request->id,
                'assigned_to' => $assignee->user->id,
                'created_by' => $requester->id,
                'workflow_instance_id' => $instance->id,
                'workflow_version_id' => $version->id,
                'workflow_step_id' => $firstStep->id,
                'task_title' => 'Approval: '.$request->title,
                'description' => 'Review submitted request '.$request->reference_number.'.',
                'status_id' => $taskStatus->id,
                'priority_id' => $taskPriority->id,
            ]);

            DB::table('task_status_histories')->insert([
                'task_id' => $task->id,
                'old_status_id' => null,
                'new_status_id' => $taskStatus->id,
                'changed_by' => $requester->id,
                'comment' => 'Approval task assigned.',
                'changed_at' => $submittedAt,
            ]);

            app(TaskAssignmentHistoryWriter::class)->recordInitialAssignment(
                $task,
                $request,
                $instance,
                $firstStep,
                $requester,
                $assignee,
                $submittedAt
            );

            $this->notificationService->createForUserWithSystemMessage(
                $assignee->user,
                'TASK_ASSIGNED',
                'TASK_ASSIGNED',
                ['reference' => $request->reference_number],
                $task::class,
                $task->id
            );

            return $request->load([
                'requestType',
                'submittedRole',
                'status',
                'workflowInstance.workflowVersion',
                'tasks.workflowStep',
                'tasks.assignee',
            ]);
        });
    }

    private function findLookupValue(string $categoryCode, string $valueCode): LookupValue
    {
        $value = LookupValue::query()
            ->where('value_code', $valueCode)
            ->where('is_active', true)
            ->whereHas('category', function ($query) use ($categoryCode): void {
                $query
                    ->where('category_code', $categoryCode)
                    ->where('is_active', true);
            })
            ->first();

        if (! $value) {
            throw ValidationException::withMessages([
                'request' => "The active {$valueCode} status is not configured for {$categoryCode}.",
            ]);
        }

        return $value;
    }

    private function normalizeDescription(?string $description): ?string
    {
        $description = trim((string) $description);

        return $description === '' ? null : $description;
    }
}
