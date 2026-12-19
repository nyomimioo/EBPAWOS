<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRequestSubmissionRequest;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestType;
use App\Services\RequestSubmissionService;
use App\Services\SystemSettingService;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RequestController extends Controller
{
    public function __construct(
        private readonly RequestSubmissionService $requestSubmissionService,
        private readonly WorkflowConditionFieldRegistry $fieldRegistry,
        private readonly SystemSettingService $systemSettingService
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
        $fields = $selectedType
            ? $this->fieldRegistry->getFieldsForRequestType($selectedType->type_name)
            : [];
        $maximumLeaveDurationDays = $selectedType?->type_name === 'Leave Request'
            ? $this->systemSettingService->readMaximumLeaveDurationDays()
            : null;

        return view('requests.create', compact(
            'requestTypes',
            'selectedType',
            'fields',
            'maximumLeaveDurationDays'
        ));
    }

    public function store(StoreRequestSubmissionRequest $request): RedirectResponse
    {
        $submittedRequest = $this->requestSubmissionService->submit(
            $request->validated(),
            $request->user()
        );

        return redirect()
            ->route('requests.show', $submittedRequest)
            ->with('success', 'Your request was submitted and the first approval task was assigned.');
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
        ]);

        return view('requests.show', ['requestItem' => $employeeRequest]);
    }
}
