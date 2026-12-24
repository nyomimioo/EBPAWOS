<?php

namespace App\Services;

use App\Contracts\WorkflowStepRepositoryInterface;
use App\Contracts\WorkflowStepServiceInterface;
use App\Models\ApprovalRoute;
use App\Models\AuditLog;
use App\Models\OfficerResponsibilityDefinition;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use App\Support\Workflow\WorkflowApprovalAuthority;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WorkflowStepService implements WorkflowStepServiceInterface
{
    public function __construct(
        private WorkflowStepRepositoryInterface $stepRepository
    ) {}

    public function getSteps(int $versionId): Collection
    {
        return $this->stepRepository->getByVersion($versionId);
    }

    public function createStep(
        WorkflowVersion $version,
        array $data,
        User $actor,
        string $ip
    ): WorkflowStep {
        return DB::transaction(function () use ($version, $data, $actor, $ip) {
            $version = $this->lockDraftVersion($version);
            $this->ensureApproverRoleAllowed($data);
            $this->ensureOfficerResponsibility($version, $data);
            $data = $this->normalizeLegacyOfficerResponsibility($data);
            $route = $this->resolveRoute($version, $data['approval_route_id'] ?? null);

            $stepData = [
                ...$data,
                'workflow_version_id' => $version->id,
                'step_order' => (int) $version->steps()->max('step_order') + 1,
            ];
            unset($stepData['approval_route_id']);
            if ($route) {
                $stepData['approval_route_id'] = $route->id;
                $stepData['route_step_order'] = (int) $route->steps()->max('route_step_order') + 1;
            }

            $step = $this->stepRepository->create($stepData);

            $this->writeAuditLog($actor, 'WORKFLOW_STEP_CREATED', $step, $ip);

            return $step->load(['assignedRole', 'assignedUser']);
        });
    }

    public function moveStep(
        WorkflowVersion $version,
        WorkflowStep $step,
        string $direction,
        User $actor,
        string $ip
    ): void {
        if (! in_array($direction, ['up', 'down'], true)) {
            throw ValidationException::withMessages([
                'direction' => 'Choose whether to move the step up or down.',
            ]);
        }

        DB::transaction(function () use ($version, $step, $direction, $actor, $ip) {
            $version = $this->lockDraftVersion($version);
            $step = WorkflowStep::query()
                ->where('workflow_version_id', $version->id)
                ->lockForUpdate()
                ->findOrFail($step->id);

            $routeScoped = Schema::hasColumn('workflow_steps', 'route_step_order')
                && $step->approval_route_id !== null;
            $orderColumn = $routeScoped ? 'route_step_order' : 'step_order';
            $neighborQuery = $version->steps()
                ->when($routeScoped, fn ($query) => $query->where(
                    'approval_route_id',
                    $step->approval_route_id
                ))
                ->where(
                    $orderColumn,
                    $direction === 'up' ? '<' : '>',
                    $step->{$orderColumn}
                )
                ->orderBy($orderColumn, $direction === 'up' ? 'desc' : 'asc');

            $neighbor = $neighborQuery->lockForUpdate()->first();

            if (! $neighbor) {
                return;
            }

            $stepOrder = (int) $step->{$orderColumn};
            $neighborOrder = (int) $neighbor->{$orderColumn};
            $temporaryOrder = (int) $version->steps()
                ->when($routeScoped, fn ($query) => $query->where(
                    'approval_route_id',
                    $step->approval_route_id
                ))
                ->max($orderColumn) + 1;

            $step->update([$orderColumn => $temporaryOrder]);
            $neighbor->update([$orderColumn => $stepOrder]);
            $step->update([$orderColumn => $neighborOrder]);

            $this->writeAuditLog($actor, 'WORKFLOW_STEP_REORDERED', $step, $ip);
        });
    }

    public function updateStep(
        WorkflowVersion $version,
        WorkflowStep $step,
        array $data,
        User $actor,
        string $ip
    ): WorkflowStep {
        return DB::transaction(function () use ($version, $step, $data, $actor, $ip) {
            $version = $this->lockDraftVersion($version);
            $step = WorkflowStep::query()
                ->where('workflow_version_id', $version->id)
                ->lockForUpdate()
                ->findOrFail($step->id);

            $this->ensureApproverRoleAllowed($data, $step);
            $this->ensureOfficerResponsibility($version, $data, $step);
            $data = $this->normalizeLegacyOfficerResponsibility($data);
            $oldRouteId = $step->approval_route_id;
            $route = $this->resolveRoute($version, $data['approval_route_id'] ?? null);
            unset($data['approval_route_id']);

            if ($route && (int) $route->id !== (int) $oldRouteId) {
                $data['approval_route_id'] = $route->id;
                $data['route_step_order'] = (int) $route->steps()->max('route_step_order') + 1;
            } elseif ($route) {
                $data['approval_route_id'] = $route->id;
                unset($data['route_step_order']);
            }

            $this->stepRepository->update($step, $data);

            if ($oldRouteId && $route && (int) $oldRouteId !== (int) $route->id) {
                $this->normalizeRouteStepOrder((int) $oldRouteId);
            }

            $this->writeAuditLog($actor, 'WORKFLOW_STEP_UPDATED', $step, $ip);

            return $step->fresh(['assignedRole', 'assignedUser']);
        });
    }

    public function deleteStep(
        WorkflowVersion $version,
        WorkflowStep $step,
        User $actor,
        string $ip
    ): void {
        DB::transaction(function () use ($version, $step, $actor, $ip) {
            $version = $this->lockDraftVersion($version);
            $step = WorkflowStep::query()
                ->where('workflow_version_id', $version->id)
                ->withCount(['tasks', 'approvalActions', 'currentInWorkflowInstances', 'historiesFromStep', 'historiesToStep'])
                ->lockForUpdate()
                ->findOrFail($step->id);

            if (
                $step->tasks_count ||
                $step->approval_actions_count ||
                $step->current_in_workflow_instances_count ||
                $step->histories_from_step_count ||
                $step->histories_to_step_count
            ) {
                throw ValidationException::withMessages([
                    'workflow_step' => 'This step is referenced by workflow activity and cannot be deleted.',
                ]);
            }

            $stepName = $step->step_name;
            $stepId = $step->id;
            $routeId = $step->approval_route_id;

            $this->stepRepository->delete($step);

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'WORKFLOW_STEP_DELETED',
                'module' => 'WORKFLOW',
                'description' => "Workflow step deleted: {$stepName}",
                'target_type' => WorkflowStep::class,
                'target_id' => $stepId,
                'ip_address' => $ip,
            ]);

            $this->normalizeStepOrder($version);
            if ($routeId) {
                $this->normalizeRouteStepOrder((int) $routeId);
            }
        });
    }

    private function lockDraftVersion(WorkflowVersion $version): WorkflowVersion
    {
        $version = WorkflowVersion::query()
            ->with('status')
            ->lockForUpdate()
            ->findOrFail($version->id);

        if ($version->status?->value_code !== 'DRAFT') {
            throw ValidationException::withMessages([
                'workflow_step' => 'Only Draft workflow versions can be modified.',
            ]);
        }
        if (
            Schema::hasTable('workflow_instances')
            && $version->instances()->exists()
        ) {
            throw ValidationException::withMessages([
                'workflow_step' => 'A Workflow Version used by a submitted request is configuration-locked.',
            ]);
        }

        return $version;
    }

    private function ensureApproverRoleAllowed(array $data, ?WorkflowStep $step = null): void
    {
        $assigneeType = $data['assignee_type'] ?? $step?->assignee_type;
        $roleIdKey = $assigneeType === 'USER'
            ? 'eligibility_role_id'
            : 'assigned_role_id';
        $existingRoleId = $roleIdKey === 'eligibility_role_id'
            ? $step?->eligibility_role_id
            : $step?->assigned_role_id;
        $roleId = array_key_exists($roleIdKey, $data)
            ? $data[$roleIdKey]
            : $existingRoleId;
        $role = $roleId !== null ? Role::query()->find($roleId) : null;

        if ($role && ! WorkflowApprovalAuthority::mayActInRole($role->role_name)) {
            throw ValidationException::withMessages([
                $roleIdKey => 'The System Administrator role cannot be configured as a workflow approver.',
            ]);
        }
    }

    private function ensureOfficerResponsibility(
        WorkflowVersion $version,
        array $data,
        ?WorkflowStep $step = null
    ): void {
        $assigneeType = $data['assignee_type'] ?? $step?->assignee_type;
        $roleIdKey = $assigneeType === 'USER' ? 'eligibility_role_id' : 'assigned_role_id';
        $existingRoleId = $roleIdKey === 'eligibility_role_id'
            ? $step?->eligibility_role_id
            : $step?->assigned_role_id;
        $roleId = array_key_exists($roleIdKey, $data) ? $data[$roleIdKey] : $existingRoleId;
        $role = $roleId !== null ? Role::query()->find($roleId) : null;
        $responsibilityId = array_key_exists('officer_responsibility_id', $data)
            ? $data['officer_responsibility_id']
            : $step?->officer_responsibility_id;
        $isOfficerRole = $assigneeType === 'ROLE'
            && $role
            && in_array($role->role_name, ['HR Officer', 'Finance Officer', 'IT Officer'], true);

        if (! $isOfficerRole) {
            if ($responsibilityId !== null && $responsibilityId !== '') {
                throw ValidationException::withMessages([
                    'officer_responsibility_id' => 'An officer responsibility is only valid for an HR, Finance, or IT role step.',
                ]);
            }

            return;
        }

        if ($responsibilityId === null || $responsibilityId === '' || $responsibilityId === 'LEGACY') {
            return;
        }

        $requestTypeId = $version->workflow()->value('request_type_id');
        $valid = Schema::hasTable('officer_responsibility_definitions')
            && OfficerResponsibilityDefinition::query()
                ->whereKey($responsibilityId)
                ->where('is_active', true)
                ->where('officer_role_id', $role->id)
                ->whereHas('requestTypes', fn ($query) => $query
                    ->whereKey($requestTypeId)
                    ->where('request_types.is_active', true))
                ->exists();

        if (! $valid) {
            throw ValidationException::withMessages([
                'officer_responsibility_id' => 'Choose an active responsibility compatible with this role and workflow Request Type.',
            ]);
        }
    }

    private function normalizeLegacyOfficerResponsibility(array $data): array
    {
        if (($data['officer_responsibility_id'] ?? null) === 'LEGACY') {
            $data['officer_responsibility_id'] = null;
        }

        return $data;
    }

    private function normalizeStepOrder(WorkflowVersion $version): void
    {
        $steps = $version->steps()->orderBy('step_order')->get();

        $offset = (int) $steps->max('step_order') + $steps->count() + 1;

        foreach ($steps as $step) {
            $step->update(['step_order' => $step->step_order + $offset]);
        }

        foreach ($steps->values() as $index => $step) {
            $step->update(['step_order' => $index + 1]);
        }
    }

    private function normalizeRouteStepOrder(int $routeId): void
    {
        $steps = WorkflowStep::query()
            ->where('approval_route_id', $routeId)
            ->orderBy('route_step_order')
            ->get();

        $offset = (int) $steps->max('route_step_order') + $steps->count() + 1;
        foreach ($steps as $step) {
            $step->update([
                'route_step_order' => (int) $step->route_step_order + $offset,
            ]);
        }

        foreach ($steps->values() as $index => $step) {
            $step->update(['route_step_order' => $index + 1]);
        }
    }

    private function resolveRoute(
        WorkflowVersion $version,
        mixed $routeId
    ): ?ApprovalRoute {
        if (! Schema::hasTable('approval_routes')) {
            return null;
        }

        $query = $version->approvalRoutes()->where('is_active', true);
        $route = $routeId === null
            ? $query->where('is_default', true)->first()
            : $query->whereKey($routeId)->first();

        if (! $route) {
            throw ValidationException::withMessages([
                'approval_route_id' => 'Choose an active Approval Route belonging to this Workflow Version.',
            ]);
        }

        return $route;
    }

    private function writeAuditLog(
        User $actor,
        string $action,
        WorkflowStep $step,
        string $ip
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'WORKFLOW',
            'description' => "{$action}: {$step->step_name}",
            'target_type' => WorkflowStep::class,
            'target_id' => $step->id,
            'ip_address' => $ip,
        ]);
    }
}
