<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LookupValue extends Model
{
    protected $fillable = [
        'category_id',
        'value_code',
        'label',
        'description',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(LookupCategory::class, 'category_id');
    }

    public function usersWithAccountStatus(): HasMany
    {
        return $this->hasMany(User::class, 'account_status_id');
    }

    public function usersWithOnboardingStatus(): HasMany
    {
        return $this->hasMany(User::class, 'onboarding_status_id');
    }

    public function departmentManagerAssignments(): HasMany
    {
        return $this->hasMany(DepartmentManagerAssignment::class, 'status_id');
    }

    public function employeeInvitations(): HasMany
    {
        return $this->hasMany(EmployeeInvitation::class, 'invitation_status_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(Request::class, 'status_id');
    }

    public function requestStatusHistoriesWithOldStatus(): HasMany
    {
        return $this->hasMany(RequestStatusHistory::class, 'old_status_id');
    }

    public function requestStatusHistoriesWithNewStatus(): HasMany
    {
        return $this->hasMany(RequestStatusHistory::class, 'new_status_id');
    }

    public function workflows(): HasMany
    {
        return $this->hasMany(Workflow::class, 'status_id');
    }

    public function workflowVersions(): HasMany
    {
        return $this->hasMany(WorkflowVersion::class, 'status_id');
    }

    public function workflowInstances(): HasMany
    {
        return $this->hasMany(WorkflowInstance::class, 'status_id');
    }

    public function approvalActions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class, 'action_id');
    }

    public function tasksWithStatus(): HasMany
    {
        return $this->hasMany(Task::class, 'status_id');
    }

    public function tasksWithPriority(): HasMany
    {
        return $this->hasMany(Task::class, 'priority_id');
    }

    public function taskStatusHistoriesWithOldStatus(): HasMany
    {
        return $this->hasMany(TaskStatusHistory::class, 'old_status_id');
    }

    public function taskStatusHistoriesWithNewStatus(): HasMany
    {
        return $this->hasMany(TaskStatusHistory::class, 'new_status_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'notification_type_id');
    }
}
