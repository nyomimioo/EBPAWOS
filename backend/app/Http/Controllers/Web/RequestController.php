<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\ResubmitReturnedRequest;
use App\Http\Requests\StoreRequestSubmissionRequest;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestType;
use App\Services\RequestSubmissionService;
use App\Services\RequestFormSchemaSubmissionValidator;
use App\Services\RequestResubmissionSchemaResolver;
use App\Services\SystemSettingService;
use App\Services\WorkflowExecutionService;
use App\Services\WorkflowReleaseResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RequestController extends Controller
{
    public function __construct(
        private readonly RequestSubmissionService $requestSubmissionService,
        private readonly RequestFormSchemaSubmissionValidator $formSchemaSubmissionValidator,
        private readonly RequestResubmissionSchemaResolver $resubmissionSchemaResolver,
        private readonly SystemSettingService $systemSettingService,
        private readonly WorkflowExecutionService $workflowExecutionService,
        private readonly WorkflowReleaseResolver $workflowReleaseResolver
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('requests.view');

        $requests = EmployeeRequest::query()
            ->where('user_id', $request->user()->id)
            ->with(['requestType', 'status'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(15);

        return view('requests.index', compact('requests'));
    }

    public function create(Request $request): View
    {
        $this->authorize('requests.submit');

        $requestTypes = RequestType::query()
            ->where('is_active', true)
            ->orderBy('type_name')
            ->get();
        $selectedType = $request->filled('request_type_id')
            ? $requestTypes->firstWhere('id', (int) $request->query('request_type_id'))
            : null;
        $schemaVersion = $selectedType
            ? $this->workflowReleaseResolver->publishedFormSchemaVersionFor($selectedType)
            : null;
        $fields = $schemaVersion && $this->formSchemaSubmissionValidator->isUsable($schemaVersion)
            ? $this->formSchemaSubmissionValidator->inputFields($schemaVersion)
            : collect();
        $schemaUnavailable = $selectedType !== null && $fields->isEmpty();
        $maximumLeaveDurationDays = $selectedType?->type_name === 'Leave Request'
            ? $this->systemSettingService->readMaximumLeaveDurationDays()
            : null;

        return view('requests.create', compact(
            'requestTypes',
            'selectedType',
            'schemaVersion',
            'schemaUnavailable',
            'fields',
            'maximumLeaveDurationDays'
        ));
    }

    public function store(StoreRequestSubmissionRequest $request): RedirectResponse
    {
        $submittedRequest = $this->requestSubmissionService->submit(
            $request->validated(),
            $request->user(),
            (string) $request->ip(),
            $request->publishedSchemaVersionId()
        );

        return redirect()
            ->route('requests.show', $submittedRequest)
            ->with('success', 'Your request was submitted and the first approval task was assigned.');
    }

    public function resubmit(
        ResubmitReturnedRequest $request,
        EmployeeRequest $employeeRequest
    ): RedirectResponse {
        $this->workflowExecutionService->resubmit(
            $employeeRequest,
            $request->validated(),
            $request->user(),
            (string) $request->ip()
        );

        return redirect()
            ->route('requests.show', $employeeRequest)
            ->with('success', 'Your corrected request was resubmitted for review.');
    }

    public function show(Request $request, EmployeeRequest $employeeRequest): View
    {
        $this->authorize('requests.view');

        abort_unless(
            (int) $employeeRequest->user_id === (int) $request->user()->id,
            404
        );

        $employeeRequest->load([
            'requestType',
            'status',
            'workflowInstance.workflowVersion.workflow',
            'tasks.workflowStep',
            'tasks.assignee',
            'tasks.status',
            'workflowInstance.approvalActions.action',
            'workflowInstance.approvalActions.actedBy',
            'workflowInstance.approvalActions.workflowStep',
            'workflowInstance.approvalActions.selectedRole',
        ]);
        $resubmissionForm = $this->resubmissionSchemaResolver->resolve($employeeRequest);

        return view('requests.show', [
            'requestItem' => $employeeRequest,
            'resubmissionForm' => $resubmissionForm,
        ]);
    }
}
