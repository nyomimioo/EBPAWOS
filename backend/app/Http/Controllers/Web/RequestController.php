<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Filters\FilterInput;
use App\Filters\RequestFilter;
use App\Filters\RequestTypeCatalogFilter;
use App\Http\Requests\ResubmitReturnedRequest;
use App\Http\Requests\StoreRequestSubmissionRequest;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestType;
use App\Models\Department;
use App\Models\LookupValue;
use App\Models\Role;
use App\Models\User;
use App\Services\DataAccessScopeService;
use App\Services\RequestSubmissionService;
use App\Services\RequestFormSchemaSubmissionValidator;
use App\Services\RequestResubmissionSchemaResolver;
use App\Services\SelectedRoleContext;
use App\Services\WorkflowExecutionService;
use App\Services\WorkflowReleaseResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RequestController extends Controller
{
    public function __construct(
        private readonly RequestSubmissionService $requestSubmissionService,
        private readonly RequestFormSchemaSubmissionValidator $formSchemaSubmissionValidator,
        private readonly RequestResubmissionSchemaResolver $resubmissionSchemaResolver,
        private readonly WorkflowExecutionService $workflowExecutionService,
        private readonly WorkflowReleaseResolver $workflowReleaseResolver,
        private readonly DataAccessScopeService $dataAccessScope,
        private readonly SelectedRoleContext $selectedRoleContext,
        private readonly RequestFilter $requestFilter,
        private readonly RequestTypeCatalogFilter $requestTypeCatalogFilter
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('requests.view');

        $role = $this->selectedRoleContext->currentRole($request->user(), $request);
        abort_unless($role instanceof Role, 403);
        $baseQuery = $this->dataAccessScope->requests($request->user(), $role);
        $departmentIds = (clone $baseQuery)
            ->whereNotNull('requests.department_id')
            ->distinct()
            ->pluck('requests.department_id')
            ->all();
        $requestTypeIds = (clone $baseQuery)
            ->whereNotNull('requests.request_type_id')
            ->distinct()
            ->pluck('requests.request_type_id')
            ->all();
        $statusIds = (clone $baseQuery)
            ->whereNotNull('requests.status_id')
            ->distinct()
            ->pluck('requests.status_id')
            ->all();
        $requesterIds = (clone $baseQuery)
            ->whereNotNull('requests.user_id')
            ->distinct()
            ->pluck('requests.user_id')
            ->all();
        $departments = Department::query()
            ->whereIn('id', $departmentIds)
            ->orderBy('department_name')
            ->get(['id', 'department_name']);
        $requestTypes = RequestType::query()
            ->whereIn('id', $requestTypeIds)
            ->orderBy('type_name')
            ->get(['id', 'type_name']);
        $statuses = LookupValue::query()
            ->whereIn('id', $statusIds)
            ->orderBy('sort_order')
            ->get(['id', 'label']);
        $requesters = User::query()
            ->whereIn('id', $requesterIds)
            ->orderBy('name')
            ->get(['id', 'name']);
        $filters = FilterInput::validateQuery($request, $this->requestFilter, [
            'department_id' => ['nullable', 'integer', Rule::in($departmentIds)],
            'request_type_id' => ['nullable', 'integer', Rule::in($requestTypeIds)],
            'status_id' => ['nullable', 'integer', Rule::in($statusIds)],
            'requester_id' => ['nullable', 'integer', Rule::in($requesterIds)],
        ]);
        $filters = array_merge([
            'search' => '',
            'department_id' => '',
            'request_type_id' => '',
            'status_id' => '',
            'requester_id' => '',
            'date_from' => '',
            'date_to' => '',
            'sort_by' => 'submitted_at',
            'sort_direction' => 'desc',
            'per_page' => 15,
        ], $filters);
        $requests = $this->requestFilter->paginate(
            (clone $baseQuery)->with([
                'requestType',
                'status',
                'department',
                'user:id,name,employee_number',
            ]),
            $filters
        );
        $activeFilterLabels = array_filter([
            $filters['search'] !== '' ? 'Search applied' : null,
            $filters['department_id'] !== ''
                ? 'Department: '.($departments->firstWhere('id', (int) $filters['department_id'])?->department_name ?? '')
                : null,
            $filters['request_type_id'] !== ''
                ? 'Request type: '.($requestTypes->firstWhere('id', (int) $filters['request_type_id'])?->type_name ?? '')
                : null,
            $filters['status_id'] !== ''
                ? 'Status: '.($statuses->firstWhere('id', (int) $filters['status_id'])?->label ?? '')
                : null,
            $filters['requester_id'] !== ''
                ? 'Requester: '.($requesters->firstWhere('id', (int) $filters['requester_id'])?->name ?? '')
                : null,
            $filters['date_from'] !== '' ? 'From: '.$filters['date_from'] : null,
            $filters['date_to'] !== '' ? 'To: '.$filters['date_to'] : null,
            $filters['sort_by'] !== 'submitted_at'
                ? 'Sort: '.ucwords(str_replace('_', ' ', $filters['sort_by']))
                : null,
            $filters['sort_direction'] !== 'desc'
                ? 'Direction: '.$filters['sort_direction']
                : null,
            (int) $filters['per_page'] !== 15 ? 'Rows: '.$filters['per_page'] : null,
        ]);

        return view('requests.index', [
            'requests' => $requests,
            'filters' => $filters,
            'departments' => $departments,
            'requestTypes' => $requestTypes,
            'statuses' => $statuses,
            'requesters' => $requesters,
            'activeFilterLabels' => $activeFilterLabels,
            'selectedRole' => $role,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('requests.submit');

        $filters = array_merge([
            'search' => '',
            'sort_by' => 'type_name',
            'sort_direction' => 'asc',
        ], FilterInput::validateQuery($request, $this->requestTypeCatalogFilter));
        $filters['search'] = trim($filters['search']);

        $availableRequestTypeIds = RequestType::query()
            ->where('is_active', true)
            ->get()
            ->filter(fn (RequestType $requestType): bool => $this->workflowReleaseResolver
                ->isReadyForNewSubmissions($requestType))
            ->modelKeys();
        $requestTypes = $this->requestTypeCatalogFilter->sort(
            $this->requestTypeCatalogFilter->filter(
                RequestType::query()->whereIn('id', $availableRequestTypeIds),
                $filters
            ),
            $filters
        )->get();
        $requestTypes->each(function (RequestType $requestType): void {
            $schemaVersion = $this->workflowReleaseResolver
                ->publishedFormSchemaVersionFor($requestType);
            $requiredFieldLabels = $schemaVersion
                ? $this->formSchemaSubmissionValidator
                    ->inputFields($schemaVersion)
                    ->filter(fn ($field): bool => $field->is_required)
                    ->pluck('label')
                    ->values()
                : collect();

            $requestType->setAttribute('required_field_labels', $requiredFieldLabels);
        });

        $selectedRequestTypeId = filter_var(
            $request->query('request_type_id'),
            FILTER_VALIDATE_INT
        );
        $selectedType = $selectedRequestTypeId !== false
            ? $requestTypes->firstWhere('id', (int) $selectedRequestTypeId)
            : null;
        $unavailableSelection = $request->filled('request_type_id') && ! $selectedType;
        $schemaVersion = $selectedType
            ? $this->workflowReleaseResolver->publishedFormSchemaVersionFor($selectedType)
            : null;
        $fields = $schemaVersion && $this->formSchemaSubmissionValidator->isUsable($schemaVersion)
            ? $this->formSchemaSubmissionValidator->inputFields($schemaVersion)
            : collect();
        $schemaUnavailable = $selectedType !== null && (
            $fields->isEmpty()
            || ! $this->workflowReleaseResolver->isReadyForNewSubmissions($selectedType)
        );

        return view('requests.create', compact(
            'requestTypes',
            'filters',
            'selectedRequestTypeId',
            'selectedType',
            'unavailableSelection',
            'schemaVersion',
            'schemaUnavailable',
            'fields'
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
            ->with('success', $this->systemMessageText('REQUEST_SUBMITTED'));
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
            ->with('success', $this->systemMessageText('REQUEST_RESUBMITTED'));
    }

    public function show(Request $request, EmployeeRequest $employeeRequest): View
    {
        $this->authorize('requests.view');

        $role = $this->selectedRoleContext->currentRole($request->user(), $request);
        abort_unless($role instanceof Role, 403);
        abort_unless(
            $this->dataAccessScope
                ->requests($request->user(), $role)
                ->whereKey($employeeRequest->getKey())
                ->exists(),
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
