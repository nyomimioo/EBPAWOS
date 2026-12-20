<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WorkflowTaskActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = match ($this->route()?->getName()) {
            'tasks.approve' => 'approvals.approve',
            'tasks.reject' => 'approvals.reject',
            'tasks.return' => 'approvals.return',
            default => 'approvals.view',
        };

        return $this->user()?->can($permission) ?? false;
    }

    public function rules(): array
    {
        $reasonRequired = in_array(
            $this->route()?->getName(),
            ['tasks.reject', 'tasks.return'],
            true
        );

        return [
            'comments' => [
                $reasonRequired ? 'required' : 'nullable',
                'string',
                'max:2000',
            ],
        ];
    }
}
