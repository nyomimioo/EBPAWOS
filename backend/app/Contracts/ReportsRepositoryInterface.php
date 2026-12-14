<?php

namespace App\Contracts;

use App\Models\User;

interface ReportsRepositoryInterface
{
    public function getReportData(User $user, array $filters = []): array;

    public function getFilterOptions(User $user): array;
}