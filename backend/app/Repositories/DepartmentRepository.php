<?php

namespace App\Repositories;

use App\Contracts\DepartmentRepositoryInterface;
use App\Filters\DepartmentFilter;
use App\Models\Department;
use Illuminate\Support\Collection;

class DepartmentRepository extends BaseRepository implements DepartmentRepositoryInterface
{
    public function __construct(Department $model)
    {
        parent::__construct($model);
    }

    public function search(string $search = ''): Collection
    {
        $filter = new DepartmentFilter;
        $filters = ['search' => $search];

        return $filter->sort(
            $filter->filter($this->model->newQuery()
                ->with(['mergedIntoDepartment'])
                ->withCount(['users', 'requests']), $filters),
            ['sort_by' => 'department_name']
        )->get();
    }
}