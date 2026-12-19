<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function instances(): HasMany
    {
        return $this->hasMany(WorkflowInstance::class);
    }

    public function approvalActions(): HasMany
    {
        return $this->hasMany(ApprovalAction::class);
    }
}
