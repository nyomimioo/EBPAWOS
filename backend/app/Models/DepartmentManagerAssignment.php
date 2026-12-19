<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class DepartmentManagerAssignment extends Model
{
    protected $fillable = [
        'department_id',
        'user_id',
        'assigned_by',
        'assignment_type',
        'status_id',
        'start_date',
        'end_date',
        'reason',
        'active_primary_department_id',
        'effective_start_at',
        'effective_end_at',
        'previous_primary_user_id',
        'activated_at',
        'revoked_at',
        'revoked_by',
        'revocation_reason',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'effective_start_at' => 'datetime',
            'effective_end_at' => 'datetime',
            'activated_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }

    public function activePrimaryDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'active_primary_department_id');
    }

    public function previousPrimary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_primary_user_id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(
            DepartmentManagerAssignmentHistory::class,
            'department_manager_assignment_id'
        );
    }

    public function derivedStatus(?Carbon $now = null): string
    {
        $now ??= Carbon::now();

        if ($this->status?->value_code !== 'ACTIVE') {
            return 'Revoked';
        }

        if ($this->effective_start_at && $now->lt($this->effective_start_at)) {
            return 'Scheduled';
        }

        if ($this->effective_end_at && ! $now->lt($this->effective_end_at)) {
            return 'Expired';
        }

        return 'Active';
    }

    public function approvalActions(): HasMany
    {
        return $this->hasMany(
            ApprovalAction::class,
            'department_manager_assignment_id'
        );
    }
}
