<?php

namespace App\Contracts;

use App\Models\User;
use App\Models\Role;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface UserServiceInterface
{
    public function getUsers(
        User $viewer,
        Role $selectedRole,
        string $search = '',
        ?int $departmentId = null,
        ?int $positionId = null,
        ?int $accountStatusId = null,
        array $filters = []
    ): LengthAwarePaginator;

    public function getAccountStatuses(): Collection;

    public function getUserDetails(
        int $id,
        User $viewer,
        Role $selectedRole
    ): User;

    public function registerEmployee(
        array $data,
        User $actor,
        Role $selectedRole,
        string $ipAddress
    ): User;
}
