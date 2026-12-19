<?php

namespace App\Contracts;

use App\Models\User;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;

interface WorkflowStepServiceInterface
{
    public function getSteps(int $versionId): Collection;

    public function createStep(WorkflowVersion $version, array $data, User $actor, string $ip): WorkflowStep;

    public function moveStep(WorkflowVersion $version, WorkflowStep $step, string $direction, User $actor, string $ip): void;

    public function updateStep(WorkflowVersion $version, WorkflowStep $step, array $data, User $actor, string $ip): WorkflowStep;

    public function deleteStep(WorkflowVersion $version, WorkflowStep $step, User $actor, string $ip): void;
}