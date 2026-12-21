<?php

namespace App\Filters;

class RequestFilter extends BaseFilter
{
    protected function searchColumns(): array
    {
        return [
            'requests.reference_number',
            'requests.title',
            'requests.description',
        ];
    }

    protected function searchRelations(): array
    {
        return [
            'requestType' => ['request_types.type_name'],
            'user' => ['users.name'],
        ];
    }

    protected function exactFilters(): array
    {
        return [
            'department_id' => 'requests.department_id',
            'request_type_id' => 'requests.request_type_id',
            'status_id' => 'requests.status_id',
            'requester_id' => 'requests.user_id',
        ];
    }

    protected function dateColumn(): ?string
    {
        return 'requests.submitted_at';
    }

    protected function sortableColumns(): array
    {
        return [
            'submitted_at' => 'requests.submitted_at',
            'created_at' => 'requests.created_at',
            'reference_number' => 'requests.reference_number',
            'title' => 'requests.title',
        ];
    }

    protected function defaultSort(): string
    {
        return 'submitted_at';
    }

    protected function defaultDirection(): string
    {
        return 'desc';
    }
}
