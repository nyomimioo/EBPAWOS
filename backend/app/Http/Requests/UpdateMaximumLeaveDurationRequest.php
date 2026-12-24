<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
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
            'annual_leave_entitlement_days' => [
                'sometimes',
                'required_with:annual_leave_waiting_period_months',
                'integer',
                'min:0',
                'max:365',
            ],
            'annual_leave_waiting_period_months' => [
                'sometimes',
                'required_with:annual_leave_entitlement_days',
                'integer',
                'min:1',
                'max:60',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $hasEntitlement = $this->exists('annual_leave_entitlement_days');
            $hasWaitingPeriod = $this->exists('annual_leave_waiting_period_months');
            if ($hasEntitlement === $hasWaitingPeriod) {
                return;
            }

            $missingField = $hasEntitlement
                ? 'annual_leave_waiting_period_months'
                : 'annual_leave_entitlement_days';
            $validator->errors()->add(
                $missingField,
                'Annual Leave entitlement and waiting period must be provided together.'
            );
        });
    }
}
