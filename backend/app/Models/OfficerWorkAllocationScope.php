<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfficerWorkAllocationScope extends Model
{
    protected $fillable = ['allocation_id', 'department_id', 'request_type_id'];

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(OfficerWorkAllocation::class, 'allocation_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function requestType(): BelongsTo
    {
        return $this->belongsTo(RequestType::class);
    }
}
