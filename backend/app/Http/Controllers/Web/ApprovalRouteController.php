<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRoute;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\ApprovalRouteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApprovalRouteController extends Controller
{
    public function __construct(
        private readonly ApprovalRouteService $routeService
    ) {}

    public function index(Workflow $workflow, WorkflowVersion $version): View
    {
        $this->authorize('workflows.view');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);

        return view('workflow-approval-routes.index', [
            'workflow' => $workflow,
            'version' => $version->load('status', 'requestFormSchemaVersion'),
            'routes' => $this->routeService->getRoutes($version),
        ]);
    }

    public function store(Request $request, Workflow $workflow, WorkflowVersion $version): RedirectResponse
    {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        abort_unless($version->status?->value_code === 'DRAFT', 403);
        $validated = $request->validate([
            'route_name' => ['required', 'string', 'max:150'],
        ]);

        $this->routeService->createRoute(
            $version,
            $validated['route_name'],
            $request->user(),
            $request->ip()
        );

        return redirect()->route('workflows.versions.routes.index', [$workflow, $version])
            ->with('success', $this->systemMessageText('APPROVAL_ROUTE_CREATED'));
    }

    public function setDefault(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version,
        ApprovalRoute $route
    ): RedirectResponse {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        abort_unless((int) $route->workflow_version_id === (int) $version->id, 404);

        $this->routeService->setDefault(
            $version,
            $route,
            $request->user(),
            $request->ip()
        );

        return redirect()->route('workflows.versions.routes.index', [$workflow, $version])
            ->with('success', $this->systemMessageText('DEFAULT_APPROVAL_ROUTE_UPDATED'));
    }

    public function destroy(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version,
        ApprovalRoute $route
    ): RedirectResponse {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        abort_unless((int) $route->workflow_version_id === (int) $version->id, 404);

        $this->routeService->deleteRoute(
            $version,
            $route,
            $request->user(),
            $request->ip()
        );

        return redirect()->route('workflows.versions.routes.index', [$workflow, $version])
            ->with('success', $this->systemMessageText('APPROVAL_ROUTE_DELETED'));
    }

    private function ensureVersionBelongsToWorkflow(
        Workflow $workflow,
        WorkflowVersion $version
    ): void {
        abort_unless((int) $version->workflow_id === (int) $workflow->id, 404);
    }
}
