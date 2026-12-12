<?php

namespace App\Contracts;

use App\Models\User;
use App\Models\WorkflowRule;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;

interface WorkflowRuleServiceInterface
{
    public function getRules(int $versionId): Collection;

    public function createRule(
        WorkflowVersion $version,
        array $data,
        User $actor,
        string $ip
    ): WorkflowRule;

    public function updateRule(
        WorkflowVersion $version,
        WorkflowRule $rule,
        array $data,
        User $actor,
        string $ip
    ): WorkflowRule;

    public function deactivateRule(
        WorkflowVersion $version,
        WorkflowRule $rule,
        User $actor,
        string $ip
    ): WorkflowRule;

    public function reactivateRule(
        WorkflowVersion $version,
        WorkflowRule $rule,
        User $actor,
        string $ip
    ): WorkflowRule;
}