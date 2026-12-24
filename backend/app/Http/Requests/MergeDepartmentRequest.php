<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MergeDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('departments.merge') ?? false;
    }

    public function rules(): array
    {
        return [
            'department_ids' => [
                'required',
                'array',
                'min:2',
            ],
            'department_ids.*' => [
                'required',
                'integer',
                'distinct',
                'exists:departments,id',
            ],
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
            'primary_manager_id' => [
                'nullable',
                'integer',
                'exists:users,id',
            ],
            'backup_manager_id' => [
                'nullable',
                'integer',
                'exists:users,id',
            ],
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
            'department_ids.min' => 'Select at least two departments to merge.',
            'department_name.unique' => 'This department name already exists.',
        ];
    }
}
