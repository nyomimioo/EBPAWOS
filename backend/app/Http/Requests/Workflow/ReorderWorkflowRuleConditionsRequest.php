<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Foundation\Http\FormRequest;

class ReorderWorkflowRuleConditionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('workflows.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'condition_ids' => ['required', 'array', 'min:1'],
            'condition_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ];
    }
}
