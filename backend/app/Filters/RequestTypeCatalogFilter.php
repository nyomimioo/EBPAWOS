<?php

namespace App\Filters;

class RequestTypeCatalogFilter extends BaseFilter
{
    protected function searchColumns(): array
    {
        return [
            'request_types.type_name',
            'request_types.description',
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'type_name' => 'request_types.type_name',
            'id' => 'request_types.id',
        ];
    }

    protected function defaultSort(): string
    {
        return 'type_name';
    }

    protected function supportsPagination(): bool
    {
        return false;
    }
}
