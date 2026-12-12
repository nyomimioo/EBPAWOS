<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    protected $fillable = [
        'country_name',
        'country_code',
    ];

    public function regions(): HasMany
    {
        return $this->hasMany(Region::class);
    }
}
