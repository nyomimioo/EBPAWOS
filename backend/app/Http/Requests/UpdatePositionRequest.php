<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('positions.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'department_id' => [
                'required',
                'integer',
                'exists:departments,id',
            ],
            'position_name' => [
                'required',
                'string',
                'max:150',
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'role_ids' => [
                'nullable',
                'array',
            ],
            'role_ids.*' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')
                    ->where(fn ($query) => $query->where('role_name', '!=', 'System Administrator')),
                'distinct',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'department_id.required' => 'Please select a department.',
            'department_id.exists' => 'The selected department is invalid.',
            'position_name.required' => 'Please enter a position name.',
            'position_name.max' => 'Position name cannot exceed 150 characters.',
            'role_ids.*.exists' => 'One or more selected roles are invalid or cannot be assigned to a position.',
            'role_ids.*.distinct' => 'Duplicate role selections are not allowed.',
            'description.max' => 'Description cannot exceed 1000 characters.',
        ];
    }
}
