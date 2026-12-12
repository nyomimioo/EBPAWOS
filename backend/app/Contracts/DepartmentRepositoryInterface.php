<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface DepartmentRepositoryInterface extends BaseRepositoryInterface
{
    public function search(string $search = ''): Collection;
}