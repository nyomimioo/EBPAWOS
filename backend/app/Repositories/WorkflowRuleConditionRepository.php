<?php

namespace App\Repositories;

use App\Contracts\WorkflowRuleConditionRepositoryInterface;
use App\Models\WorkflowRuleCondition;
use Illuminate\Support\Collection;

class WorkflowRuleConditionRepository extends BaseRepository implements WorkflowRuleConditionRepositoryInterface
{
    public function __construct(WorkflowRuleCondition $model)
    {
        parent::__construct($model);
    }

    public function getByRule(int $ruleId): Collection
    {
        return $this->model->newQuery()
            ->where('workflow_rule_id', $ruleId)
            ->orderBy('condition_order')
            ->get();
    }
}
