<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfficerResponsibility extends Model
{
    protected $fillable = [
        'department_id',
        'officer_role_id',
        'primary_officer_id',
        'assigned_by',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function officerRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'officer_role_id');
    }

    public function primaryOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'primary_officer_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function backups(): HasMany
    {
        return $this->hasMany(OfficerResponsibilityBackup::class);
    }
}
