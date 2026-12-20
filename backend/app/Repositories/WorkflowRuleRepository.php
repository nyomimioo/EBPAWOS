<?php

namespace App\Repositories;

use App\Contracts\WorkflowRuleRepositoryInterface;
use App\Models\WorkflowRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class WorkflowRuleRepository extends BaseRepository implements WorkflowRuleRepositoryInterface
{
    public function __construct(WorkflowRule $model)
    {
        parent::__construct($model);
    }

    public function getByVersion(int $versionId): Collection
    {
        $relations = ['conditions', 'workflowVersion'];
        if (Schema::hasTable('approval_routes')) {
            $relations[] = 'targetApprovalRoute';
        }
        if (Schema::hasTable('workflow_condition_groups')) {
            $relations[] = 'conditionGroups';
        }

        return $this->model->newQuery()
            ->with($relations)
            ->where('workflow_version_id', $versionId)
            ->orderBy('priority')
            ->get();
    }
}