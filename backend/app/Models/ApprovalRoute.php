<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class ApprovalRoute extends Model
{
    protected $fillable = [
        'workflow_version_id',
        'route_key',
        'route_name',
        'is_default',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $route): void {
            $versionId = $route->workflow_version_id;
            if ($route->exists && $route->isDirty('workflow_version_id')) {
                throw new RuntimeException('An Approval Route cannot be moved between Workflow Versions.');
            }

            $status = WorkflowVersion::query()
                ->whereKey($versionId)
                ->with('status')
                ->first()?->status?->value_code;

            if ($status !== 'DRAFT') {
                throw new RuntimeException('Only Draft Workflow Versions can have editable Approval Routes.');
            }
        });

        static::deleting(function (self $route): void {
            if (
                $route->workflowVersion()
                    ->whereHas('status', fn ($query) => $query->where('value_code', '!=', 'DRAFT'))
                    ->exists()
            ) {
                throw new RuntimeException('Approval Routes in published Workflow Versions are immutable.');
            }
        });
    }

    public function workflowVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(WorkflowStep::class)->orderBy('route_step_order');
    }

    public function targetRules(): HasMany
    {
        return $this->hasMany(WorkflowRule::class, 'target_approval_route_id');
    }

    public function instances(): HasMany
    {
        return $this->hasMany(WorkflowInstance::class);
    }
}
