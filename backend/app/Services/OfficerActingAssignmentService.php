<?php

namespace App\Services;

use App\Contracts\NotificationServiceInterface;
use App\Contracts\OfficerActingAssignmentRepositoryInterface;
use App\Contracts\OfficerActingAssignmentServiceInterface;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DepartmentManagerAssignment;
use App\Models\LookupCategory;
use App\Models\OfficerActingAssignment;
use App\Models\OfficerResponsibility;
use App\Models\OfficerResponsibilityBackup;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OfficerActingAssignmentService implements OfficerActingAssignmentServiceInterface
{
    public function __construct(
        private readonly OfficerActingAssignmentRepositoryInterface $assignmentRepository,
        private readonly NotificationServiceInterface $notificationService
    ) {}

    public function getAssignments(?int $departmentId = null): Collection
    {
        return $this->assignmentRepository->getAssignments($departmentId);
    }

    public function getEligibleCandidates(int $departmentId, int $officerRoleId): Collection
    {
        $officerRole = Role::query()->where('is_active', true)->find($officerRoleId);
        if (! $officerRole || ! $this->isOfficerRole($officerRole->role_name)) {
            return collect();
        }

        $originalId = OfficerResponsibility::query()
            ->where('department_id', $departmentId)
            ->where('officer_role_id', $officerRoleId)
            ->value('primary_officer_id');

        return User::query()
            ->where('department_id', $departmentId)
            ->whereHas('accountStatus', function (Builder $statusQuery): void {
                $statusQuery
                    ->where('value_code', 'ACTIVE')
                    ->where('is_active', true)
                    ->whereHas('category', fn (Builder $category) => $category
                        ->where('category_code', 'ACCOUNT_STATUS')
                        ->where('is_active', true));
            })
            ->whereHas('roles', function (Builder $roleQuery) use ($officerRole): void {
                $roleQuery
                    ->where('roles.id', $officerRole->id)
                    ->where('roles.is_active', true);
            })
            ->when($originalId !== null, fn (Builder $query) => $query->whereKeyNot($originalId))
            ->orderBy('name')
            ->get();
    }

    public function getResponsibilityCandidates(int $departmentId, int $officerRoleId): Collection
    {
        $role = Role::query()->where('is_active', true)->find($officerRoleId);
        if (! $role || ! $this->isOfficerRole($role->role_name)) {
            return collect();
        }

        return User::query()
            ->where('department_id', $departmentId)
            ->whereHas('accountStatus', function (Builder $statusQuery): void {
                $statusQuery
                    ->where('value_code', 'ACTIVE')
                    ->where('is_active', true)
                    ->whereHas('category', fn (Builder $category) => $category
                        ->where('category_code', 'ACCOUNT_STATUS')
                        ->where('is_active', true));
            })
            ->whereHas('roles', fn (Builder $roleQuery) => $roleQuery
                ->where('roles.id', $role->id)
                ->where('roles.is_active', true))
            ->orderBy('name')
            ->get();
    }

    public function getResponsibilities(?int $departmentId = null): Collection
    {
        return OfficerResponsibility::query()
            ->with([
                'department',
                'officerRole',
                'primaryOfficer',
                'assignedBy',
                'backups' => fn ($query) => $query->where('is_active', true)->with('user'),
            ])
            ->when($departmentId !== null, fn (Builder $query) => $query->where('department_id', $departmentId))
            ->orderBy('department_id')
            ->orderBy('officer_role_id')
            ->get();
    }

    public function saveResponsibility(array $data, User $actor, string $ipAddress): OfficerResponsibility
    {
        $departmentId = (int) $data['department_id'];
        $roleId = (int) $data['officer_role_id'];
        $this->ensureDepartmentManagerAuthority($actor, $departmentId, 'officer-acting-assignments.manage');

        return DB::transaction(function () use ($data, $actor, $ipAddress, $departmentId, $roleId): OfficerResponsibility {
            $department = Department::query()->lockForUpdate()->where('is_active', true)->findOrFail($departmentId);
            $role = Role::query()->where('is_active', true)->findOrFail($roleId);
            if (! $this->isOfficerRole($role->role_name)) {
                throw ValidationException::withMessages([
                    'officer_role_id' => 'Choose an HR, Finance, or IT Officer responsibility.',
                ]);
            }
            $this->assertNotLegacyHrMutation($role);

            $primaryId = (int) $data['primary_officer_id'];
            $this->assertEligibleOfficer($primaryId, $departmentId, $role, 'primary_officer_id');
            $backupIds = collect($data['backup_officer_ids'] ?? [])
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values();
            if ($backupIds->contains($primaryId)) {
                throw ValidationException::withMessages([
                    'backup_officer_ids' => 'The Primary Officer cannot also be designated as a Backup Officer.',
                ]);
            }
            foreach ($backupIds as $backupId) {
                $this->assertEligibleOfficer($backupId, $departmentId, $role, 'backup_officer_ids');
            }

            $responsibility = OfficerResponsibility::query()
                ->where('department_id', $departmentId)
                ->where('officer_role_id', $roleId)
                ->lockForUpdate()
                ->first();

            if ($responsibility && (int) $responsibility->primary_officer_id !== $primaryId) {
                $activeStatusId = $this->lookupValueId('MANAGER_ASSIGNMENT_STATUS', 'ACTIVE');
                $now = Carbon::now();
                $hasEffectiveAssignment = OfficerActingAssignment::query()
                    ->where('department_id', $departmentId)
                    ->where('officer_role_id', $roleId)
                    ->where('status_id', $activeStatusId)
                    ->where('effective_end_at', '>', $now)
                    ->exists();
                if ($hasEffectiveAssignment) {
                    throw ValidationException::withMessages([
                        'primary_officer_id' => 'The Primary Officer cannot be changed while an Acting assignment is effective.',
                    ]);
                }
            }

            $previousPrimaryId = $responsibility?->primary_officer_id;
            if ($responsibility) {
                $responsibility->update([
                    'primary_officer_id' => $primaryId,
                    'assigned_by' => $actor->id,
                ]);
            } else {
                $responsibility = OfficerResponsibility::query()->create([
                    'department_id' => $departmentId,
                    'officer_role_id' => $roleId,
                    'primary_officer_id' => $primaryId,
                    'assigned_by' => $actor->id,
                ]);
            }

            $currentBackups = OfficerResponsibilityBackup::query()
                ->where('officer_responsibility_id', $responsibility->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->get();
            foreach ($currentBackups as $backup) {
                if (! $backupIds->contains((int) $backup->user_id)) {
                    $backup->update([
                        'is_active' => false,
                        'revoked_at' => now(),
                        'revoked_by' => $actor->id,
                    ]);
                }
            }

            foreach ($backupIds as $backupId) {
                OfficerResponsibilityBackup::query()->updateOrCreate(
                    [
                        'officer_responsibility_id' => $responsibility->id,
                        'user_id' => $backupId,
                    ],
                    [
                        'assigned_by' => $actor->id,
                        'is_active' => true,
                        'revoked_at' => null,
                        'revoked_by' => null,
                    ]
                );
            }

            $this->writeResponsibilityAuditLog(
                $actor,
                $responsibility,
                $previousPrimaryId !== null ? (int) $previousPrimaryId : null,
                $backupIds->all(),
                $ipAddress
            );

            return $responsibility->load(['department', 'officerRole', 'primaryOfficer']);
        });
    }

    public function getHistory(int $assignmentId): Collection
    {
        return $this->assignmentRepository->getHistory($assignmentId);
    }

    public function createAssignment(array $data, User $actor, string $ipAddress): OfficerActingAssignment
    {
        $this->ensureDepartmentManagerAuthority($actor, (int) $data['department_id'], 'officer-acting-assignments.create');

        return DB::transaction(function () use ($data, $actor, $ipAddress): OfficerActingAssignment {
            $department = Department::query()->lockForUpdate()
                ->where('is_active', true)
                ->findOrFail((int) $data['department_id']);

            $officerRole = Role::query()->where('is_active', true)
                ->findOrFail((int) $data['officer_role_id']);
            if (! $this->isOfficerRole($officerRole->role_name)) {
                throw ValidationException::withMessages([
                    'officer_role_id' => 'Choose an HR, Finance, or IT Officer responsibility.',
                ]);
            }
            $this->assertNotLegacyHrMutation($officerRole);

            $responsibility = OfficerResponsibility::query()
                ->where('department_id', $department->id)
                ->where('officer_role_id', $officerRole->id)
                ->lockForUpdate()
                ->first();
            if (! $responsibility) {
                throw ValidationException::withMessages([
                    'officer_role_id' => "No Primary {$officerRole->role_name} is configured for this department. Configure its Officer responsibility first.",
                ]);
            }
            $original = User::query()->with(['accountStatus.category'])->findOrFail((int) $responsibility->primary_officer_id);
            $this->assertEligibleOfficer((int) $original->id, (int) $department->id, $officerRole, 'officer_role_id');

            $acting = User::query()->with(['accountStatus.category', 'roles'])
                ->lockForUpdate()
                ->findOrFail((int) $data['acting_officer_id']);
            if (
                (int) $acting->department_id !== (int) $department->id
                || ! $this->hasActiveAccount($acting)
                || ! $acting->roles()->where('roles.id', $officerRole->id)->where('roles.is_active', true)->exists()
                || (int) $acting->id === (int) $original->id
            ) {
                throw ValidationException::withMessages([
                    'acting_officer_id' => 'Choose an active, eligible Officer from the selected department.',
                ]);
            }

            $start = $this->parseDateTime($data['effective_start_at'], 'effective_start_at');
            $end = $this->parseDateTime($data['effective_end_at'], 'effective_end_at');
            if (! $end->gt($start)) {
                throw ValidationException::withMessages([
                    'effective_end_at' => 'Effective end must be after effective start.',
                ]);
            }

            $activeStatusId = $this->lookupValueId('MANAGER_ASSIGNMENT_STATUS', 'ACTIVE');
            $this->assertNoConflict(
                (int) $department->id,
                (int) $officerRole->id,
                $activeStatusId,
                $start,
                $end
            );

            $assignment = $this->assignmentRepository->createAssignment([
                'department_id' => $department->id,
                'officer_role_id' => $officerRole->id,
                'original_officer_id' => $original->id,
                'acting_officer_id' => $acting->id,
                'assigned_by' => $actor->id,
                'status_id' => $activeStatusId,
                'effective_start_at' => $start,
                'effective_end_at' => $end,
                'reason' => trim((string) $data['reason']),
                'activated_at' => Carbon::now(),
                'revoked_at' => null,
                'revoked_by' => null,
                'revocation_reason' => null,
            ]);

            $this->recordHistory($assignment, 'CREATED', $actor);
            $this->recordHistory($assignment, 'ACTIVATED', $actor);
            $this->writeAuditLog(
                $actor,
                'OFFICER_ACTING_ASSIGNMENT_CREATED',
                "Created {$officerRole->role_name} Acting assignment for {$acting->name} in {$department->department_name}.",
                $assignment,
                $ipAddress
            );

            $this->notify(
                $acting,
                'OFFICER_ACTING_CREATED',
                'OFFICER_ACTING_CREATED_FOR_ACTING',
                ['role' => $officerRole->role_name, 'department' => $department->department_name],
                $assignment
            );
            $this->notify(
                $original,
                'OFFICER_ACTING_CREATED',
                'OFFICER_ACTING_CREATED_FOR_PRIMARY',
                ['role' => $officerRole->role_name, 'department' => $department->department_name],
                $assignment
            );

            return $assignment;
        });
    }

    public function revokeAssignment(
        OfficerActingAssignment $assignment,
        string $reason,
        User $actor,
        string $ipAddress
    ): OfficerActingAssignment {
        $officerRole = $assignment->officerRole;
        if ($officerRole?->role_name === 'HR Officer') {
            abort(403, 'HR Officer assignments are managed through Dynamic Work Allocations.');
        }

        $this->ensureDepartmentManagerAuthority(
            $actor,
            (int) $assignment->department_id,
            'officer-acting-assignments.revoke'
        );

        return DB::transaction(function () use ($assignment, $reason, $actor, $ipAddress): OfficerActingAssignment {
            $locked = $this->assignmentRepository->findForUpdate((int) $assignment->id);
            $inactiveStatusId = $this->lookupValueId('MANAGER_ASSIGNMENT_STATUS', 'INACTIVE');
            if ((int) $locked->status_id === $inactiveStatusId) {
                throw ValidationException::withMessages([
                    'assignment' => 'This Acting assignment is already revoked.',
                ]);
            }

            $now = Carbon::now();
            $locked = $this->assignmentRepository->updateAssignment($locked, [
                'status_id' => $inactiveStatusId,
                'revoked_at' => $now,
                'revoked_by' => $actor->id,
                'revocation_reason' => trim($reason),
                'effective_end_at' => $now,
            ]);

            $this->recordHistory($locked, 'REVOKED', $actor);
            $this->writeAuditLog(
                $actor,
                'OFFICER_ACTING_ASSIGNMENT_REVOKED',
                "Revoked {$locked->officerRole?->role_name} Acting assignment for {$locked->actingOfficer?->name}.",
                $locked,
                $ipAddress
            );

            if ($locked->actingOfficer) {
                $this->notify($locked->actingOfficer, 'OFFICER_ACTING_REVOKED',
                    'OFFICER_ACTING_REVOKED_FOR_ACTING',
                    [
                        'role' => (string) $locked->officerRole?->role_name,
                        'department' => (string) $locked->department?->department_name,
                    ],
                    $locked);
            }
            if ($locked->originalOfficer) {
                $this->notify($locked->originalOfficer, 'OFFICER_ACTING_REVOKED',
                    'OFFICER_ACTING_REVOKED_FOR_PRIMARY',
                    [
                        'role' => (string) $locked->officerRole?->role_name,
                        'department' => (string) $locked->department?->department_name,
                    ],
                    $locked);
            }

            return $locked;
        });
    }

    private function assertNoConflict(int $departmentId, int $roleId, int $statusId, Carbon $start, Carbon $end): void
    {
        foreach ($this->assignmentRepository->lockAssignments($departmentId, $roleId, $statusId) as $existing) {
            if (
                $existing->effective_start_at === null
                || $existing->effective_end_at === null
            ) {
                throw ValidationException::withMessages([
                    'effective_start_at' => 'An existing Acting assignment has an ambiguous effective period.',
                ]);
            }
            if (! $existing->effective_end_at->gt(Carbon::now())) {
                continue;
            }
            if (
                $existing->effective_start_at->lt($end)
                && $existing->effective_end_at->gt($start)
            ) {
                throw ValidationException::withMessages([
                    'effective_start_at' => 'This period overlaps an existing Acting assignment for this Officer responsibility.',
                ]);
            }
        }
    }

    private function ensureDepartmentManagerAuthority(User $actor, int $departmentId, string $permission): void
    {
        abort_unless(
            $actor->hasSelectedRole('Department Manager')
                && $this->hasActiveAccount($actor)
                && $actor->hasPermission($permission),
            403
        );

        $activeStatusId = $this->lookupValueId('MANAGER_ASSIGNMENT_STATUS', 'ACTIVE');
        $now = Carbon::now();
        $managerRole = Role::query()->where('role_name', 'Department Manager')->where('is_active', true)->first();
        if (! $managerRole) {
            abort(403);
        }

        $authority = DepartmentManagerAssignment::query()
            ->where('department_id', $departmentId)
            ->where('status_id', $activeStatusId)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('effective_start_at')->orWhere('effective_start_at', '<=', $now);
            })
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('effective_end_at')->orWhere('effective_end_at', '>', $now);
            })
            ->get();

        $authorizedUserIds = $authority
            ->filter(fn (DepartmentManagerAssignment $assignment): bool =>
                in_array($assignment->assignment_type, ['PRIMARY', 'ACTING'], true)
            )
            ->pluck('user_id');

        abort_unless($authorizedUserIds->contains((int) $actor->id), 403);
    }

    private function assertEligibleOfficer(int $userId, int $departmentId, Role $officerRole, string $field): void
    {
        $eligible = User::query()
            ->whereKey($userId)
            ->where('department_id', $departmentId)
            ->whereHas('accountStatus', function (Builder $statusQuery): void {
                $statusQuery->where('value_code', 'ACTIVE')
                    ->where('is_active', true)
                    ->whereHas('category', fn (Builder $category) => $category
                        ->where('category_code', 'ACCOUNT_STATUS')
                        ->where('is_active', true));
            })
            ->whereHas('roles', fn (Builder $roleQuery) => $roleQuery
                ->where('roles.id', $officerRole->id)
                ->where('roles.is_active', true))
            ->exists();
        if (! $eligible) {
            throw ValidationException::withMessages([
                $field => "Choose an active {$officerRole->role_name} from the selected department.",
            ]);
        }
    }

    private function writeResponsibilityAuditLog(
        User $actor,
        OfficerResponsibility $responsibility,
        ?int $previousPrimaryId,
        array $backupIds,
        string $ipAddress
    ): void {
        $previousPrimary = $previousPrimaryId
            ? User::query()->find($previousPrimaryId)
            : null;
        $backupNames = User::query()->whereKey($backupIds)->orderBy('name')->pluck('name')->implode(', ');
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'OFFICER_RESPONSIBILITY_UPDATED',
            'module' => 'OFFICER_ACTING_ASSIGNMENTS',
            'description' => sprintf(
                'Updated %s in %s: Primary %s -> %s; Backup Officers: %s.',
                $responsibility->officerRole?->role_name,
                $responsibility->department?->department_name,
                $previousPrimary?->name ?? 'unconfigured',
                $responsibility->primaryOfficer?->name,
                $backupNames !== '' ? $backupNames : 'none'
            ),
            'target_type' => OfficerResponsibility::class,
            'target_id' => $responsibility->id,
            'ip_address' => $ipAddress,
        ]);
    }

    private function recordHistory(OfficerActingAssignment $assignment, string $eventType, User $actor): void
    {
        $this->assignmentRepository->createHistory([
            'officer_acting_assignment_id' => $assignment->id,
            'event_type' => $eventType,
            'department_id' => $assignment->department_id,
            'officer_role_id' => $assignment->officer_role_id,
            'original_officer_id' => $assignment->original_officer_id,
            'acting_officer_id' => $assignment->acting_officer_id,
            'performed_by' => $actor->id,
            'status_id' => $assignment->status_id,
            'effective_start_at' => $assignment->effective_start_at,
            'effective_end_at' => $assignment->effective_end_at,
            'reason' => $eventType === 'REVOKED'
                ? $assignment->revocation_reason
                : $assignment->reason,
            'created_at' => now(),
        ]);
    }

    private function writeAuditLog(User $actor, string $action, string $description, OfficerActingAssignment $assignment, string $ipAddress): void
    {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'OFFICER_ACTING_ASSIGNMENTS',
            'description' => $description,
            'target_type' => OfficerActingAssignment::class,
            'target_id' => $assignment->id,
            'ip_address' => $ipAddress,
        ]);
    }

    private function notify(
        User $recipient,
        string $typeCode,
        string $messageCode,
        array $parameters,
        OfficerActingAssignment $assignment
    ): void
    {
        $this->notificationService->createForUserWithSystemMessage(
            $recipient,
            $typeCode,
            $messageCode,
            $parameters,
            OfficerActingAssignment::class,
            $assignment->id
        );
    }

    private function isOfficerRole(string $roleName): bool
    {
        return in_array($roleName, ['HR Officer', 'Finance Officer', 'IT Officer'], true);
    }

    private function assertNotLegacyHrMutation(Role $role): void
    {
        if ($role->role_name === 'HR Officer') {
            throw ValidationException::withMessages([
                'officer_role_id' => 'HR Officer assignments are managed through Dynamic Work Allocations.',
            ]);
        }
    }

    private function hasActiveAccount(User $user): bool
    {
        return $user->accountStatus?->value_code === 'ACTIVE'
            && $user->accountStatus?->is_active
            && $user->accountStatus?->category?->category_code === 'ACCOUNT_STATUS'
            && $user->accountStatus?->category?->is_active;
    }

    private function parseDateTime(mixed $value, string $field): Carbon
    {
        $raw = (string) $value;
        try {
            $date = Carbon::createFromFormat('Y-m-d\TH:i', $raw);
        } catch (\Throwable) {
            $date = false;
        }
        if (! $date || $date->format('Y-m-d\TH:i') !== $raw) {
            throw ValidationException::withMessages([
                $field => 'Use a valid effective date/time value.',
            ]);
        }
        return $date;
    }

    private function lookupValueId(string $categoryCode, string $valueCode): int
    {
        $category = LookupCategory::query()->where('category_code', $categoryCode)->first();
        $value = $category?->values()
            ->where('value_code', $valueCode)
            ->where('is_active', true)
            ->first();
        if (! $value) {
            throw new RuntimeException("Required {$categoryCode} lookup value {$valueCode} was not found.");
        }
        return (int) $value->id;
    }
}
