<?php

namespace App\Contracts;

use Illuminate\Support\Collection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface PositionRepositoryInterface extends BaseRepositoryInterface
{
    public function search(string $search = '', ?int $departmentId = null, ?bool $isActive = null): Collection;

    public function paginateSearch(
        string $search = '',
        ?int $departmentId = null,
        ?bool $isActive = null,
        int $perPage = 10
    ): LengthAwarePaginator;
}
