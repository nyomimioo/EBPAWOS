<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface DashboardRepositoryInterface extends BaseRepositoryInterface
{
    public function getOverviewMetrics(): array;

    public function getRecentActivities(int $limit = 8): Collection;
}
