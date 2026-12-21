<?php

namespace App\Services;

use App\Contracts\ReportsRepositoryInterface;
use App\Contracts\ReportsServiceInterface;
use App\Models\Role;
use App\Models\User;

class ReportsService implements ReportsServiceInterface
{
    public function __construct(
        private ReportsRepositoryInterface $reportsRepository
    ) {
    }

    public function getReportData(
        User $user,
        Role $selectedRole,
        array $filters = []
    ): array
    {
        return $this->reportsRepository->getReportData(
            $user,
            $selectedRole,
            $filters
        );
    }

    public function getFilterOptions(User $user, Role $selectedRole): array
    {
        return $this->reportsRepository->getFilterOptions($user, $selectedRole);
    }
}