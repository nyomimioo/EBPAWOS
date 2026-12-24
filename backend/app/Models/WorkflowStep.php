<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowStep extends Model
{
    protected $fillable = [
        'workflow_version_id',
        'approval_route_id',
        'route_step_order',
        'step_order',
        'step_name',
        'assignee_type',
        'assigned_role_id',
        'assigned_user_id',
        'eligibility_role_id',
        'eligibility_department_id',
        'officer_responsibility_id',
    ];

    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
            'route_step_order' => 'integer',
        ];
    }

    public function workflowVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class);
    }

    public function approvalRoute(): BelongsTo
    {
        return $this->belongsTo(ApprovalRoute::class);
    }

    public function assignedRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'assigned_role_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function eligibilityRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'eligibility_role_id');
    }

    public function eligibilityDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'eligibility_department_id');
    }

    public function officerResponsibility(): BelongsTo
    {
        return $this->belongsTo(
            OfficerResponsibilityDefinition::class,
            'officer_responsibility_id'
        );
    }

    public function currentInWorkflowInstances(): HasMany
    {
        return $this->hasMany(WorkflowInstance::class, 'current_step_id');
    }

    public function historiesFromStep(): HasMany
    {
        return $this->hasMany(WorkflowInstanceHistory::class, 'from_step_id');
    }

    public function historiesToStep(): HasMany
    {
        return $this->hasMany(WorkflowInstanceHistory::class, 'to_step_id');
    }

    public function approvalActions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class, 'workflow_step_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'workflow_step_id');
    }
}
