<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficerResponsibilityBackup extends Model
{
    protected $fillable = [
        'officer_responsibility_id',
        'user_id',
        'assigned_by',
        'is_active',
        'revoked_at',
        'revoked_by',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'revoked_at' => 'datetime'];
    }

    public function responsibility(): BelongsTo
    {
        return $this->belongsTo(OfficerResponsibility::class, 'officer_responsibility_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }
}
