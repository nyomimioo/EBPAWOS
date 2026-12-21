<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowRuleCondition extends Model
{
    protected $fillable = [
        'workflow_rule_id',
        'condition_group_id',
        'request_form_field_id',
        'condition_order',
        'field_key',
        'operator',
        'condition_value',
        'condition_value_to',
        'condition_values',
    ];

    protected function casts(): array
    {
        return [
            'condition_order' => 'integer',
            'condition_values' => 'array',
        ];
    }

    public function workflowRule(): BelongsTo
    {
        return $this->belongsTo(WorkflowRule::class);
    }

    public function conditionGroup(): BelongsTo
    {
        return $this->belongsTo(WorkflowConditionGroup::class);
    }

    public function requestFormField(): BelongsTo
    {
        return $this->belongsTo(RequestFormField::class);
    }
}
