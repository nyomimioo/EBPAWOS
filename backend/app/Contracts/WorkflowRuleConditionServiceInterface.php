<?php

namespace App\Contracts;

use App\Models\User;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleCondition;
use Illuminate\Support\Collection;

interface WorkflowRuleConditionServiceInterface
{
    public function getConditions(int $ruleId): Collection;

    public function createCondition(
        WorkflowRule $rule,
        array $data,
        User $actor,
        string $ip
    ): WorkflowRuleCondition;

    public function updateCondition(
        WorkflowRule $rule,
        WorkflowRuleCondition $condition,
        array $data,
        User $actor,
        string $ip
    ): WorkflowRuleCondition;

    public function deleteCondition(
        WorkflowRule $rule,
        WorkflowRuleCondition $condition,
        User $actor,
        string $ip
    ): void;

    public function reorderConditions(
        WorkflowRule $rule,
        array $conditionIds,
        User $actor,
        string $ip
    ): Collection;
}
