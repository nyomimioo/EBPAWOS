<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class WorkflowConditionGroup extends Model
{
    protected $fillable = [
        'workflow_rule_id',
        'group_order',
    ];

    protected function casts(): array
    {
        return ['group_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $group): void {
            $ruleId = $group->workflow_rule_id;
            if ($group->exists && $group->isDirty('workflow_rule_id')) {
                throw new RuntimeException('A Condition Group cannot be moved between Workflow Rules.');
            }

            $status = WorkflowRule::query()
                ->whereKey($ruleId)
                ->with('workflowVersion.status')
                ->first()?->workflowVersion?->status?->value_code;

            if ($status !== 'DRAFT') {
                throw new RuntimeException('Only Draft Workflow Versions can have editable Condition Groups.');
            }
        });
    }

    public function workflowRule(): BelongsTo
    {
        return $this->belongsTo(WorkflowRule::class);
    }

    public function conditions(): HasMany
    {
        return $this->hasMany(WorkflowRuleCondition::class, 'condition_group_id')
            ->orderBy('condition_order');
    }
}
