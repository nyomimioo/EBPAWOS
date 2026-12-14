<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface PositionRepositoryInterface extends BaseRepositoryInterface
{
    public function search(string $search = '', ?int $departmentId = null, ?bool $isActive = null): Collection;
}
