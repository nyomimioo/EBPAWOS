<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRequestTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('request-types.update') ?? false;
    }

    public function rules(): array
    {
        $requestType = $this->route('requestType');

        return [
            'type_name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('request_types', 'type_name')
                    ->ignore($requestType?->id),
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }
}