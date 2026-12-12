<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface WorkflowRuleRepositoryInterface extends BaseRepositoryInterface
{
    public function getByVersion(int $versionId): Collection;
}