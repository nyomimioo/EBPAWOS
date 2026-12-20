<?php

namespace App\Repositories;

use App\Contracts\WorkflowStepRepositoryInterface;
use App\Models\WorkflowStep;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class WorkflowStepRepository extends BaseRepository implements WorkflowStepRepositoryInterface
{
    public function __construct(WorkflowStep $model)
    {
        parent::__construct($model);
    }

    public function getByVersion(int $versionId): Collection
    {
        $relations = ['assignedRole', 'assignedUser'];

        if (
            Schema::hasColumn('workflow_steps', 'eligibility_role_id')
            && Schema::hasColumn('workflow_steps', 'eligibility_department_id')
        ) {
            $relations = [...$relations, 'eligibilityRole', 'eligibilityDepartment'];
        }

        $query = $this->model->newQuery()
            ->with($relations)
            ->where('workflow_version_id', $versionId);

        if (Schema::hasColumn('workflow_steps', 'route_step_order')) {
            $query->with('approvalRoute')
                ->orderBy('approval_route_id')
                ->orderBy('route_step_order');
        } else {
            $query->orderBy('step_order');
        }

        return $query->get();
    }
}
