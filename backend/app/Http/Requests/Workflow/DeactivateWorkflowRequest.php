<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Foundation\Http\FormRequest;

class DeactivateWorkflowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('workflows.deactivate') ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}