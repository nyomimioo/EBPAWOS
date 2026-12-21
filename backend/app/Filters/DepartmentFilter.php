<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;

class DepartmentFilter extends BaseFilter
{
    protected function searchColumns(): array
    {
        return ['departments.department_name', 'departments.description'];
    }

    protected function customFilters(): array
    {
        return [
            'status' => function (Builder $query, mixed $value): void {
                match ($value) {
                    'active' => $query
                        ->where('departments.is_active', true)
                        ->whereNull('departments.merged_into_department_id'),
                    'inactive' => $query
                        ->where('departments.is_active', false)
                        ->whereNull('departments.merged_into_department_id'),
                    'merged' => $query->whereNotNull('departments.merged_into_department_id'),
                };
            },
            'primary_manager_id' => function (Builder $query, mixed $value): void {
                $query->whereHas(
                    'activePrimaryManagerAssignment',
                    fn (Builder $assignmentQuery) => $assignmentQuery
                        ->where('user_id', $value)
                );
            },
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'department_name' => 'departments.department_name',
            'created_at' => 'departments.created_at',
            'is_active' => 'departments.is_active',
        ];
    }

    protected function defaultSort(): string
    {
        return 'department_name';
    }
}
