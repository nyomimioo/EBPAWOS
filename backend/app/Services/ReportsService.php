<?php

namespace App\Services;

use App\Contracts\ReportsRepositoryInterface;
use App\Contracts\ReportsServiceInterface;
use App\Models\User;

class ReportsService implements ReportsServiceInterface
{
    public function __construct(
        private ReportsRepositoryInterface $reportsRepository
    ) {
    }

    public function getReportData(User $user, array $filters = []): array
    {
        return $this->reportsRepository->getReportData($user, $filters);
    }

    public function getFilterOptions(User $user): array
    {
        return $this->reportsRepository->getFilterOptions($user);
    }
}