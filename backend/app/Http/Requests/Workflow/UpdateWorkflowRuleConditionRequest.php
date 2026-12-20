<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWorkflowRuleConditionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('workflows.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'field_key' => ['required', 'string', 'max:100'],
            'operator' => ['required', 'string', 'max:30'],
            'condition_value' => ['required', 'string', 'max:255'],
            'condition_value_to' => ['nullable', 'string', 'max:255'],
            'condition_group_id' => ['nullable', 'integer'],
            'request_form_field_id' => ['prohibited'],
        ];
    }
}
