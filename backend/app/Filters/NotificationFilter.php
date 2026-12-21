<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;

class NotificationFilter extends BaseFilter
{
    protected function searchColumns(): array
    {
        return ['notifications.title', 'notifications.message'];
    }

    protected function exactFilters(): array
    {
        return ['notification_type_id' => 'notifications.notification_type_id'];
    }

    protected function customFilters(): array
    {
        return [
            'status' => function (Builder $query, mixed $value): void {
                if ($value === 'read') {
                    $query->whereNotNull('notifications.read_at');
                } elseif ($value === 'unread') {
                    $query->whereNull('notifications.read_at');
                }
            },
        ];
    }

    protected function dateColumn(): ?string
    {
        return 'notifications.created_at';
    }

    protected function sortableColumns(): array
    {
        return [
            'created_at' => 'notifications.created_at',
            'title' => 'notifications.title',
        ];
    }

    protected function defaultSort(): string
    {
        return 'created_at';
    }

    protected function defaultDirection(): string
    {
        return 'desc';
    }
}
