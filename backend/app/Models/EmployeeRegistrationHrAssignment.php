<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeRegistrationHrAssignment extends Model
{
    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_REPLACED = 'REPLACED';

    public const STATUS_REVOKED = 'REVOKED';

    protected $fillable = [
        'hr_officer_user_id',
        'assigned_by',
        'assigned_at',
        'status',
        'ended_by',
        'ended_at',
        'end_reason',
        'replaced_by',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function hrOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_officer_user_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    public function replacement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by');
    }
}
