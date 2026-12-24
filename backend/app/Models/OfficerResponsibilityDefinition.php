<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfficerResponsibilityDefinition extends Model
{
    protected $fillable = [
        'code',
        'name',
        'officer_role_id',
        'description',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function officerRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'officer_role_id');
    }

    public function requestTypes(): BelongsToMany
    {
        return $this->belongsToMany(
            RequestType::class,
            'officer_responsibility_request_types',
            'responsibility_id',
            'request_type_id'
        )->withTimestamps();
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(OfficerWorkAllocation::class, 'responsibility_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
