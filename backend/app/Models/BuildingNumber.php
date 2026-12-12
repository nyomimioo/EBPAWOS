<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BuildingNumber extends Model
{
    protected $fillable = [
        'street_id',
        'building_number',
    ];

    public function street(): BelongsTo
    {
        return $this->belongsTo(Street::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }
}
