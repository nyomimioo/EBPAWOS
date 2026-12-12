<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRolePermissionsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('permissions')) {
            $this->merge([
                'permissions' => [],
            ]);
        }
    }

    public function authorize(): bool
    {
        $user = $this->user();
        $role = $this->route('role');

        return $user !== null
            && $role instanceof Role
            && $user->can('updatePermissions', $role);
    }

    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('permissions', 'id'),
            ],
        ];
    }
}