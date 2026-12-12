<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface RequestTypeRepositoryInterface extends BaseRepositoryInterface
{
    public function search(string $search = ''): Collection;
}