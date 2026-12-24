<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfficerWorkAllocation extends Model
{
    protected $fillable = [
        'responsibility_id',
        'officer_role_id',
        'officer_user_id',
        'designation',
        'status_id',
        'effective_start_at',
        'effective_end_at',
        'assigned_by',
        'revoked_by',
        'reason',
        'revocation_reason',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_start_at' => 'datetime',
            'effective_end_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function responsibility(): BelongsTo
    {
        return $this->belongsTo(OfficerResponsibilityDefinition::class, 'responsibility_id');
    }

    public function officerRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'officer_role_id');
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'officer_user_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(OfficerWorkAllocationScope::class, 'allocation_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OfficerWorkAllocationHistory::class, 'allocation_id');
    }
}
