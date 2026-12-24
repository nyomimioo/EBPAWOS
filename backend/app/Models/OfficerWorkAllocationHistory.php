<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficerWorkAllocationHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'allocation_id',
        'event_type',
        'responsibility_id',
        'officer_role_id',
        'officer_user_id',
        'designation',
        'status_id',
        'effective_start_at',
        'effective_end_at',
        'performed_by',
        'scope_snapshot',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_start_at' => 'datetime',
            'effective_end_at' => 'datetime',
            'scope_snapshot' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(OfficerWorkAllocation::class, 'allocation_id');
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
