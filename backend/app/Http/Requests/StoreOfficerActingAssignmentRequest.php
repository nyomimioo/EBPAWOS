<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOfficerActingAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user
            && $user->hasSelectedRole('Department Manager')
            && $user->hasPermission('officer-acting-assignments.create');
    }

    public function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'officer_role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('is_active', true)],
            'acting_officer_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'effective_start_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'effective_end_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:effective_start_at'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
