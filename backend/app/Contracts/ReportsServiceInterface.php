<?php

namespace App\Contracts;

use App\Models\User;
use App\Models\Role;

interface ReportsServiceInterface
{
    public function getReportData(
        User $user,
        Role $selectedRole,
        array $filters = []
    ): array;

    public function getFilterOptions(User $user, Role $selectedRole): array;
}