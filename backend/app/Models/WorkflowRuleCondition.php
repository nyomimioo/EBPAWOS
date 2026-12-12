<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowRuleCondition extends Model
{
    protected $fillable = [
        'workflow_rule_id',
        'condition_order',
        'field_key',
        'operator',
        'condition_value',
        'condition_value_to',
    ];

    protected function casts(): array
    {
        return [
            'condition_order' => 'integer',
        ];
    }

    public function workflowRule(): BelongsTo
    {
        return $this->belongsTo(WorkflowRule::class);
    }
}
