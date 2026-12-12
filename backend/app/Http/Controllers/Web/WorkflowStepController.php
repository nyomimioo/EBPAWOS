<?php

namespace App\Http\Controllers\Web;

use App\Contracts\WorkflowStepServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflow\StoreWorkflowStepRequest;
use App\Http\Requests\Workflow\UpdateWorkflowStepRequest;
use App\Models\Department;
use App\Models\LookupValue;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkflowStepController extends Controller
{
    public function __construct(
        private WorkflowStepServiceInterface $stepService
    ) {}

    public function index(Workflow $workflow, WorkflowVersion $version): View
    {
        $this->authorize('workflows.view');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);

        return view('workflow-steps.index', [
            'workflow' => $workflow->load('requestType'),
            'version' => $version->load('status'),
            'steps' => $this->stepService->getSteps($version->id),
        ]);
    }

    public function create(Workflow $workflow, WorkflowVersion $version): View
    {
        $this->authorize('workflows.update');
        $this->ensureVersionBelongsToWorkflow($workflow, $version);
        $this->ensureDraft($version);

        return view('workflow-steps.create', [
            'workflow' => $workflow,
            'version' => $version,
            'roles' => Role::query()
                ->orderBy('role_name')
                ->get(['id', 'role_name']),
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
            $request->safe()->only([
                'step_name',
                'assignee_type',
                'assigned_role_id',
                'assigned_user_id',
            ]),
            $request->user(),
            $request->ip()
        );

        return $this->redirectToSteps($workflow, $version)
            ->with('success', 'Workflow step created successfully.');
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

        $step->load('assignedUser.department', 'assignedUser.roles');

        return view('workflow-steps.edit', [
            'workflow' => $workflow,
            'version' => $version,
            'step' => $step,
            'roles' => Role::query()
                ->orderBy('role_name')
                ->get(['id', 'role_name']),
        ]);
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
            $request->safe()->only([
                'step_name',
                'assignee_type',
                'assigned_role_id',
                'assigned_user_id',
            ]),
            $request->user(),
            $request->ip()
        );

        return $this->redirectToSteps($workflow, $version)
            ->with('success', 'Workflow step updated successfully.');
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
            ->with('success', 'Workflow step deleted successfully.');
    }

    public function departmentsForRole(Request $request): JsonResponse
    {
        $this->authorize('workflows.update');

        $validated = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
        ]);

        $role = Role::query()->findOrFail($validated['role_id']);

        $departments = Department::query()
            ->where('is_active', true);

        if ($role->role_name === 'Department Manager') {
            $activeStatusId = $this->activeManagerStatusId();

            if (!$activeStatusId) {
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
                                $roleQuery->where('roles.id', $role->id);
                            }
                        );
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
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'department_id' => [
                'required',
                'integer',
                'exists:departments,id',
            ],
        ]);

        $role = Role::query()->findOrFail($validated['role_id']);

        $employees = User::query();

        if ($role->role_name === 'Department Manager') {
            $activeStatusId = $this->activeManagerStatusId();

            if (!$activeStatusId) {
                return response()->json([]);
            }

            $employees
                ->whereHas('roles', function (Builder $roleQuery) use ($role) {
                    $roleQuery->where('roles.id', $role->id);
                })
                ->whereHas(
                    'departmentManagerAssignments',
                    function (Builder $assignmentQuery) use (
                        $validated,
                        $activeStatusId
                    ) {
                        $assignmentQuery
                            ->where(
                                'department_id',
                                $validated['department_id']
                            )
                            ->where('status_id', $activeStatusId)
                            ->whereIn('assignment_type', ['PRIMARY', 'ACTING']);
                    }
                );
        } else {
            $employees
                ->where('department_id', $validated['department_id'])
                ->whereHas('department', function (Builder $query) {
                    $query->where('is_active', true);
                })
                ->whereHas('roles', function (Builder $roleQuery) use ($role) {
                    $roleQuery->where('roles.id', $role->id);
                });
        }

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
        $query->whereHas('roles', function (Builder $roleQuery) use ($role) {
            $roleQuery->where('roles.id', $role->id);
        });
    }

    private function activeManagerStatusId(): ?int
    {
        return LookupValue::query()
            ->where('value_code', 'ACTIVE')
            ->whereHas('category', function (Builder $query) {
                $query->where(
                    'category_code',
                    'MANAGER_ASSIGNMENT_STATUS'
                );
            })
            ->value('id');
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

