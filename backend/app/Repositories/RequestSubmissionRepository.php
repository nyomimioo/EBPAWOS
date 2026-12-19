<?php

namespace App\Repositories;

use App\Contracts\RequestSubmissionRepositoryInterface;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestStatusHistory;
use App\Models\Task;
use App\Models\WorkflowInstance;

class RequestSubmissionRepository implements RequestSubmissionRepositoryInterface
{
    public function createRequest(array $data): EmployeeRequest
    {
        return EmployeeRequest::query()->create($data);
    }

    public function createWorkflowInstance(array $data): WorkflowInstance
    {
        return WorkflowInstance::query()->create($data);
    }

    public function createTask(array $data): Task
    {
        return Task::query()->create($data);
    }

    public function createRequestStatusHistory(array $data): RequestStatusHistory
    {
        return RequestStatusHistory::query()->create($data);
    }
}
