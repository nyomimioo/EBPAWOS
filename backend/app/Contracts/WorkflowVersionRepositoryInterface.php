<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface WorkflowVersionRepositoryInterface extends BaseRepositoryInterface
{
    public function getByWorkflow(int $workflowId): Collection;
}