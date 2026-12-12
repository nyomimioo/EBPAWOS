<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface WorkflowStepRepositoryInterface extends BaseRepositoryInterface
{
    public function getByVersion(int $versionId): Collection;
}