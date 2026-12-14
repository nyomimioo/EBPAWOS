<?php

namespace App\Contracts;

use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

interface ReportsExportServiceInterface
{
    public function export(
        User $user,
        array $filters,
        string $format
    ): mixed;
}