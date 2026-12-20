<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowRule extends Model
{
    protected $fillable = [
        'workflow_rule_set_id',
        'workflow_version_id',
        'rule_name',
        'priority',
        'is_active',
        'created_by',
        'target_workflow_version_id',
        'target_approval_route_id',
    ];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function ruleSet(): BelongsTo
    {
        return $this->belongsTo(WorkflowRuleSet::class, 'workflow_rule_set_id');
    }

    public function workflowVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class);
    }

    public function targetApprovalRoute(): BelongsTo
    {
        return $this->belongsTo(ApprovalRoute::class, 'target_approval_route_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function conditions(): HasMany
    {
        return $this->hasMany(WorkflowRuleCondition::class);
    }

    public function conditionGroups(): HasMany
    {
        return $this->hasMany(WorkflowConditionGroup::class)
            ->orderBy('group_order');
    }
}
