<?php

namespace App\Repositories;

use App\Contracts\RequestTypeRepositoryInterface;
use App\Models\RequestType;
use Illuminate\Support\Collection;

class RequestTypeRepository extends BaseRepository implements RequestTypeRepositoryInterface
{
    public function __construct(RequestType $model)
    {
        parent::__construct($model);
    }

    public function search(string $search = ''): Collection
    {
        return $this->model->newQuery()
            ->with(['workflowRuleSet'])
            ->withCount(['requests', 'workflows'])
            ->when(trim($search) !== '', function ($query) use ($search) {
                $search = trim($search);

                $query->where(function ($query) use ($search) {
                    $query->where('type_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->orderBy('type_name')
            ->get();
    }
}