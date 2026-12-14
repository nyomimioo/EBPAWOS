<?php

namespace App\Contracts;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface UserServiceInterface
{
    public function getUsers(
        string $search = '',
        ?int $departmentId = null,
        ?int $positionId = null,
        ?int $accountStatusId = null
    ): LengthAwarePaginator;

    public function getAccountStatuses(): Collection;

    public function getUserDetails(int $id): \App\Models\User;

    public function registerEmployee(
        array $data,
        User $actor,
        string $ipAddress
    ): User;
}
