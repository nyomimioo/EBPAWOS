<?php

namespace App\Contracts;

use App\Models\User;

interface ReportsServiceInterface
{
    public function getReportData(User $user, array $filters = []): array;

    public function getFilterOptions(User $user): array;
}