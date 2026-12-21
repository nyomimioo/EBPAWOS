<?php

namespace App\Contracts;

use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface UserRepositoryInterface extends BaseRepositoryInterface
{
    public function search(
        User $viewer,
        Role $selectedRole,
        string $search = '',
        ?int $departmentId = null,
        ?int $positionId = null,
        ?int $accountStatusId = null,
        array $filters = []
    ): LengthAwarePaginator;

    public function getAccountStatuses(): Collection;

    public function findWithDetails(
        int $id,
        User $viewer,
        Role $selectedRole
    ): User;

    public function nextEmployeeNumber(): string;

    public function createEmployee(array $attributes): User;

    public function assignRolesFromPosition(
        User $employee,
        Position $position,
        Collection $roles,
        User $assignedBy
    ): void;
}
