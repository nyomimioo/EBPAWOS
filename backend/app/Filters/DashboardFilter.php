<?php

namespace App\Filters;

class DashboardFilter extends RequestFilter
{
    protected function supportsSearch(): bool
    {
        return false;
    }

    protected function supportsSorting(): bool
    {
        return false;
    }

    protected function supportsPagination(): bool
    {
        return false;
    }

    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'department_id' => ['nullable', 'integer'],
            'request_type_id' => ['nullable', 'integer'],
            'status_id' => ['nullable', 'integer'],
        ];
    }
}
