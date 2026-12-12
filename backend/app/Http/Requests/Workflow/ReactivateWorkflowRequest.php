<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Foundation\Http\FormRequest;

class ReactivateWorkflowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('workflows.activate') ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}