<?php

namespace App\Repositories;

use App\Contracts\PositionRepositoryInterface;
use App\Models\Position;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PositionRepository extends BaseRepository implements PositionRepositoryInterface
{
    public function __construct(Position $model)
    {
        parent::__construct($model);
    }

    public function search(
        string $search = '',
        ?int $departmentId = null,
        ?bool $isActive = null
    ): Collection {
        return $this->positionQuery($search, $departmentId, $isActive)->get();
    }

    public function paginateSearch(
        string $search = '',
        ?int $departmentId = null,
        ?bool $isActive = null,
        int $perPage = 10
    ): LengthAwarePaginator {
        return $this->positionQuery($search, $departmentId, $isActive)
            ->paginate($perPage)
            ->withQueryString();
    }

    private function positionQuery(
        string $search,
        ?int $departmentId,
        ?bool $isActive
    ): Builder {
        return $this->model->newQuery()
            ->with(['department', 'roles'])
            ->withCount('users')
            ->when(trim($search) !== '', function ($query) use ($search) {
                $search = trim($search);

                $query->where(function ($query) use ($search) {
                    $query->where('position_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($departmentId !== null, function ($query) use ($departmentId) {
                $query->where('department_id', $departmentId);
            })
            ->when($isActive !== null, function ($query) use ($isActive) {
                $query->where('is_active', $isActive);
            })
            ->orderBy('position_name');
    }
}
