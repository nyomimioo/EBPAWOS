<?php

namespace App\Filters;

class AuditLogFilter extends BaseFilter
{
    protected function searchColumns(): array
    {
        return [
            'audit_logs.action',
            'audit_logs.module',
            'audit_logs.description',
            'audit_logs.target_type',
            'audit_logs.ip_address',
        ];
    }

    protected function searchRelations(): array
    {
        return [
            'user' => ['users.name', 'users.employee_number', 'users.company_email'],
        ];
    }

    protected function exactFilters(): array
    {
        return [
            'module' => 'audit_logs.module',
            'action' => 'audit_logs.action',
            'actor_id' => 'audit_logs.user_id',
        ];
    }

    protected function dateColumn(): ?string
    {
        return 'audit_logs.created_at';
    }

    protected function sortableColumns(): array
    {
        return [
            'created_at' => 'audit_logs.created_at',
            'action' => 'audit_logs.action',
            'module' => 'audit_logs.module',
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
