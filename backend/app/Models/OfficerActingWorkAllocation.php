<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficerActingWorkAllocation extends Model
{
    protected $fillable = [
        'primary_allocation_id',
        'backup_allocation_id',
        'acting_scope_id',
        'status_id',
        'effective_start_at',
        'effective_end_at',
        'reason',
        'assigned_by',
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

    public function primaryAllocation(): BelongsTo
    {
        return $this->belongsTo(OfficerWorkAllocation::class, 'primary_allocation_id');
    }

    public function backupAllocation(): BelongsTo
    {
        return $this->belongsTo(OfficerWorkAllocation::class, 'backup_allocation_id');
    }

    public function actingScope(): BelongsTo
    {
        return $this->belongsTo(OfficerWorkAllocationScope::class, 'acting_scope_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
