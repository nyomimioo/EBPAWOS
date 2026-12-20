<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class OfficerActingAssignment extends Model
{
    protected $fillable = [
        'department_id',
        'officer_role_id',
        'original_officer_id',
        'acting_officer_id',
        'assigned_by',
        'status_id',
        'effective_start_at',
        'effective_end_at',
        'reason',
        'activated_at',
        'revoked_at',
        'revoked_by',
        'revocation_reason',
    ];

    protected function casts(): array
    {
        return [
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

    public function officerRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'officer_role_id');
    }

    public function originalOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'original_officer_id');
    }

    public function actingOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acting_officer_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(
            OfficerActingAssignmentHistory::class,
            'officer_acting_assignment_id'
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
}
