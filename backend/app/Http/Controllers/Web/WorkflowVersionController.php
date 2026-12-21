<?php

namespace App\Http\Controllers\Web;

use App\Contracts\WorkflowVersionServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflow\PinWorkflowFormSchemaRequest;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkflowVersionController extends Controller
{
    public function __construct(
        private WorkflowVersionServiceInterface $workflowVersionService
    ) {}

    public function index(Workflow $workflow): View
    {
        $this->authorize('workflows.view');
        $versions = $this->workflowVersionService->getVersions($workflow->id);
        $versions->load('requestFormSchemaVersion.schema');
        $versions->loadCount('instances');

        return view('workflow-versions.index', [
            'workflow' => $workflow->load('requestType', 'status'),
            'versions' => $versions,
            'formSchemaVersions' => $this->workflowVersionService
                ->availableFormSchemaVersions($workflow),
        ]);
    }

    public function store(Request $request, Workflow $workflow): RedirectResponse
    {
        $this->authorize('workflows.update');

        $this->workflowVersionService->createVersion(
            $workflow,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('workflows.versions.index', $workflow)
            ->with('success', $this->systemMessageText('WORKFLOW_VERSION_CREATED'));
    }

    public function pinFormSchema(
        PinWorkflowFormSchemaRequest $request,
        Workflow $workflow,
        WorkflowVersion $version
    ): RedirectResponse {
        abort_unless($version->workflow_id === $workflow->id, 404);

        $this->workflowVersionService->pinFormSchemaVersion(
            $workflow,
            $version,
            (int) $request->validated('request_form_schema_version_id'),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('workflows.versions.index', $workflow)
            ->with('success', $this->systemMessageText('WORKFLOW_FORM_SCHEMA_PINNED'));
    }

    public function publish(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version
    ): RedirectResponse {
        $this->authorize('workflow-versions.publish');

        abort_unless(
            $version->workflow_id === $workflow->id,
            404
        );

        $this->workflowVersionService->publishVersion(
            $version,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('workflows.versions.index', $workflow)
            ->with('success', $this->systemMessageText('WORKFLOW_VERSION_PUBLISHED'));
    }
}