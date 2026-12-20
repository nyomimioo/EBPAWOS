<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class WorkflowInstance extends Model
{
    protected $fillable = [
        'request_id',
        'workflow_version_id',
        'approval_route_id',
        'current_step_id',
        'status_id',
        'started_at',
        'completed_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $instance): void {
            if ($instance->isDirty('approval_route_id')) {
                throw new RuntimeException('The Approval Route pinned to a Workflow Instance is immutable.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class);
    }

    public function workflowVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class);
    }

    public function approvalRoute(): BelongsTo
    {
        return $this->belongsTo(ApprovalRoute::class);
    }

    public function currentStep(): BelongsTo
    {
        return $this->belongsTo(WorkflowStep::class, 'current_step_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(WorkflowInstanceHistory::class);
    }

    public function approvalActions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
