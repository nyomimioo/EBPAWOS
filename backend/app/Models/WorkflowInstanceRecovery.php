<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowInstanceRecovery extends Model
{
    protected $fillable = [
        'workflow_instance_id',
        'request_id',
        'workflow_version_id',
        'original_approval_route_id',
        'recovery_approval_route_id',
        'manager_step_id',
        'hr_step_id',
        'final_step_id',
        'final_task_id',
        'manager_task_id',
        'hr_task_id',
        'final_assignee_id',
        'manager_assignee_id',
        'manager_assignment_basis',
        'hr_assignee_id',
        'hr_allocation_id',
        'hr_source_department_id',
        'current_stage',
        'completion_stage',
        'status',
        'reason',
        'initiated_by',
        'initiated_role_id',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    public function workflowInstance(): BelongsTo
    {
        return $this->belongsTo(WorkflowInstance::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class);
    }

    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }
}
