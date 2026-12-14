<?php

namespace App\Contracts;

use App\Models\Request;
use App\Models\WorkflowVersion;

interface WorkflowRuleEvaluatorInterface
{
    public function resolveWorkflowVersion(Request $request): WorkflowVersion;
}
