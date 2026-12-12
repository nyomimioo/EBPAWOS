<?php

namespace App\Services;

use App\Contracts\WorkflowVersionRepositoryInterface;
use App\Contracts\WorkflowVersionServiceInterface;
use App\Models\AuditLog;
use App\Models\LookupValue;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkflowVersionService implements WorkflowVersionServiceInterface
{
    public function __construct(
        private readonly WorkflowVersionRepositoryInterface $workflowVersionRepository
    ) {
    }

    public function getVersions(int $workflowId): Collection
    {
        return $this->workflowVersionRepository->getByWorkflow($workflowId);
    }

    public function createVersion(
        Workflow $workflow,
        User $actor,
        ?string $ipAddress = null
    ): WorkflowVersion {
        return DB::transaction(function () use ($workflow, $actor, $ipAddress) {
            $workflow = Workflow::query()
                ->lockForUpdate()
                ->findOrFail($workflow->id);

            if ($workflow->status?->value_code === 'ARCHIVED') {
                throw ValidationException::withMessages([
                    'workflow' => 'A new version cannot be created for an archived workflow.',
                ]);
            }

            $draftStatus = LookupValue::query()
                ->whereHas('category', function ($query) {
                    $query->where('category_code', 'WORKFLOW_VERSION_STATUS');
                })
                ->where('value_code', 'DRAFT')
                ->where('is_active', true)
                ->firstOrFail();

            $nextVersionNumber = ((int) WorkflowVersion::query()
                ->where('workflow_id', $workflow->id)
                ->max('version_number')) + 1;

            $version = $workflow->versions()->create([
                'version_number' => $nextVersionNumber,
                'status_id' => $draftStatus->id,
                'created_by' => $actor->id,
            ]);

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'CREATE',
                'module' => 'Workflow Version Management',
                'description' => "Created workflow version {$nextVersionNumber} for workflow {$workflow->workflow_name}.",
                'target_type' => WorkflowVersion::class,
                'target_id' => $version->id,
                'ip_address' => $ipAddress,
            ]);

            return $version->load('status', 'creator');
        });
    }

    public function publishVersion(
        WorkflowVersion $version,
        User $actor,
        ?string $ipAddress = null
    ): WorkflowVersion {
        return DB::transaction(function () use ($version, $actor, $ipAddress) {
            $version = WorkflowVersion::query()
                ->lockForUpdate()
                ->with('workflow.status', 'status')
                ->findOrFail($version->id);

            if ($version->status?->value_code !== 'DRAFT') {
                throw ValidationException::withMessages([
                    'version' => 'Only draft workflow versions can be published.',
                ]);
            }

            if ($version->workflow?->status?->value_code === 'ARCHIVED') {
                throw ValidationException::withMessages([
                    'workflow' => 'A version cannot be published for an archived workflow.',
                ]);
            }

            if (!$version->steps()->exists()) {
                throw ValidationException::withMessages([
                    'version' => 'At least one workflow step is required before publishing.',
                ]);
            }

            $publishedStatus = LookupValue::query()
                ->whereHas('category', function ($query) {
                    $query->where('category_code', 'WORKFLOW_VERSION_STATUS');
                })
                ->where('value_code', 'PUBLISHED')
                ->where('is_active', true)
                ->firstOrFail();

            $version->update([
                'status_id' => $publishedStatus->id,
                'activated_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'PUBLISH',
                'module' => 'Workflow Version Management',
                'description' => "Published workflow version {$version->version_number} for workflow {$version->workflow?->workflow_name}.",
                'target_type' => WorkflowVersion::class,
                'target_id' => $version->id,
                'ip_address' => $ipAddress,
            ]);

            return $version->fresh(['status', 'creator', 'workflow']);
        });
    }
}
