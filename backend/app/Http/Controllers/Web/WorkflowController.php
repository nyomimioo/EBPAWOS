<?php

namespace App\Http\Controllers\Web;

use App\Contracts\WorkflowServiceInterface;
use App\Filters\FilterInput;
use App\Filters\WorkflowFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflow\ActivateWorkflowRequest;
use App\Http\Requests\Workflow\DeactivateWorkflowRequest;
use App\Http\Requests\Workflow\ReactivateWorkflowRequest;
use App\Http\Requests\Workflow\StoreWorkflowRequest;
use App\Http\Requests\Workflow\UpdateWorkflowRequest;
use App\Models\Workflow;
use App\Models\RequestType;
use App\Models\LookupValue;
use App\Models\WorkflowVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkflowController extends Controller
{
    public function __construct(
        private WorkflowServiceInterface $workflowService
    ) {}

    public function index(Request $request): View
    {
        $filter = new WorkflowFilter;
        $requestTypes = RequestType::query()
            ->orderBy('type_name')
            ->get(['id', 'type_name']);
        $workflowStatuses = LookupValue::query()
            ->whereHas('category', fn ($query) => $query
                ->where('category_code', 'WORKFLOW_STATUS')
                ->where('is_active', true))
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'label']);
        $publicationStatuses = LookupValue::query()
            ->whereHas('category', fn ($query) => $query
                ->where('category_code', 'WORKFLOW_VERSION_STATUS')
                ->where('is_active', true))
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'label']);
        $versionNumbers = WorkflowVersion::query()
            ->distinct()
            ->orderBy('version_number')
            ->pluck('version_number')
            ->all();
        $filters = FilterInput::validateQuery($request, $filter, [
            'request_type_id' => [
                'nullable',
                'integer',
                Rule::in($requestTypes->modelKeys()),
            ],
            'status_id' => [
                'nullable',
                'integer',
                Rule::in($workflowStatuses->modelKeys()),
            ],
            'publication_status_id' => [
                'nullable',
                'integer',
                Rule::in($publicationStatuses->modelKeys()),
            ],
            'version_number' => [
                'nullable',
                'integer',
                'min:1',
                Rule::in($versionNumbers),
            ],
        ]);

        return view('workflows.index', [
            'workflows' => $this->workflowService->filterWorkflows($filters),
            'filters' => $filters,
            'requestTypes' => $requestTypes,
            'workflowStatuses' => $workflowStatuses,
            'publicationStatuses' => $publicationStatuses,
            'versionNumbers' => $versionNumbers,
            'activeFilterLabels' => array_filter([
                ! empty($filters['search']) ? 'Search applied' : null,
                ! empty($filters['request_type_id'])
                    ? 'Request type: '.($requestTypes->firstWhere('id', (int) $filters['request_type_id'])?->type_name ?? '')
                    : null,
                ! empty($filters['status_id'])
                    ? 'Status: '.($workflowStatuses->firstWhere('id', (int) $filters['status_id'])?->label ?? '')
                    : null,
                ! empty($filters['version_number']) ? 'Version: '.$filters['version_number'] : null,
                ! empty($filters['publication_status_id'])
                    ? 'Publication: '.($publicationStatuses->firstWhere('id', (int) $filters['publication_status_id'])?->label ?? '')
                    : null,
                ! empty($filters['date_from']) ? 'From: '.$filters['date_from'] : null,
                ! empty($filters['date_to']) ? 'To: '.$filters['date_to'] : null,
                ! empty($filters['sort_by']) && $filters['sort_by'] !== 'workflow_name'
                    ? 'Sort: '.ucwords(str_replace('_', ' ', $filters['sort_by']))
                    : null,
                ! empty($filters['sort_direction']) && $filters['sort_direction'] !== 'asc'
                    ? 'Direction: '.$filters['sort_direction']
                    : null,
                ! empty($filters['per_page']) && (int) $filters['per_page'] !== 15
                    ? 'Rows: '.$filters['per_page']
                    : null,
            ]),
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
            ->with('success', $this->systemMessageText('WORKFLOW_CREATED'));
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
            ->with('success', $this->systemMessageText('WORKFLOW_UPDATED'));
    }

    public function destroy(Request $request, Workflow $workflow): RedirectResponse
    {
        $this->workflowService->deleteUnusedDraftWorkflow(
            $workflow,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('workflows.index')
            ->with('success', __('Unused draft workflow deleted successfully.'));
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

        return back()->with('success', $this->systemMessageText('WORKFLOW_ACTIVATED'));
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

        return back()->with('success', $this->systemMessageText('WORKFLOW_DEACTIVATED'));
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

        return back()->with('success', $this->systemMessageText('WORKFLOW_REACTIVATED'));
    }

    public function archive(Request $request, Workflow $workflow): RedirectResponse
    {
        $this->workflowService->archiveWorkflow(
            $workflow,
            $request->user(),
            $request->ip()
        );

        return back()->with('success', __('Workflow archived successfully.'));
    }
}