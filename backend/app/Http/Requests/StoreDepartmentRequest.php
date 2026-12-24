<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('departments.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'department_name' => [
                'required',
                'string',
                'max:150',
                'unique:departments,department_name',
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'officer_role_id' => [
                'nullable',
                'integer',
                Rule::exists('roles', 'id')
                    ->where('is_active', true)
                    ->whereIn('role_name', ['HR Officer', 'IT Officer', 'Finance Officer']),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'department_name.required' => 'Please enter a department name.',
            'department_name.unique' => 'This department name already exists.',
            'department_name.max' => 'Department name cannot exceed 150 characters.',
            'description.max' => 'Description cannot exceed 1000 characters.',
            'officer_role_id.exists' => 'Choose an active HR, IT, or Finance Officer role.',
        ];
    }
}
