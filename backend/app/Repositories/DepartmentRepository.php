<?php

namespace App\Repositories;

use App\Contracts\DepartmentRepositoryInterface;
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
        return $this->model->newQuery()
            ->with(['mergedIntoDepartment'])
            ->withCount(['users', 'requests'])
            ->when(trim($search) !== '', function ($query) use ($search) {
                $search = trim($search);

                $query->where(function ($query) use ($search) {
                    $query->where('department_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->orderBy('department_name')
            ->get();
    }
}