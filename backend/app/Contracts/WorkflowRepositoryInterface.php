<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface WorkflowRepositoryInterface extends BaseRepositoryInterface
{
    public function search(string $search = ''): Collection;
}