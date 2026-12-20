<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Models\WorkflowVersion;
use Illuminate\Support\Facades\Schema;

abstract class WorkflowRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('workflows.update') ?? false;
    }

    public function rules(): array
    {
        $rules = [
            'rule_name' => [
                'required',
                'string',
                'max:150',
            ],

            'priority' => [
                'required',
                'integer',
                'min:1',
            ],
            'target_approval_route_id' => ['nullable', 'integer'],
        ];

        $version = $this->route('version');
        if ($version instanceof WorkflowVersion && Schema::hasTable('approval_routes')) {
            $rules['target_approval_route_id'][] = [
                'required',
                Rule::exists('approval_routes', 'id')
                    ->where('workflow_version_id', $version->id)
                    ->where('is_active', true),
            ];
        }

        return $rules;
    }
}
