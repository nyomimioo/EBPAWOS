<?php

namespace App\Contracts;

use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Models\User;
use Illuminate\Support\Collection;

interface WorkflowVersionServiceInterface
{
    public function getVersions(int $workflowId): Collection;

    public function availableFormSchemaVersions(Workflow $workflow): Collection;

    public function createVersion(
        Workflow $workflow,
        User $actor,
        ?string $ipAddress = null
    ): WorkflowVersion;

    public function pinFormSchemaVersion(
        Workflow $workflow,
        WorkflowVersion $version,
        int $schemaVersionId,
        User $actor,
        ?string $ipAddress = null
    ): WorkflowVersion;

    public function publishVersion(
        WorkflowVersion $version,
        User $actor,
        ?string $ipAddress = null
    ): WorkflowVersion;
}