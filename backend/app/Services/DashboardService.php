<?php

namespace App\Services;

use App\Contracts\DashboardRepositoryInterface;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(
        private DashboardRepositoryInterface $dashboardRepository
    ) {}

    public function getDashboardData(): array
    {
        return [
            'metrics' => $this->dashboardRepository->getOverviewMetrics(),
            'recentActivities' => $this->dashboardRepository->getRecentActivities(),
        ];
    }
}
