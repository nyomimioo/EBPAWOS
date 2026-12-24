<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAssignmentHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'task_id',
        'previous_assigned_to',
        'new_assigned_to',
        'reassigned_by',
        'reason',
        'assigned_at',
        'officer_work_assignment_id',
        'officer_responsibility_id',
        'officer_acting_work_assignment_id',
        'request_department_id',
        'request_type_id',
        'assignment_basis',
        'assignment_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'assignment_snapshot' => 'array',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function previousAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_assigned_to');
    }

    public function newAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'new_assigned_to');
    }

    public function reassignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reassigned_by');
    }

    public function officerWorkAssignment(): BelongsTo
    {
        return $this->belongsTo(OfficerWorkAllocation::class, 'officer_work_assignment_id');
    }

    public function officerActingWorkAssignment(): BelongsTo
    {
        return $this->belongsTo(OfficerActingWorkAllocation::class, 'officer_acting_work_assignment_id');
    }

    public function officerResponsibility(): BelongsTo
    {
        return $this->belongsTo(OfficerResponsibilityDefinition::class, 'officer_responsibility_id');
    }
}
