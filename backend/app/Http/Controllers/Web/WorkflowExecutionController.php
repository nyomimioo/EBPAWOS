<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\WorkflowTaskActionRequest;
use App\Models\Task;
use App\Services\WorkflowExecutionService;
use App\Services\SelectedRoleContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $tasks = $this->workflowExecutionService
            ->actionableTasksFor($request->user(), $role);

        return view('tasks.index', compact('tasks'));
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
            ->with('success', 'The workflow task was '.$this->successVerb($actionCode).'.');
    }

    private function successVerb(string $actionCode): string
    {
        return match ($actionCode) {
            'APPROVE' => 'approved',
            'REJECT' => 'rejected',
            'RETURN' => 'returned for correction',
        };
    }
}
