<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class WorkflowVersion extends Model
{
    protected $fillable = [
        'workflow_id',
        'version_number',
        'status_id',
        'created_by',
        'activated_at',
        'source_workflow_version_id',
        'published_by',
        'configuration_locked_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'activated_at' => 'datetime',
            'configuration_locked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            if (
                ! $version->isDirty('request_form_schema_version_id')
                || ! Schema::hasColumn(
                    'workflow_versions',
                    'request_form_schema_version_id'
                )
            ) {
                return;
            }

            $statusCode = static function (mixed $statusId): ?string {
                return LookupValue::query()
                    ->whereKey($statusId)
                    ->whereHas('category', fn ($query) => $query->where(
                        'category_code',
                        'WORKFLOW_VERSION_STATUS'
                    ))
                    ->value('value_code');
            };

            if (
                $statusCode($version->getRawOriginal('status_id')) !== 'DRAFT'
                || $statusCode($version->status_id) !== 'DRAFT'
            ) {
                throw new RuntimeException(
                    'The Form Schema Version pinned to a published Workflow Version is immutable.'
                );
            }
        });
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_workflow_version_id');
    }

    public function requestFormSchemaVersion(): BelongsTo
    {
        return $this->belongsTo(
            RequestFormSchemaVersion::class,
            'request_form_schema_version_id'
        );
    }

    public function ruleSetsUsingAsDefault(): HasMany
    {
        return $this->hasMany(WorkflowRuleSet::class, 'default_workflow_version_id');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(WorkflowRule::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(WorkflowStep::class);
    }

    public function approvalRoutes(): HasMany
    {
        return $this->hasMany(ApprovalRoute::class)->orderBy('id');
    }

    public function conditionGroups(): HasMany
    {
        return $this->hasMany(WorkflowConditionGroup::class);
    }

    public function instances(): HasMany
    {
        return $this->hasMany(WorkflowInstance::class);
    }

    public function approvalActions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class);
    }
}
