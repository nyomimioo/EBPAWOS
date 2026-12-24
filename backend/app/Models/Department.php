<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Department extends Model
{
    protected $fillable = [
        'department_name',
        'description',
        'officer_role_id',
        'is_active',
        'deactivated_at',
        'deactivation_reason',
        'merged_into_department_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    public function officerRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'officer_role_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function managerAssignments(): HasMany
    {
        return $this->hasMany(DepartmentManagerAssignment::class);
    }

    public function officerResponsibilities(): HasMany
    {
        return $this->hasMany(OfficerResponsibility::class);
    }

    public function activePrimaryManagerAssignment(): HasOne
    {
        return $this->hasOne(
            DepartmentManagerAssignment::class,
            'active_primary_department_id'
        );
    }

    public function requests(): HasMany
    {
        return $this->hasMany(Request::class);
    }

    public function mergedIntoDepartment(): BelongsTo
    {
        return $this->belongsTo(
            Department::class,
            'merged_into_department_id'
        );
    }

    public function mergedDepartments(): HasMany
    {
        return $this->hasMany(
            Department::class,
            'merged_into_department_id'
        );
    }
}
