<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficerActingAssignmentHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'officer_acting_assignment_id',
        'event_type',
        'department_id',
        'officer_role_id',
        'original_officer_id',
        'acting_officer_id',
        'performed_by',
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
            OfficerActingAssignment::class,
            'officer_acting_assignment_id'
        );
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

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }
}
