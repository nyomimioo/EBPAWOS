<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequestTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('request-types.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'type_name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('request_types', 'type_name'),
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }
}