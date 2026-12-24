<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnualLeavePolicy extends Model
{
    protected $fillable = [
        'effective_year',
        'effective_date',
        'entitlement_days',
        'waiting_period_months',
        'is_active',
        'reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'effective_year' => 'integer',
            'effective_date' => 'date',
            'entitlement_days' => 'integer',
            'waiting_period_months' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
