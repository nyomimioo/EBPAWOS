<?php

namespace App\Repositories;

use App\Contracts\WorkflowStepRepositoryInterface;
use App\Models\WorkflowStep;
use Illuminate\Support\Collection;

class WorkflowStepRepository extends BaseRepository implements WorkflowStepRepositoryInterface
{
    public function __construct(WorkflowStep $model)
    {
        parent::__construct($model);
    }

    public function getByVersion(int $versionId): Collection
    {
        return $this->model->newQuery()
            ->with(['assignedRole', 'assignedUser'])
            ->where('workflow_version_id', $versionId)
            ->orderBy('step_order')
            ->get();
    }
}