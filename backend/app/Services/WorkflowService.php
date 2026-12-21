<?php

namespace App\Services;

use App\Contracts\WorkflowRepositoryInterface;
use App\Contracts\WorkflowServiceInterface;
use App\Models\AuditLog;
use App\Models\LookupValue;
use App\Models\RequestType;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkflowService implements WorkflowServiceInterface
{
    public function __construct(
        private WorkflowRepositoryInterface $workflowRepository
    ) {}

    public function getWorkflows(string $search = ''): Collection
    {
        return $this->workflowRepository->search($search);
    }

    public function filterWorkflows(array $filters = []): LengthAwarePaginator
    {
        return $this->workflowRepository->filter($filters);
    }

    public function createWorkflow(
        array $data,
        User $actor,
        string $ipAddress
    ): Workflow {
        return DB::transaction(function () use ($data, $actor, $ipAddress) {
            $requestType = RequestType::query()
                ->lockForUpdate()
                ->findOrFail($data['request_type_id']);

            if (!$requestType->is_active) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'Inactive request types cannot have new workflows.',
                ]);
            }

            $workflow = $this->workflowRepository->create([
                'request_type_id' => $requestType->id,
                'workflow_name' => trim($data['workflow_name']),
                'description' => $this->normalizeDescription(
                    $data['description'] ?? null
                ),
                'status_id' => $this->getWorkflowStatusId('DRAFT'),
            ]);

            $this->writeAuditLog(
                $actor,
                'WORKFLOW_CREATED',
                'Workflow created: ' . $workflow->workflow_name,
                $workflow,
                $ipAddress
            );

            return $workflow->refresh();
        });
    }

    public function updateWorkflow(
        Workflow $workflow,
        array $data,
        User $actor,
        string $ipAddress
    ): Workflow {
        return DB::transaction(function () use (
            $workflow,
            $data,
            $actor,
            $ipAddress
        ) {
            $workflow = Workflow::query()
                ->lockForUpdate()
                ->findOrFail($workflow->id);

            $this->ensureNotArchived($workflow);

            $requestType = RequestType::query()
                ->lockForUpdate()
                ->findOrFail($data['request_type_id']);

            if (!$requestType->is_active) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'Inactive request types cannot be assigned to a workflow.',
                ]);
            }

            if (
                (int) $workflow->request_type_id !== (int) $requestType->id
                && $workflow->versions()->exists()
            ) {
                throw ValidationException::withMessages([
                    'request_type_id' => 'A workflow with existing versions cannot be moved to another request type.',
                ]);
            }

            $workflow = $this->workflowRepository->update($workflow, [
                'request_type_id' => $requestType->id,
                'workflow_name' => trim($data['workflow_name']),
                'description' => $this->normalizeDescription(
                    $data['description'] ?? null
                ),
            ]);

            $this->writeAuditLog(
                $actor,
                'WORKFLOW_UPDATED',
                'Workflow updated: ' . $workflow->workflow_name,
                $workflow,
                $ipAddress
            );

            return $workflow;
        });
    }

    public function activateWorkflow(
        Workflow $workflow,
        User $actor,
        string $ipAddress
    ): Workflow {
        return DB::transaction(function () use (
            $workflow,
            $actor,
            $ipAddress
        ) {
            $workflow = Workflow::query()
                ->lockForUpdate()
                ->findOrFail($workflow->id);

            $this->ensureNotArchived($workflow);

            if ($this->hasStatus($workflow, 'ACTIVE')) {
                throw ValidationException::withMessages([
                    'workflow' => 'This workflow is already active.',
                ]);
            }

            $publishedStatusId = $this->getWorkflowVersionStatusId('PUBLISHED');

            $hasPublishedVersion = WorkflowVersion::query()
                ->where('workflow_id', $workflow->id)
                ->where('status_id', $publishedStatusId)
                ->exists();

            if (!$hasPublishedVersion) {
                throw ValidationException::withMessages([
                    'workflow' => 'A workflow must have at least one published version before activation.',
                ]);
            }

            $workflow->forceFill([
                'status_id' => $this->getWorkflowStatusId('ACTIVE'),
            ])->save();

            $this->writeAuditLog(
                $actor,
                'WORKFLOW_ACTIVATED',
                'Workflow activated: ' . $workflow->workflow_name,
                $workflow,
                $ipAddress
            );

            return $workflow->refresh();
        });
    }

    public function deactivateWorkflow(
        Workflow $workflow,
        User $actor,
        string $ipAddress
    ): Workflow {
        return DB::transaction(function () use (
            $workflow,
            $actor,
            $ipAddress
        ) {
            $workflow = Workflow::query()
                ->lockForUpdate()
                ->findOrFail($workflow->id);

            if (!$this->hasStatus($workflow, 'ACTIVE')) {
                throw ValidationException::withMessages([
                    'workflow' => 'Only active workflows can be deactivated.',
                ]);
            }

            $workflow->forceFill([
                'status_id' => $this->getWorkflowStatusId('INACTIVE'),
            ])->save();

            $this->writeAuditLog(
                $actor,
                'WORKFLOW_DEACTIVATED',
                'Workflow deactivated: ' . $workflow->workflow_name,
                $workflow,
                $ipAddress
            );

            return $workflow->refresh();
        });
    }

    public function reactivateWorkflow(
        Workflow $workflow,
        User $actor,
        string $ipAddress
    ): Workflow {
        return DB::transaction(function () use (
            $workflow,
            $actor,
            $ipAddress
        ) {
            $workflow = Workflow::query()
                ->lockForUpdate()
                ->findOrFail($workflow->id);

            $this->ensureNotArchived($workflow);

            if (!$this->hasStatus($workflow, 'INACTIVE')) {
                throw ValidationException::withMessages([
                    'workflow' => 'Only inactive workflows can be reactivated.',
                ]);
            }

            $publishedStatusId = $this->getWorkflowVersionStatusId('PUBLISHED');

            $hasPublishedVersion = WorkflowVersion::query()
                ->where('workflow_id', $workflow->id)
                ->where('status_id', $publishedStatusId)
                ->exists();

            if (!$hasPublishedVersion) {
                throw ValidationException::withMessages([
                    'workflow' => 'A workflow must have at least one published version before reactivation.',
                ]);
            }

            $workflow->forceFill([
                'status_id' => $this->getWorkflowStatusId('ACTIVE'),
            ])->save();

            $this->writeAuditLog(
                $actor,
                'WORKFLOW_REACTIVATED',
                'Workflow reactivated: ' . $workflow->workflow_name,
                $workflow,
                $ipAddress
            );

            return $workflow->refresh();
        });
    }

    private function getWorkflowStatusId(string $code): int
    {
        return $this->getLookupValueId('WORKFLOW_STATUS', $code);
    }

    private function getWorkflowVersionStatusId(string $code): int
    {
        return $this->getLookupValueId('WORKFLOW_VERSION_STATUS', $code);
    }

    private function getLookupValueId(string $categoryCode, string $valueCode): int
    {
        return (int) LookupValue::query()
            ->whereHas('category', function ($query) use ($categoryCode) {
                $query->where('category_code', $categoryCode);
            })
            ->where('value_code', $valueCode)
            ->where('is_active', true)
            ->valueOrFail('id');
    }

    private function hasStatus(Workflow $workflow, string $code): bool
    {
        return $workflow->status()
            ->where('value_code', $code)
            ->whereHas('category', function ($query) {
                $query->where('category_code', 'WORKFLOW_STATUS');
            })
            ->exists();
    }

    private function ensureNotArchived(Workflow $workflow): void
    {
        if ($this->hasStatus($workflow, 'ARCHIVED')) {
            throw ValidationException::withMessages([
                'workflow' => 'Archived workflows cannot be modified or activated.',
            ]);
        }
    }

    private function writeAuditLog(
        User $actor,
        string $action,
        string $description,
        Workflow $workflow,
        string $ipAddress
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'WORKFLOW',
            'description' => $description,
            'target_type' => Workflow::class,
            'target_id' => $workflow->id,
            'ip_address' => $ipAddress,
        ]);
    }

    private function normalizeDescription(?string $description): ?string
    {
        $description = trim((string) $description);

        return $description === '' ? null : $description;
    }
}