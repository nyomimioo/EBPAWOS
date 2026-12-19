<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalAction extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'workflow_instance_id',
        'workflow_version_id',
        'workflow_step_id',
        'acted_by',
        'action_id',
        'comments',
        'acted_at',
        'task_id',
        'selected_role_id',
        'department_manager_assignment_id',
    ];

    protected function casts(): array
    {
        return [
            'acted_at' => 'datetime',
        ];
    }

    public function workflowInstance(): BelongsTo
    {
        return $this->belongsTo(WorkflowInstance::class);
    }

    public function workflowVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class);
    }

    public function workflowStep(): BelongsTo
    {
        return $this->belongsTo(WorkflowStep::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function actedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }

    public function actor(): BelongsTo
    {
        return $this->actedBy();
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'action_id');
    }

    public function selectedRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'selected_role_id');
    }

    public function departmentManagerAssignment(): BelongsTo
    {
        return $this->belongsTo(
            DepartmentManagerAssignment::class,
            'department_manager_assignment_id'
        );
    }
}
