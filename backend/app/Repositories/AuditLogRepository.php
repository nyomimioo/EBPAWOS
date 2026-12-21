<?php

namespace App\Repositories;

use App\Contracts\AuditLogRepositoryInterface;
use App\Filters\AuditLogFilter;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AuditLogRepository implements AuditLogRepositoryInterface
{
    public function __construct(
        private AuditLog $model
    ) {}

    public function search(array $filters = []): LengthAwarePaginator
    {
        $query = $this->model->newQuery()
            ->with('user:id,name,employee_number,company_email');

        return (new AuditLogFilter)->paginate($query, $filters);
    }

    public function getModules(): Collection
    {
        return $this->model->newQuery()
            ->whereNotNull('module')
            ->distinct()
            ->orderBy('module')
            ->pluck('module');
    }

    public function getActions(?string $module = null): Collection
    {
        return $this->model->newQuery()
            ->whereNotNull('action')
            ->when(
                $module !== null && $module !== '',
                fn ($query) => $query->where('module', $module)
            )
            ->distinct()
            ->orderBy('action')
            ->pluck('action');
    }

    public function getActors(): Collection
    {
        $userIds = $this->model->newQuery()
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id');

        return User::query()
            ->whereIn('id', $userIds)
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}