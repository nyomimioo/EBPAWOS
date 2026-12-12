<?php

namespace App\Http\Requests\Workflow;

use App\Models\Department;
use App\Models\LookupValue;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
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
        return [
            'step_name' => ['required', 'string', 'max:255'],
            'assignee_type' => ['required', Rule::in(['ROLE', 'USER'])],

            'assigned_role_id' => [
                'nullable',
                'required_if:assignee_type,ROLE',
                'prohibited_if:assignee_type,USER',
                'integer',
                Rule::exists('roles', 'id'),
            ],

            'assigned_user_id' => [
                'nullable',
                'required_if:assignee_type,USER',
                'prohibited_if:assignee_type,ROLE',
                'integer',
                Rule::exists('users', 'id'),
            ],

            'preview_department_id' => [
                'nullable',
                'required_if:assignee_type,ROLE',
                'prohibited_if:assignee_type,USER',
                'integer',
                Rule::exists('departments', 'id'),
            ],

            'filter_role_id' => [
                'nullable',
                'required_if:assignee_type,USER',
                'prohibited_if:assignee_type,ROLE',
                'integer',
                Rule::exists('roles', 'id'),
            ],

            'filter_department_id' => [
                'nullable',
                'required_if:assignee_type,USER',
                'prohibited_if:assignee_type,ROLE',
                'integer',
                Rule::exists('departments', 'id'),
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->input('assignee_type') === 'ROLE') {
                    $exists = $this->eligibleUsersQuery(
                        (int) $this->input('assigned_role_id'),
                        (int) $this->input('preview_department_id')
                    )->exists();

                    if (!$exists) {
                        $validator->errors()->add(
                            'preview_department_id',
                            'No eligible employee is available for this role in the selected department.'
                        );
                    }

                    return;
                }

                if ($this->input('assignee_type') === 'USER') {
                    $exists = $this->eligibleUsersQuery(
                        (int) $this->input('filter_role_id'),
                        (int) $this->input('filter_department_id')
                    )
                        ->whereKey($this->input('assigned_user_id'))
                        ->exists();

                    if (!$exists) {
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
        $role = Role::query()->find($roleId);

        if (!$role || !Department::query()
            ->whereKey($departmentId)
            ->where('is_active', true)
            ->exists()) {
            return User::query()->whereRaw('1 = 0');
        }

        $query = User::query()
            ->whereHas('roles', function (Builder $roleQuery) use ($roleId) {
                $roleQuery->where('roles.id', $roleId);
            });

        if ($role->role_name === 'Department Manager') {
            $activeStatusId = LookupValue::query()
                ->where('value_code', 'ACTIVE')
                ->whereHas('category', function (Builder $categoryQuery) {
                    $categoryQuery->where(
                        'category_code',
                        'MANAGER_ASSIGNMENT_STATUS'
                    );
                })
                ->value('id');

            if (!$activeStatusId) {
                return $query->whereRaw('1 = 0');
            }

            return $query->whereHas(
                'departmentManagerAssignments',
                function (Builder $assignmentQuery) use (
                    $departmentId,
                    $activeStatusId
                ) {
                    $assignmentQuery
                        ->where('department_id', $departmentId)
                        ->where('status_id', $activeStatusId)
                        ->whereIn('assignment_type', ['PRIMARY', 'ACTING']);
                }
            );
        }

        return $query
            ->where('department_id', $departmentId)
            ->whereHas('department', function (Builder $departmentQuery) {
                $departmentQuery->where('is_active', true);
            });
    }
}
