<?php

namespace App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface AuditLogRepositoryInterface
{
    public function search(array $filters = []): LengthAwarePaginator;

    public function getModules(): Collection;

    public function getActions(?string $module = null): Collection;

    public function getActors(): Collection;
}