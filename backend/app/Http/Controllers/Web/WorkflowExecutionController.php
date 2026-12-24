<?php

namespace App\Http\Controllers\Web;

use App\Filters\FilterInput;
use App\Filters\TaskFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkflowTaskActionRequest;
use App\Models\Request as EmployeeRequest;
use App\Models\Role;
use App\Models\Task;
use App\Services\SelectedRoleContext;
use App\Services\WorkflowExecutionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkflowExecutionController extends Controller
{
    public function __construct(
        private readonly WorkflowExecutionService $workflowExecutionService,
        private readonly SelectedRoleContext $selectedRoleContext
    ) {}

    public function index(Request $request): View
    {
        $role = $this->selectedRoleContext->currentRole($request->user(), $request);
        abort_unless($role, 403, 'Select an active role before viewing approval tasks.');
        $filter = new TaskFilter;
        $options = $this->workflowExecutionService
            ->actionableTaskFilterOptionsFor($request->user(), $role);
        $filters = FilterInput::validateQuery($request, $filter, [
            'status_id' => ['nullable', 'integer', Rule::in($options['statuses']->modelKeys())],
            'assigned_role_id' => ['nullable', 'integer', Rule::in($options['roles']->modelKeys())],
            'assignee_id' => ['nullable', 'integer', Rule::in($options['assignees']->modelKeys())],
            'workflow_id' => ['nullable', 'integer', Rule::in($options['workflows']->modelKeys())],
        ]);
        $filters = array_merge([
            'search' => '',
            'status_id' => '',
            'assigned_role_id' => '',
            'assignee_id' => '',
            'workflow_id' => '',
            'date_from' => '',
            'date_to' => '',
            'sort_by' => 'created_at',
            'sort_direction' => 'desc',
            'per_page' => 25,
        ], $filters);

        $tasks = $this->workflowExecutionService
            ->actionableTasksFor($request->user(), $role, $filters);

        $activeFilterLabels = array_filter([
            $filters['search'] !== '' ? 'Search applied' : null,
            $filters['status_id'] !== ''
                ? 'Status: '.($options['statuses']->firstWhere('id', (int) $filters['status_id'])?->label ?? '')
                : null,
            $filters['assigned_role_id'] !== ''
                ? 'Assigned role: '.($options['roles']->firstWhere('id', (int) $filters['assigned_role_id'])?->role_name ?? '')
                : null,
            $filters['assignee_id'] !== ''
                ? 'Assignee: '.($options['assignees']->firstWhere('id', (int) $filters['assignee_id'])?->name ?? '')
                : null,
            $filters['workflow_id'] !== ''
                ? 'Workflow: '.($options['workflows']->firstWhere('id', (int) $filters['workflow_id'])?->workflow_name ?? '')
                : null,
            $filters['date_from'] !== '' ? 'From: '.$filters['date_from'] : null,
            $filters['date_to'] !== '' ? 'To: '.$filters['date_to'] : null,
            $filters['sort_by'] !== 'created_at'
                ? 'Sort: '.ucwords(str_replace('_', ' ', $filters['sort_by']))
                : null,
            $filters['sort_direction'] !== 'desc'
                ? 'Direction: '.$filters['sort_direction']
                : null,
            (int) $filters['per_page'] !== 25 ? 'Rows: '.$filters['per_page'] : null,
        ]);

        return view('tasks.index', compact('tasks', 'filters', 'options', 'activeFilterLabels'));
    }

    public function show(Request $request, Task $task): View
    {
        $this->workflowExecutionService->assertCanView($task, $request->user(), $request);
        $task->load([
            'request.requestType',
            'request.status',
            'workflowInstance',
            'workflowStep.assignedRole',
            'workflowStep.eligibilityRole',
            'assignee',
        ]);

        return view('tasks.show', compact('task'));
    }

    public function approve(WorkflowTaskActionRequest $request, Task $task): RedirectResponse
    {
        return $this->act($request, $task, 'APPROVE');
    }

    public function reject(WorkflowTaskActionRequest $request, Task $task): RedirectResponse
    {
        return $this->act($request, $task, 'REJECT');
    }

    public function returnForCorrection(WorkflowTaskActionRequest $request, Task $task): RedirectResponse
    {
        return $this->act($request, $task, 'RETURN');
    }

    public function recoverLeaveApprovalSequence(
        Request $request,
        EmployeeRequest $employeeRequest
    ): RedirectResponse {
        $role = $this->selectedRoleContext->currentRole($request->user(), $request);
        abort_unless($role instanceof Role, 403);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $this->workflowExecutionService->recoverPendingLeaveRequest(
            (int) $employeeRequest->id,
            $validated['reason'],
            $request->user(),
            $role,
            (string) $request->ip()
        );

        return redirect()
            ->route('requests.show', $employeeRequest)
            ->with('success', 'The approval sequence recovery was recorded and the Manager task was created.');
    }

    private function act(
        WorkflowTaskActionRequest $request,
        Task $task,
        string $actionCode
    ): RedirectResponse {
        $this->workflowExecutionService->act(
            (int) $task->id,
            $actionCode,
            $request->validated('comments'),
            $request->user(),
            $request
        );

        return redirect()
            ->route('tasks.index')
            ->with('success', $this->systemMessageText(match ($actionCode) {
                'APPROVE' => 'TASK_APPROVED',
                'REJECT' => 'TASK_REJECTED',
                'RETURN' => 'TASK_RETURNED',
            }));
    }
}
