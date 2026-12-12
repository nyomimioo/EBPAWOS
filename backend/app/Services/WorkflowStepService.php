<?php

namespace App\Services;

use App\Contracts\WorkflowStepRepositoryInterface;
use App\Contracts\WorkflowStepServiceInterface;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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

            $step = $this->stepRepository->create([
                ...$data,
                'workflow_version_id' => $version->id,
                'step_order' => (int) $version->steps()->max('step_order') + 1,
            ]);

            $this->writeAuditLog($actor, 'WORKFLOW_STEP_CREATED', $step, $ip);

            return $step->load(['assignedRole', 'assignedUser']);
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

            $this->stepRepository->update($step, $data);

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

        return $version;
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