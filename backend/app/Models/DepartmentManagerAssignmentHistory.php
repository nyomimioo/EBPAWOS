<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepartmentManagerAssignmentHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'department_manager_assignment_id',
        'event_type',
        'department_id',
        'acting_user_id',
        'previous_primary_user_id',
        'performed_by',
        'assignment_type',
        'status_id',
        'effective_start_at',
        'effective_end_at',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_start_at' => 'datetime',
            'effective_end_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(
            DepartmentManagerAssignment::class,
            'department_manager_assignment_id'
        );
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function actingUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acting_user_id');
    }

    public function previousPrimary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_primary_user_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }
}
