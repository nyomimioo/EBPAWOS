<?php

namespace App\Contracts;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

interface DashboardRepositoryInterface extends BaseRepositoryInterface
{
    public function getDashboardData(
        User $actor,
        Role $selectedRole,
        array $filters = []
    ): array;

    public function getOverviewMetrics(User $actor, Role $selectedRole): array;

    public function getRecentActivities(
        User $actor,
        Role $selectedRole,
        int $limit = 8
    ): Collection;
}
