<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Foundation\Http\FormRequest;

abstract class WorkflowRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('workflows.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'rule_name' => [
                'required',
                'string',
                'max:150',
            ],

            'priority' => [
                'required',
                'integer',
                'min:1',
            ],
        ];
    }
}
