<?php

namespace App\Filters;

class EmployeeFilter extends BaseFilter
{
    protected function searchColumns(): array
    {
        return [
            'users.employee_number',
            'users.name',
            'users.company_email',
        ];
    }

    protected function exactFilters(): array
    {
        return [
            'department_id' => 'users.department_id',
            'position_id' => 'users.position_id',
            'account_status_id' => 'users.account_status_id',
            'onboarding_status_id' => 'users.onboarding_status_id',
        ];
    }

    protected function dateColumn(): ?string
    {
        return 'users.created_at';
    }

    protected function sortableColumns(): array
    {
        return [
            'employee_number' => 'users.employee_number',
            'name' => 'users.name',
            'company_email' => 'users.company_email',
            'created_at' => 'users.created_at',
        ];
    }

    protected function defaultSort(): string
    {
        return 'employee_number';
    }
}
