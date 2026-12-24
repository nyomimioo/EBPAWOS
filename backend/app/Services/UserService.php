<?php

namespace App\Services;

use App\Contracts\UserRepositoryInterface;
use App\Contracts\UserServiceInterface;
use App\Models\LookupValue;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class UserService implements UserServiceInterface
{
    public function __construct(
        protected UserRepositoryInterface $userRepository
    ) {}

    public function getUsers(
        User $viewer,
        Role $selectedRole,
        string $search = '',
        ?int $departmentId = null,
        ?int $positionId = null,
        ?int $accountStatusId = null,
        array $filters = []
    ): LengthAwarePaginator {
        return $this->userRepository->search(
            $viewer,
            $selectedRole,
            $search,
            $departmentId,
            $positionId,
            $accountStatusId,
            $filters
        );
    }

    public function getUserDetails(
        int $id,
        User $viewer,
        Role $selectedRole
    ): User {
        return $this->userRepository->findWithDetails(
            $id,
            $viewer,
            $selectedRole
        );
    }

    public function getAccountStatuses(): Collection
    {
        return $this->userRepository->getAccountStatuses();
    }

}
