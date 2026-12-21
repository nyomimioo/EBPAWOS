<?php

namespace App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface WorkflowRepositoryInterface extends BaseRepositoryInterface
{
    public function search(string $search = ''): Collection;

    public function filter(array $filters = []): LengthAwarePaginator;
}