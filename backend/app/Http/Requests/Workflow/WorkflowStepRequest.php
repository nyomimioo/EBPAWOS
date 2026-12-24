<?php

namespace App\Http\Requests\Workflow;

use App\Models\Department;
use App\Models\OfficerResponsibilityDefinition;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowVersion;
use App\Services\WorkflowStepAssigneeEligibility;
use App\Support\Workflow\WorkflowApprovalAuthority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class WorkflowStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('workflows.update') ?? false;
    }

    public function rules(): array
    {
        $rules = [
            'step_name' => ['required', 'string', 'max:255'],
            'approval_route_id' => ['nullable', 'integer'],
            'route_step_order' => ['prohibited'],
            'step_order' => ['prohibited'],
            'assignee_type' => ['required', Rule::in(['ROLE', 'USER'])],
            'officer_responsibility_id' => ['nullable'],

            'assigned_role_id' => [
                'nullable',
                'required_if:assignee_type,ROLE',
                'prohibited_if:assignee_type,USER',
                'integer',
                Rule::exists('roles', 'id')->where('is_active', true),
            ],

            'assigned_user_id' => [
                'nullable',
                'required_if:assignee_type,USER',
                'prohibited_if:assignee_type,ROLE',
                'integer',
                Rule::exists('users', 'id'),
            ],

            'filter_role_id' => [
                'nullable',
                'required_if:assignee_type,USER',
                'prohibited_if:assignee_type,ROLE',
                'integer',
                Rule::exists('roles', 'id')->where('is_active', true),
            ],

            'filter_department_id' => [
                'nullable',
                'required_if:assignee_type,USER',
                'prohibited_if:assignee_type,ROLE',
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ],
        ];

        $version = $this->route('version');
        if ($version instanceof WorkflowVersion && Schema::hasTable('approval_routes')) {
            $rules['approval_route_id'][] = Rule::exists('approval_routes', 'id')
                ->where('workflow_version_id', $version->id)
                ->where('is_active', true);
        }

        $assignedRole = $this->input('assignee_type') === 'ROLE'
            ? Role::query()->find($this->input('assigned_role_id'))
            : null;

        $rules['preview_department_id'] = $assignedRole?->role_name === 'Department Manager'
            ? [
                'nullable',
                'prohibited_if:assignee_type,USER',
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ]
            : [
                'nullable',
                'required_if:assignee_type,ROLE',
                'prohibited_if:assignee_type,USER',
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ];

        return $rules;
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->input('assignee_type') === 'ROLE') {
                    $role = Role::query()->find($this->input('assigned_role_id'));

                    if ($role && ! WorkflowApprovalAuthority::mayActInRole($role->role_name)) {
                        $validator->errors()->add(
                            'assigned_role_id',
                            'The System Administrator role cannot be configured as a workflow approver.'
                        );

                        return;
                    }

                    $isOfficerRole = $role && in_array(
                        $role->role_name,
                        ['HR Officer', 'Finance Officer', 'IT Officer'],
                        true
                    );
                    if ($isOfficerRole) {
                        $version = $this->route('version');
                        $requestTypeId = $version instanceof WorkflowVersion
                            ? $version->workflow()->value('request_type_id')
                            : null;
                        $responsibilityId = $this->input('officer_responsibility_id');

                        if ($responsibilityId === 'LEGACY') {
                            return;
                        }

                        if ($responsibilityId === null || $responsibilityId === '') {
                            $validator->errors()->add(
                                'officer_responsibility_id',
                                'Choose a responsibility or explicitly retain the legacy assignment.'
                            );

                            return;
                        }

                        $responsibilityIsValid = $requestTypeId !== null
                            && Schema::hasTable('officer_responsibility_definitions')
                            && OfficerResponsibilityDefinition::query()
                                ->whereKey($responsibilityId)
                                ->where('is_active', true)
                                ->where('officer_role_id', $role->id)
                                ->whereHas('requestTypes', fn ($query) => $query
                                    ->whereKey($requestTypeId)
                                    ->where('request_types.is_active', true))
                                ->exists();

                        if (! $responsibilityIsValid) {
                            $validator->errors()->add(
                                'officer_responsibility_id',
                                'Choose an active responsibility for this officer role and workflow Request Type.'
                            );

                            return;
                        }

                        return;
                    } elseif ($this->filled('officer_responsibility_id')) {
                        $validator->errors()->add(
                            'officer_responsibility_id',
                            'Officer responsibilities can only be selected for HR, Finance, or IT role steps.'
                        );

                        return;
                    }

                    if ($role?->role_name === 'Department Manager') {
                        return;
                    }

                    $exists = $this->eligibleUsersQuery(
                        (int) $this->input('assigned_role_id'),
                        (int) $this->input('preview_department_id')
                    )->exists();

                    if (! $exists) {
                        $validator->errors()->add(
                            'preview_department_id',
                            'No eligible employee is available for this role in the selected department.'
                        );
                    }

                    return;
                }

                if ($this->input('assignee_type') === 'USER') {
                    if ($this->filled('officer_responsibility_id')) {
                        $validator->errors()->add(
                            'officer_responsibility_id',
                            'Officer responsibilities cannot be assigned to a specific-user step.'
                        );

                        return;
                    }

                    $role = Role::query()->find($this->input('filter_role_id'));
                    if ($role && ! WorkflowApprovalAuthority::mayActInRole($role->role_name)) {
                        $validator->errors()->add(
                            'filter_role_id',
                            'The System Administrator role cannot be configured as a workflow approver.'
                        );

                        return;
                    }

                    $exists = $this->eligibleUsersQuery(
                        (int) $this->input('filter_role_id'),
                        (int) $this->input('filter_department_id')
                    )
                        ->whereKey($this->input('assigned_user_id'))
                        ->exists();

                    if (! $exists) {
                        $validator->errors()->add(
                            'assigned_user_id',
                            'The selected employee is not eligible for the selected role and department.'
                        );
                    }
                }
            },
        ];
    }

    private function eligibleUsersQuery(
        int $roleId,
        int $departmentId
    ): Builder {
        $role = Role::query()
            ->where('is_active', true)
            ->find($roleId);
        $department = Department::query()
            ->where('is_active', true)
            ->whereKey($departmentId)
            ->first();

        if (! $role || ! $department) {
            return User::query()->whereRaw('1 = 0');
        }

        return app(WorkflowStepAssigneeEligibility::class)
            ->eligibleUsersQuery($role, $department);
    }
}
