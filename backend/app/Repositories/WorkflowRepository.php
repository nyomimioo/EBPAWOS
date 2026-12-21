<?php

namespace App\Repositories;

use App\Contracts\WorkflowRepositoryInterface;
use App\Filters\WorkflowFilter;
use App\Models\Workflow;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class WorkflowRepository extends BaseRepository implements WorkflowRepositoryInterface
{
    public function __construct(Workflow $model)
    {
        parent::__construct($model);
    }

    public function search(string $search = ''): Collection
    {
        $filter = new WorkflowFilter;
        $filters = ['search' => $search];

        return $filter->sort(
            $filter->filter($this->model->newQuery()
            ->with(['requestType', 'status'])
            ->withCount('versions'), $filters),
            ['sort_by' => 'workflow_name']
        )->get();
    }

    public function filter(array $filters = []): LengthAwarePaginator
    {
        $query = $this->model->newQuery()
            ->with(['requestType', 'status'])
            ->withCount('versions');

        return (new WorkflowFilter)->paginate($query, $filters);
    }
}