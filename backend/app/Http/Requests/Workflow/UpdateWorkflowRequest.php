<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkflowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('workflows.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'request_type_id' => [
                'required',
                'integer',
                Rule::exists('request_types', 'id')
                    ->where('is_active', true),
            ],
            'workflow_name' => [
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'request_type_id.exists' => 'Please select an active request type.',
            'workflow_name.required' => 'Workflow name is required.',
        ];
    }
}