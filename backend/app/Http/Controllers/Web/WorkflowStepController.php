<?php

namespace App\Http\Controllers\Web;

use App\Contracts\WorkflowStepServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflow\StoreWorkflowStepRequest;
use App\Http\Requests\Workflow\UpdateWorkflowStepRequest;
use App\Http\Requests\Workflow\WorkflowStepRequest;
use App\Models\Department;
use App\Models\LookupValue;
use App\Models\OfficerResponsibilityDefinition;
use App\Models\Role;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use App\Services\WorkflowStepAssigneeEligibility;
use App\Support\Workflow\WorkflowApprovalAuthority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkflowStepController extends Controller
{
    public function __construct(
        private WorkflowStepServiceInterface $stepService,
        private WorkflowStepAssigneeEligibility $assigneeEligibility
    ) {}

    public function index(Workflow $workflow, WorkflowVersion $version): View
    {
        $this->authorize('workflows.view');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $version->load('status');
        $canEditVersion = $version->status?->value_code === 'DRAFT'
            && (
                ! Schema::hasTable('workflow_instances')
                || ! $version->instances()->exists()
            );

        return view('workflow-steps.index', [
            'workflow' => $workflow->load('requestType'),
            'version' => $version,
            'canEditVersion' => $canEditVersion,
            'steps' => $this->stepService->getSteps($version->id),
            'routes' => $this->routesForVersion($version, true),
        ]);
    }

    public function create(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version
    ): View {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureDraft($version);

        $routes = $this->routesForVersion($version);
        $requestedRouteId = $request->query('approval_route_id');
        $selectedRoute = $requestedRouteId === null
            ? $routes->firstWhere('is_default', true)
            : $routes->firstWhere('id', (int) $requestedRouteId);

        if ($requestedRouteId !== null) {
            abort_unless($selectedRoute, 404);
        }

        return view('workflow-steps.create', [
            'workflow' => $workflow,
            'version' => $version,
            'selectedRoute' => $selectedRoute,
            'roles' => Role::query()
                ->where('is_active', true)
                ->where('role_name', '!=', WorkflowApprovalAuthority::SYSTEM_ADMINISTRATOR_ROLE)
                ->orderBy('role_name')
                ->get(['id', 'role_name']),
            'responsibilities' => $this->responsibilitiesForWorkflow($workflow),
            'routes' => $routes,
        ]);
    }

    public function store(
        StoreWorkflowStepRequest $request,
        Workflow $workflow,
        WorkflowVersion $version
    ): RedirectResponse {
        $this->ensureVersionBelongsToWorkflow($workflow, $version);

        $this->stepService->createStep(
            $version,
            $this->stepData($request),
            $request->user(),
            $request->ip()
        );

        return $this->redirectToSteps($workflow, $version)
            ->with('success', $this->systemMessageText('WORKFLOW_STEP_CREATED'));
    }

    public function edit(
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowStep $step
    ): View {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureStepBelongsToVersion($version, $step);
        $this->ensureDraft($version);

        $step->load([
            'assignedUser.department',
            'assignedUser.roles',
            'approvalRoute',
            'eligibilityRole',
            'eligibilityDepartment',
            'officerResponsibility',
        ]);

        return view('workflow-steps.edit', [
            'workflow' => $workflow,
            'version' => $version,
            'step' => $step,
            'roles' => Role::query()
                ->where('is_active', true)
                ->where('role_name', '!=', WorkflowApprovalAuthority::SYSTEM_ADMINISTRATOR_ROLE)
                ->orderBy('role_name')
                ->get(['id', 'role_name']),
            'responsibilities' => $this->responsibilitiesForWorkflow($workflow),
            'routes' => $this->routesForVersion($version),
        ]);
    }

    private function routesForVersion(
        WorkflowVersion $version,
        bool $withStepCount = false
    ): Collection {
        if (! Schema::hasTable('approval_routes')) {
            return collect();
        }

        $query = $version->approvalRoutes();
        if ($withStepCount) {
            $query->withCount('steps');
        } else {
            $query->where('is_active', true)->orderByDesc('is_default');
        }

        return $query->get();
    }

    private function responsibilitiesForWorkflow(Workflow $workflow): \Illuminate\Database\Eloquent\Collection
    {
        if (! Schema::hasTable('officer_responsibility_definitions')) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        return OfficerResponsibilityDefinition::query()
            ->with('officerRole:id,role_name')
            ->where('is_active', true)
            ->whereHas('requestTypes', fn ($query) => $query
                ->whereKey($workflow->request_type_id)
                ->where('request_types.is_active', true))
            ->orderBy('name')
            ->get();
    }

    public function update(
        UpdateWorkflowStepRequest $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowStep $step
    ): RedirectResponse {
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureStepBelongsToVersion($version, $step);

        $this->stepService->updateStep(
            $version,
            $step,
            $this->stepData($request),
            $request->user(),
            $request->ip()
        );

        return $this->redirectToSteps($workflow, $version)
            ->with('success', $this->systemMessageText('WORKFLOW_STEP_UPDATED'));
    }

    public function move(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowStep $step
    ): RedirectResponse {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureStepBelongsToVersion($version, $step);

        $validated = $request->validate([
            'direction' => ['required', 'in:up,down'],
        ]);

        $this->stepService->moveStep(
            $version,
            $step,
            $validated['direction'],
            $request->user(),
            $request->ip()
        );

        return $this->redirectToSteps($workflow, $version)
            ->with('success', $this->systemMessageText('WORKFLOW_STEP_ORDER_UPDATED'));
    }

    public function destroy(
        Request $request,
        Workflow $workflow,
        WorkflowVersion $version,
        WorkflowStep $step
    ): RedirectResponse {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureStepBelongsToVersion($version, $step);

        $this->stepService->deleteStep(
            $version,
            $step,
            $request->user(),
            $request->ip()
        );

        return $this->redirectToSteps($workflow, $version)
            ->with('success', $this->systemMessageText('WORKFLOW_STEP_DELETED'));
    }

    public function departmentsForRole(Request $request): JsonResponse
    {
        $this->authorize('workflows.update');

        $validated = $request->validate([
            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where('is_active', true),
            ],
        ]);

        $role = Role::query()
            ->where('is_active', true)
            ->findOrFail($validated['role_id']);
        abort_unless(
            WorkflowApprovalAuthority::mayActInRole($role->role_name),
            422,
            'The System Administrator role cannot be configured as a workflow approver.'
        );

        $departments = Department::query()
            ->where('is_active', true);

        if ($role->role_name === 'Department Manager') {
            $activeStatusId = $this->activeManagerStatusId();

            if (! $activeStatusId) {
                return response()->json([]);
            }

            $departments->whereHas(
                'managerAssignments',
                function (Builder $assignmentQuery) use (
                    $activeStatusId,
                    $role
                ) {
                    $assignmentQuery
                        ->where('status_id', $activeStatusId)
                        ->whereIn('assignment_type', ['PRIMARY', 'ACTING'])
                        ->whereHas(
                            'user.roles',
                            function (Builder $roleQuery) use ($role) {
                                $roleQuery
                                    ->where('roles.id', $role->id)
                                    ->where('roles.is_active', true);
                            }
                        )
                        ->whereHas('user.accountStatus', function (Builder $statusQuery): void {
                            $this->activeAccountStatus($statusQuery);
                        });
                }
            );
        } else {
            $departments->whereHas(
                'users',
                function (Builder $userQuery) use ($role) {
                    $this->applyRoleEligibility($userQuery, $role);
                }
            );
        }

        return response()->json(
            $departments
                ->orderBy('department_name')
                ->get(['id', 'department_name'])
        );
    }

    public function employeesForRoleAndDepartment(
        Request $request
    ): JsonResponse {
        $this->authorize('workflows.update');

        $validated = $request->validate([
            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where('is_active', true),
            ],
            'department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ],
        ]);

        $role = Role::query()
            ->where('is_active', true)
            ->findOrFail($validated['role_id']);
        $department = Department::query()
            ->where('is_active', true)
            ->findOrFail($validated['department_id']);
        $employees = $this->assigneeEligibility
            ->eligibleUsersQuery($role, $department);

        return response()->json(
            $employees
                ->orderBy('employee_number')
                ->get([
                    'id',
                    'employee_number',
                    'name',
                    'company_email',
                ])
        );
    }

    private function applyRoleEligibility(
        Builder $query,
        Role $role
    ): void {
        $query
            ->whereHas('roles', function (Builder $roleQuery) use ($role): void {
                $roleQuery
                    ->where('roles.id', $role->id)
                    ->where('roles.is_active', true);
            })
            ->whereHas('accountStatus', function (Builder $statusQuery): void {
                $this->activeAccountStatus($statusQuery);
            });
    }

    private function activeManagerStatusId(): ?int
    {
        return LookupValue::query()
            ->where('value_code', 'ACTIVE')
            ->where('is_active', true)
            ->whereHas('category', function (Builder $query) {
                $query->where(
                    'category_code',
                    'MANAGER_ASSIGNMENT_STATUS'
                )->where('is_active', true);
            })
            ->value('id');
    }

    private function activeAccountStatus(Builder $query): void
    {
        $query
            ->where('value_code', 'ACTIVE')
            ->where('is_active', true)
            ->whereHas('category', function (Builder $categoryQuery): void {
                $categoryQuery
                    ->where('category_code', 'ACCOUNT_STATUS')
                    ->where('is_active', true);
            });
    }

    private function stepData(WorkflowStepRequest $request): array
    {
        $data = $request->safe()->only([
            'step_name',
            'approval_route_id',
            'assignee_type',
            'assigned_role_id',
            'assigned_user_id',
            'officer_responsibility_id',
            'filter_role_id',
            'filter_department_id',
        ]);

        if ($data['assignee_type'] === 'USER') {
            $data['eligibility_role_id'] = (int) $data['filter_role_id'];
            $data['eligibility_department_id'] = (int) $data['filter_department_id'];
        } else {
            $data['eligibility_role_id'] = null;
            $data['eligibility_department_id'] = null;
        }

        unset($data['filter_role_id'], $data['filter_department_id']);

        return $data;
    }

    private function ensureVersionBelongsToWorkflow(
        Workflow $workflow,
        WorkflowVersion $version
    ): void {
        abort_unless($version->workflow_id === $workflow->id, 404);
    }

    private function ensureStepBelongsToVersion(
        WorkflowVersion $version,
        WorkflowStep $step
    ): void {
        abort_unless($step->workflow_version_id === $version->id, 404);
    }

    private function ensureDraft(WorkflowVersion $version): void
    {
        abort_unless($version->status?->value_code === 'DRAFT', 403);
        abort_if(
            Schema::hasTable('workflow_instances') && $version->instances()->exists(),
            403,
            'A Workflow Version used by a submitted request is configuration-locked.'
        );
    }

    private function redirectToSteps(
        Workflow $workflow,
        WorkflowVersion $version
    ): RedirectResponse {
        return redirect()->route('workflows.versions.steps.index', [
            'workflow' => $workflow,
            'version' => $version,
        ]);
    }
}
