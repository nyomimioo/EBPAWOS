<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('departments.update') ?? false;
    }

    public function rules(): array
    {
        $department = $this->route('department');

        return [
            'department_name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('departments', 'department_name')
                    ->ignore($department?->id),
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
            'department_name.required' => 'Please enter a department name.',
            'department_name.unique' => 'This department name already exists.',
            'department_name.max' => 'Department name cannot exceed 150 characters.',
            'description.max' => 'Description cannot exceed 1000 characters.',
        ];
    }
}