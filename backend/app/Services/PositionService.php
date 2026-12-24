<?php

namespace App\Services;

use App\Contracts\PositionRepositoryInterface;
use App\Contracts\PositionServiceInterface;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PositionService implements PositionServiceInterface
{
    public function __construct(
        private PositionRepositoryInterface $positionRepository
    ) {}

    public function getPositions(
        string $search = '',
        ?int $departmentId = null,
        ?bool $isActive = null
    ): Collection {
        return $this->positionRepository->search(
            $search,
            $departmentId,
            $isActive
        );
    }

    public function paginatePositions(
        string $search = '',
        ?int $departmentId = null,
        ?bool $isActive = null,
        int $perPage = 10
    ): LengthAwarePaginator {
        return $this->positionRepository->paginateSearch(
            $search,
            $departmentId,
            $isActive,
            $perPage
        );
    }

    public function createPosition(
        array $data,
        User $actor,
        string $ipAddress
    ): Position {
        return DB::transaction(function () use ($data, $actor, $ipAddress) {
            $department = Department::query()
                ->lockForUpdate()
                ->findOrFail($data['department_id']);

            $this->ensureActiveDepartment($department);

            $positionName = trim($data['position_name']);

            $this->ensureUniquePositionName(
                $department->id,
                $positionName
            );

            $roleIds = $this->validateRoleIds($data['role_ids'] ?? []);

            $position = $this->positionRepository->create([
                'department_id' => $department->id,
                'position_name' => $positionName,
                'description' => $this->normalizeDescription(
                    $data['description'] ?? null
                ),
                'is_active' => true,
            ]);

            $this->syncPositionRoles($position, $roleIds);

            $this->writeAuditLog(
                $actor,
                'POSITION_CREATED',
                'Position created: ' . $position->position_name .
                    '. Department: ' . $department->department_name,
                $position,
                $ipAddress
            );

            if ($roleIds !== []) {
                $this->writeAuditLog(
                    $actor,
                    'POSITION_ROLE_MAPPING_UPDATED',
                    'Role mapping created for position: ' .
                        $position->position_name .
                        '. Assigned role IDs: ' . implode(', ', $roleIds),
                    $position,
                    $ipAddress
                );
            }

            return $position->refresh()->load(['department', 'roles']);
        });
    }

    public function updatePosition(
        Position $position,
        array $data,
        User $actor,
        string $ipAddress
    ): Position {
        return DB::transaction(function () use (
            $position,
            $data,
            $actor,
            $ipAddress
        ) {
            $position = Position::query()
                ->lockForUpdate()
                ->findOrFail($position->id);

            $this->ensureActivePosition($position);

            $department = Department::query()
                ->lockForUpdate()
                ->findOrFail($data['department_id']);

            $this->ensureActiveDepartment($department);

            if (
                $position->department_id !== $department->id
                && $position->users()->exists()
            ) {
                throw ValidationException::withMessages([
                    'department_id' => 'Employees are assigned to this position. Reassign all employees before changing its department.',
                ]);
            }

            $positionName = trim($data['position_name']);

            $this->ensureUniquePositionName(
                $department->id,
                $positionName,
                $position->id
            );

            $roleIds = $this->validateRoleIds($data['role_ids'] ?? []);

            $oldRoleIds = $position->roles()
                ->pluck('roles.id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();

            $newRoleIds = collect($roleIds)
                ->sort()
                ->values()
                ->all();

            $mappingChanged = $oldRoleIds !== $newRoleIds;

            $position = $this->positionRepository->update($position, [
                'department_id' => $department->id,
                'position_name' => $positionName,
                'description' => $this->normalizeDescription(
                    $data['description'] ?? null
                ),
            ]);

            if ($mappingChanged) {
                $this->syncPositionRoles($position, $newRoleIds);

                $this->writeAuditLog(
                    $actor,
                    'POSITION_ROLE_MAPPING_UPDATED',
                    'Role mapping updated for position: ' .
                        $position->position_name .
                        '. Previous role IDs: ' .
                        ($oldRoleIds === [] ? 'None' : implode(', ', $oldRoleIds)) .
                        '. New role IDs: ' .
                        ($newRoleIds === [] ? 'None' : implode(', ', $newRoleIds)),
                    $position,
                    $ipAddress
                );
            }

            $this->writeAuditLog(
                $actor,
                'POSITION_UPDATED',
                'Position updated: ' . $position->position_name .
                    '. Department: ' . $department->department_name,
                $position,
                $ipAddress
            );

            return $position->refresh()->load(['department', 'roles']);
        });
    }

    public function deactivatePosition(
        Position $position,
        string $reason,
        User $actor,
        string $ipAddress
    ): Position {
        return DB::transaction(function () use (
            $position,
            $reason,
            $actor,
            $ipAddress
        ) {
            $position = Position::query()
                ->lockForUpdate()
                ->findOrFail($position->id);

            $this->ensureActivePosition($position);

            if ($position->users()->exists()) {
                throw ValidationException::withMessages([
                    'position' => 'Reassign all employees to another active position before deactivation.',
                ]);
            }

            $reason = trim($reason);

            if ($reason === '') {
                throw ValidationException::withMessages([
                    'reason' => 'A deactivation reason is required.',
                ]);
            }

            $position->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivation_reason' => $reason,
            ])->save();

            $this->writeAuditLog(
                $actor,
                'POSITION_DEACTIVATED',
                'Position deactivated: ' . $position->position_name .
                    '. Reason: ' . $reason,
                $position,
                $ipAddress
            );

            return $position->refresh()->load(['department', 'roles']);
        });
    }

    public function reactivatePosition(
        Position $position,
        User $actor,
        string $ipAddress
    ): Position {
        return DB::transaction(function () use (
            $position,
            $actor,
            $ipAddress
        ) {
            $position = Position::query()
                ->lockForUpdate()
                ->findOrFail($position->id);

            if ($position->is_active) {
                throw ValidationException::withMessages([
                    'position' => 'This position is already active.',
                ]);
            }

            $department = Department::query()
                ->lockForUpdate()
                ->findOrFail($position->department_id);

            $this->ensureActiveDepartment($department);

            $position->forceFill([
                'is_active' => true,
                'deactivated_at' => null,
                'deactivation_reason' => null,
            ])->save();

            $this->writeAuditLog(
                $actor,
                'POSITION_REACTIVATED',
                'Position reactivated: ' . $position->position_name,
                $position,
                $ipAddress
            );

            return $position->refresh()->load(['department', 'roles']);
        });
    }

    private function validateRoleIds(array $roleIds): array
    {
        $roleIds = collect($roleIds)
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($roleIds === []) {
            return [];
        }

        $roles = Role::query()
            ->whereIn('id', $roleIds)
            ->get(['id', 'role_name']);

        if ($roles->count() !== count($roleIds)) {
            throw ValidationException::withMessages([
                'role_ids' => 'One or more selected roles are invalid.',
            ]);
        }

        if ($roles->contains(
            fn (Role $role) => $role->role_name === 'System Administrator'
        )) {
            throw ValidationException::withMessages([
                'role_ids' => 'The System Administrator role cannot be assigned to a position.',
            ]);
        }

        return $roles->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();
    }

    private function syncPositionRoles(
        Position $position,
        array $roleIds
    ): void {
        $syncData = [];

        foreach ($roleIds as $roleId) {
            $syncData[$roleId] = [
                'assigned_at' => now(),
            ];
        }

        $position->roles()->sync($syncData);
    }

    private function ensureActiveDepartment(Department $department): void
    {
        if (!$department->is_active) {
            throw ValidationException::withMessages([
                'department_id' => 'The selected department is inactive.',
            ]);
        }
    }

    private function ensureActivePosition(Position $position): void
    {
        if (!$position->is_active) {
            throw ValidationException::withMessages([
                'position' => 'Inactive positions cannot be edited or deactivated.',
            ]);
        }
    }

    private function ensureUniquePositionName(
        int $departmentId,
        string $positionName,
        ?int $ignorePositionId = null
    ): void {
        $exists = Position::query()
            ->where('department_id', $departmentId)
            ->where('position_name', $positionName)
            ->when(
                $ignorePositionId !== null,
                fn ($query) => $query->where('id', '!=', $ignorePositionId)
            )
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'position_name' => 'This position name already exists in the selected department.',
            ]);
        }
    }

    private function writeAuditLog(
        User $actor,
        string $action,
        string $description,
        Position $position,
        string $ipAddress
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'ORGANIZATION',
            'description' => $description,
            'target_type' => Position::class,
            'target_id' => $position->id,
            'ip_address' => $ipAddress,
        ]);
    }

    private function normalizeDescription(?string $description): ?string
    {
        $description = trim((string) $description);

        return $description === '' ? null : $description;
    }
}
