<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MergeDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('departments.merge') ?? false;
    }

    public function rules(): array
    {
        return [
            'destination_department_id' => [
                'required',
                'integer',
                'exists:departments,id',
            ],
            'reason' => [
                'required',
                'string',
                'max:1000',
            ],
        ];
    }
}