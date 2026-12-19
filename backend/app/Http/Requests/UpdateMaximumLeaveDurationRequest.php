<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMaximumLeaveDurationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user
            && $user->hasSelectedRole('System Administrator')
            && $user->hasPermission('system-settings.update');
    }

    public function rules(): array
    {
        return [
            'maximum_leave_duration_days' => ['required', 'integer', 'min:1'],
        ];
    }
}
