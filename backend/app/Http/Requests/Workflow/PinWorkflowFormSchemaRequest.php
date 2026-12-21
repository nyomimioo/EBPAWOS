<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Foundation\Http\FormRequest;

class PinWorkflowFormSchemaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('workflows.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'request_form_schema_version_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'request_form_schema_version_id.required' => 'Choose a Published Form Schema Version.',
            'request_form_schema_version_id.integer' => 'Choose a valid Form Schema Version.',
            'request_form_schema_version_id.min' => 'Choose a valid Form Schema Version.',
        ];
    }
}
