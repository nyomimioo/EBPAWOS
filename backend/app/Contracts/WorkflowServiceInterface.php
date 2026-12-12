<?php

namespace App\Contracts;

use App\Models\User;
use App\Models\Workflow;
use Illuminate\Support\Collection;

interface WorkflowServiceInterface
{
    public function getWorkflows(string $search = ''): Collection;

    public function createWorkflow(array $data, User $actor, string $ipAddress): Workflow;

    public function updateWorkflow(
        Workflow $workflow,
        array $data,
        User $actor,
        string $ipAddress
    ): Workflow;

    public function activateWorkflow(
        Workflow $workflow,
        User $actor,
        string $ipAddress
    ): Workflow;

    public function deactivateWorkflow(
        Workflow $workflow,
        User $actor,
        string $ipAddress
    ): Workflow;

    public function reactivateWorkflow(
        Workflow $workflow,
        User $actor,
        string $ipAddress
    ): Workflow;
}