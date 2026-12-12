<?php

namespace App\Repositories;

use App\Contracts\WorkflowRepositoryInterface;
use App\Models\Workflow;
use Illuminate\Support\Collection;

class WorkflowRepository extends BaseRepository implements WorkflowRepositoryInterface
{
    public function __construct(Workflow $model)
    {
        parent::__construct($model);
    }

    public function search(string $search = ''): Collection
    {
        return $this->model->newQuery()
            ->with(['requestType', 'status'])
            ->withCount('versions')
            ->when(trim($search) !== '', function ($query) use ($search) {
                $search = trim($search);

                $query->where(function ($query) use ($search) {
                    $query->where('workflow_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('requestType', function ($query) use ($search) {
                            $query->where('type_name', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy('workflow_name')
            ->get();
    }
}