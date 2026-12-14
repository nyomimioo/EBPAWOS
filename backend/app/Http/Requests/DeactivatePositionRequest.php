<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeactivatePositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('positions.deactivate') ?? false;
    }

    public function rules(): array
    {
        return [
            'reason' => [
                'required',
                'string',
                'max:1000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Please provide a reason for deactivating this position.',
            'reason.max' => 'The reason cannot exceed 1000 characters.',
        ];
    }
}
