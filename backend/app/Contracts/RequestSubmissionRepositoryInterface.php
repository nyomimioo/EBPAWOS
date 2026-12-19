<?php

namespace App\Contracts;

use App\Models\Request as EmployeeRequest;
use App\Models\RequestStatusHistory;
use App\Models\Task;
use App\Models\WorkflowInstance;

interface RequestSubmissionRepositoryInterface
{
    public function createRequest(array $data): EmployeeRequest;

    public function createWorkflowInstance(array $data): WorkflowInstance;

    public function createTask(array $data): Task;

    public function createRequestStatusHistory(array $data): RequestStatusHistory;
}
