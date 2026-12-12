<?php

namespace App\Repositories;

use App\Contracts\WorkflowVersionRepositoryInterface;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;

class WorkflowVersionRepository extends BaseRepository implements WorkflowVersionRepositoryInterface
{
    public function __construct(WorkflowVersion $model)
    {
        parent::__construct($model);
    }

    public function getByWorkflow(int $workflowId): Collection
    {
        return $this->model->newQuery()
            ->with(['status', 'creator'])
            ->withCount('steps')
            ->where('workflow_id', $workflowId)
            ->orderByDesc('version_number')
            ->get();
    }
}