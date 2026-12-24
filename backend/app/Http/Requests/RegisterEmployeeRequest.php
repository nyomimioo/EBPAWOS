<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class RegisterEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'personal_email' => Str::lower(trim((string) $this->input('personal_email'))),
        ]);
    }

    public function rules(): array
    {
        $uniquePersonalEmail = Rule::unique('users', 'personal_email');
        if (Schema::hasTable('employee_registrations')) {
            $uniquePersonalEmail->using(function ($query): void {
                $query->whereNotExists(function ($registrationQuery): void {
                    $registrationQuery
                        ->selectRaw('1')
                        ->from('employee_registrations')
                        ->whereColumn(
                            'employee_registrations.employee_user_id',
                            'users.id'
                        )
                        ->where('employee_registrations.status', '!=', 'REJECTED');
                });
            });
        }

        return [
            'name' => ['required', 'string', 'max:150'],
            'personal_email' => [
                'required',
                'email',
                'max:255',
                $uniquePersonalEmail,
            ],
            'department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')
                    ->where(fn ($query) => $query
                        ->where('is_active', true)
                        ->whereNull('merged_into_department_id')),
            ],
            'position_id' => [
                'required',
                'integer',
                Rule::exists('positions', 'id')
                    ->where(fn ($query) => $query
                        ->where('department_id', $this->input('department_id'))
                        ->where('is_active', true)),
            ],
            'registration_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
