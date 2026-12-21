<?php

namespace App\Services;

use App\Contracts\DashboardRepositoryInterface;
use App\Models\Role;
use App\Models\User;

class DashboardService
{
    public function __construct(
        private DashboardRepositoryInterface $dashboardRepository,
        private ReportsService $reportsService
    ) {}

    public function getDashboardData(
        User $actor,
        Role $selectedRole,
        array $filters = []
    ): array {
        $data = $this->dashboardRepository->getDashboardData(
            $actor,
            $selectedRole,
            $filters
        );

        if ($selectedRole->role_name === 'HR Officer') {
            $data['onboarding'] = $this->reportsService
                ->getReportData($actor, $selectedRole, $filters)['onboarding'];
        }

        return $data;
    }
}
