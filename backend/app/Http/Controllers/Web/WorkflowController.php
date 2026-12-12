<?php

namespace App\Http\Controllers\Web;

use App\Contracts\WorkflowServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflow\ActivateWorkflowRequest;
use App\Http\Requests\Workflow\DeactivateWorkflowRequest;
use App\Http\Requests\Workflow\ReactivateWorkflowRequest;
use App\Http\Requests\Workflow\StoreWorkflowRequest;
use App\Http\Requests\Workflow\UpdateWorkflowRequest;
use App\Models\Workflow;
use App\Models\RequestType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkflowController extends Controller
{
    public function __construct(
        private WorkflowServiceInterface $workflowService
    ) {}

    public function index(Request $request): View
    {
        return view('workflows.index', [
            'workflows' => $this->workflowService->getWorkflows(
                $request->string('search')->toString()
            ),
            'search' => $request->string('search')->toString(),
        ]);
    }

    public function create(): View
    {
        return view('workflows.create', [
            'requestTypes' => RequestType::query()
                ->where('is_active', true)
                ->orderBy('type_name')
                ->get(),
        ]);
    }

    public function store(StoreWorkflowRequest $request): RedirectResponse
    {
        $this->workflowService->createWorkflow(
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('workflows.index')
            ->with('success', 'Workflow created successfully.');
    }

    public function edit(Workflow $workflow): View
    {
        return view('workflows.edit', [
            'workflow' => $workflow,
            'requestTypes' => RequestType::query()
                ->where('is_active', true)
                ->orWhere('id', $workflow->request_type_id)
                ->orderBy('type_name')
                ->get(),
        ]);
    }

    public function update(
        UpdateWorkflowRequest $request,
        Workflow $workflow
    ): RedirectResponse {
        $this->workflowService->updateWorkflow(
            $workflow,
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('workflows.index')
            ->with('success', 'Workflow updated successfully.');
    }

    public function activate(
        ActivateWorkflowRequest $request,
        Workflow $workflow
    ): RedirectResponse {
        $this->workflowService->activateWorkflow(
            $workflow,
            $request->user(),
            $request->ip()
        );

        return back()->with('success', 'Workflow activated successfully.');
    }

    public function deactivate(
        DeactivateWorkflowRequest $request,
        Workflow $workflow
    ): RedirectResponse {
        $this->workflowService->deactivateWorkflow(
            $workflow,
            $request->user(),
            $request->ip()
        );

        return back()->with('success', 'Workflow deactivated successfully.');
    }

    public function reactivate(
        ReactivateWorkflowRequest $request,
        Workflow $workflow
    ): RedirectResponse {
        $this->workflowService->reactivateWorkflow(
            $workflow,
            $request->user(),
            $request->ip()
        );

        return back()->with('success', 'Workflow reactivated successfully.');
    }
}