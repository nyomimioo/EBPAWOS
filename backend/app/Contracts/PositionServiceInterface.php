<?php

namespace App\Contracts;

use App\Models\Position;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface PositionServiceInterface
{
    public function getPositions(
        string $search = '',
        ?int $departmentId = null,
        ?bool $isActive = null
    ): Collection;

    public function paginatePositions(
        string $search = '',
        ?int $departmentId = null,
        ?bool $isActive = null,
        int $perPage = 10
    ): LengthAwarePaginator;

    public function createPosition(
        array $data,
        User $actor,
        string $ipAddress
    ): Position;

    public function updatePosition(
        Position $position,
        array $data,
        User $actor,
        string $ipAddress
    ): Position;

    public function deactivatePosition(
        Position $position,
        string $reason,
        User $actor,
        string $ipAddress
    ): Position;

    public function reactivatePosition(
        Position $position,
        User $actor,
        string $ipAddress
    ): Position;
}
