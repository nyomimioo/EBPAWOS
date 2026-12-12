<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepartmentManagerAssignment extends Model
{
    protected $fillable = [
        'department_id',
        'user_id',
        'assigned_by',
        'assignment_type',
        'status_id',
        'start_date',
        'end_date',
        'reason',
        'active_primary_department_id',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }

    public function activePrimaryDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'active_primary_department_id');
    }
}
