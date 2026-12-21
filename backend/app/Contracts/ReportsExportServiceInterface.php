<?php

namespace App\Contracts;

use App\Models\User;
use App\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;

interface ReportsExportServiceInterface
{
    public function export(
        User $user,
        Role $selectedRole,
        array $filters,
        string $format
    ): mixed;
}