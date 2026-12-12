<?php

namespace App\Services;

use App\Contracts\RequestTypeRepositoryInterface;
use App\Contracts\RequestTypeServiceInterface;
use App\Models\AuditLog;
use App\Models\RequestType;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequestTypeService implements RequestTypeServiceInterface
{
    public function __construct(
        private RequestTypeRepositoryInterface $requestTypeRepository
    ) {}

    public function getRequestTypes(string $search = ''): Collection
    {
        return $this->requestTypeRepository->search($search);
    }

    public function createRequestType(array $data): RequestType
    {
        return DB::transaction(function () use ($data) {
            return $this->requestTypeRepository->create([
                'type_name' => trim($data['type_name']),
                'description' => $this->normalizeDescription(
                    $data['description'] ?? null
                ),
                'is_active' => true,
            ]);
        });
    }

    public function updateRequestType(
        RequestType $requestType,
        array $data
    ): RequestType {
        return DB::transaction(function () use ($requestType, $data) {
            $requestType = RequestType::query()
                ->lockForUpdate()
                ->findOrFail($requestType->id);

            if (!$requestType->is_active) {
                throw ValidationException::withMessages([
                    'request_type' => 'Inactive request types cannot be edited.',
                ]);
            }

            return $this->requestTypeRepository->update($requestType, [
                'type_name' => trim($data['type_name']),
                'description' => $this->normalizeDescription(
                    $data['description'] ?? null
                ),
            ]);
        });
    }

    public function deactivateRequestType(
        RequestType $requestType,
        User $actor,
        string $ipAddress
    ): RequestType {
        return DB::transaction(function () use (
            $requestType,
            $actor,
            $ipAddress
        ) {
            $requestType = RequestType::query()
                ->lockForUpdate()
                ->findOrFail($requestType->id);

            if (!$requestType->is_active) {
                throw ValidationException::withMessages([
                    'request_type' => 'This request type is already inactive.',
                ]);
            }

            $requestType->forceFill([
                'is_active' => false,
            ])->save();

            $this->writeAuditLog(
                $actor,
                'REQUEST_TYPE_DEACTIVATED',
                'Request type deactivated: ' . $requestType->type_name,
                $requestType,
                $ipAddress
            );

            return $requestType->refresh();
        });
    }

    public function reactivateRequestType(
        RequestType $requestType,
        User $actor,
        string $ipAddress
    ): RequestType {
        return DB::transaction(function () use (
            $requestType,
            $actor,
            $ipAddress
        ) {
            $requestType = RequestType::query()
                ->lockForUpdate()
                ->findOrFail($requestType->id);

            if ($requestType->is_active) {
                throw ValidationException::withMessages([
                    'request_type' => 'This request type is already active.',
                ]);
            }

            $requestType->forceFill([
                'is_active' => true,
            ])->save();

            $this->writeAuditLog(
                $actor,
                'REQUEST_TYPE_REACTIVATED',
                'Request type reactivated: ' . $requestType->type_name,
                $requestType,
                $ipAddress
            );

            return $requestType->refresh();
        });
    }

    private function writeAuditLog(
        User $actor,
        string $action,
        string $description,
        RequestType $requestType,
        string $ipAddress
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'MASTER_DATA',
            'description' => $description,
            'target_type' => RequestType::class,
            'target_id' => $requestType->id,
            'ip_address' => $ipAddress,
        ]);
    }

    private function normalizeDescription(?string $description): ?string
    {
        $description = trim((string) $description);

        return $description === '' ? null : $description;
    }
}