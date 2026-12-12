<?php

namespace App\Repositories;

use App\Contracts\WorkflowRuleRepositoryInterface;
use App\Models\WorkflowRule;
use Illuminate\Support\Collection;

class WorkflowRuleRepository extends BaseRepository implements WorkflowRuleRepositoryInterface
{
    public function __construct(WorkflowRule $model)
    {
        parent::__construct($model);
    }

    public function getByVersion(int $versionId): Collection
    {
        return $this->model->newQuery()
            ->with(['conditions', 'workflowVersion'])
            ->where('workflow_version_id', $versionId)
            ->orderBy('priority')
            ->get();
    }
}