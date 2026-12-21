<?php

namespace App\Services;

use App\Contracts\AuditLogRepositoryInterface;
use App\Contracts\AuditLogServiceInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AuditLogService implements AuditLogServiceInterface
{
    public function __construct(
        private AuditLogRepositoryInterface $auditLogRepository
    ) {}

    public function getAuditLogs(array $filters = []): LengthAwarePaginator
    {
        return $this->auditLogRepository->search($filters);
    }

    public function getModules(): Collection
    {
        return $this->auditLogRepository->getModules();
    }

    public function getActions(?string $module = null): Collection
    {
        return $this->auditLogRepository->getActions($module);
    }

    public function getActors(): Collection
    {
        return $this->auditLogRepository->getActors();
    }
}