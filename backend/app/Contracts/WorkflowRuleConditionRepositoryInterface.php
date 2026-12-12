<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface WorkflowRuleConditionRepositoryInterface extends BaseRepositoryInterface
{
    public function getByRule(int $ruleId): Collection;
}
