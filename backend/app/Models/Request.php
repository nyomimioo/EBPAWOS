<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Request extends Model
{
    protected $fillable = [
        'reference_number',
        'user_id',
        'submitted_role_id',
        'request_type_id',
        'department_id',
        'title',
        'description',
        'request_data',
        'status_id',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'request_data' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function submittedRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'submitted_role_id');
    }

    public function requestType(): BelongsTo
    {
        return $this->belongsTo(RequestType::class);
    }

    public function requestFormSchemaVersion(): BelongsTo
    {
        return $this->belongsTo(
            RequestFormSchemaVersion::class,
            'request_form_schema_version_id'
        );
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RequestAttachment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(RequestStatusHistory::class);
    }

    public function workflowInstance(): HasOne
    {
        return $this->hasOne(WorkflowInstance::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
