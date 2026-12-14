<?php

namespace App\Repositories;

use App\Contracts\AuditLogRepositoryInterface;
use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AuditLogRepository implements AuditLogRepositoryInterface
{
    public function __construct(
        private AuditLog $model
    ) {}

    public function search(array $filters = []): LengthAwarePaginator
    {
        return $this->model->newQuery()
            ->with('user:id,name,employee_number,company_email')
            ->when(
                trim($filters['search'] ?? '') !== '',
                function ($query) use ($filters) {
                    $search = trim($filters['search']);

                    $query->where(function ($query) use ($search) {
                        $query->where('action', 'like', "%{$search}%")
                            ->orWhere('module', 'like', "%{$search}%")
                            ->orWhere('description', 'like', "%{$search}%")
                            ->orWhere('target_type', 'like', "%{$search}%")
                            ->orWhere('ip_address', 'like', "%{$search}%")
                            ->orWhereHas('user', function ($userQuery) use ($search) {
                                $userQuery->where('name', 'like', "%{$search}%")
                                    ->orWhere('employee_number', 'like', "%{$search}%")
                                    ->orWhere('company_email', 'like', "%{$search}%");
                            });
                    });
                }
            )
            ->when(
                !empty($filters['module']),
                fn ($query) => $query->where('module', $filters['module'])
            )
            ->when(
                !empty($filters['action']),
                fn ($query) => $query->where('action', $filters['action'])
            )
            ->when(
                !empty($filters['date_from']),
                fn ($query) => $query->whereDate('created_at', '>=', $filters['date_from'])
            )
            ->when(
                !empty($filters['date_to']),
                fn ($query) => $query->whereDate('created_at', '<=', $filters['date_to'])
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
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
}