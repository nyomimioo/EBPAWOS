<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\LookupValue;
use App\Models\OfficerActingWorkAllocation;
use App\Models\OfficerResponsibilityDefinition;
use App\Models\OfficerWorkAllocation;
use App\Models\OfficerWorkAllocationHistory;
use App\Models\OfficerWorkAllocationScope;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfficerWorkAllocationService
{
    private const REGISTRATION_RESPONSIBILITY_CODES = [
        'EMPLOYEE_REGISTRATION',
        'EMPLOYEE_REGISTRATION_REVIEW',
    ];

    public function __construct(
        private readonly WorkflowStepAssigneeEligibility $managerEligibility
    ) {}

    public function authorizedManagerDepartmentIdsFor(User $actor): array
    {
        abort_unless(
            $actor->hasSelectedRole('Department Manager')
                && $actor->hasPermission('officer-acting-assignments.manage'),
            403
        );

        $role = Role::query()
            ->where('role_name', 'Department Manager')
            ->where('is_active', true)
            ->first();

        abort_unless($role !== null, 403);

        $departmentIds = $this->managerEligibility->authorizedDepartmentIdsFor(
            $actor,
            $role
        );

        abort_unless($departmentIds !== [], 403);

        return $departmentIds;
    }

    public function saveResponsibility(array $data, User $actor, string $ipAddress): OfficerResponsibilityDefinition
    {
        $this->authorizeSystemAdministrator($actor);

        return DB::transaction(function () use ($data, $actor, $ipAddress): OfficerResponsibilityDefinition {
            $role = Role::query()
                ->where('is_active', true)
                ->whereIn('role_name', ['HR Officer', 'Finance Officer', 'IT Officer'])
                ->findOrFail((int) $data['officer_role_id']);
            $code = strtoupper(trim((string) $data['code']));
            $responsibility = isset($data['id'])
                ? OfficerResponsibilityDefinition::query()->lockForUpdate()->findOrFail((int) $data['id'])
                : new OfficerResponsibilityDefinition;
            if (
                in_array($code, self::REGISTRATION_RESPONSIBILITY_CODES, true)
                || ($responsibility->exists
                    && in_array($responsibility->code, self::REGISTRATION_RESPONSIBILITY_CODES, true))
            ) {
                throw ValidationException::withMessages([
                    'code' => 'Employee Registration authority is managed separately and cannot be configured as a Request Type responsibility.',
                ]);
            }
            $previous = $responsibility->exists
                ? [
                    'code' => $responsibility->code,
                    'name' => $responsibility->name,
                    'officer_role_id' => (int) $responsibility->officer_role_id,
                    'request_type_ids' => $responsibility->requestTypes()
                        ->pluck('request_types.id')
                        ->map(static fn ($id): int => (int) $id)
                        ->all(),
                    'is_active' => (bool) $responsibility->is_active,
                ]
                : null;

            $responsibility->fill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'officer_role_id' => $role->id,
                'description' => trim((string) ($data['description'] ?? '')) ?: null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by' => $responsibility->exists ? $responsibility->created_by : $actor->id,
                'updated_by' => $actor->id,
            ]);
            $responsibility->save();

            $requestTypeIds = collect($data['request_type_ids'] ?? [])
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values();

            $activeRequestTypeIds = RequestType::query()
                ->whereIn('id', $requestTypeIds)
                ->where('is_active', true)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id);
            if ($requestTypeIds->isEmpty() || $activeRequestTypeIds->count() !== $requestTypeIds->count()) {
                throw ValidationException::withMessages([
                    'request_type_ids' => 'Select only active Request Types.',
                ]);
            }
            if ($previous !== null) {
                $hasDependentConfiguration = OfficerWorkAllocation::query()
                    ->where('responsibility_id', $responsibility->id)
                    ->exists()
                    || WorkflowStep::query()
                        ->where('officer_responsibility_id', $responsibility->id)
                        ->exists();
                if (
                    $hasDependentConfiguration
                    && (int) $previous['officer_role_id'] !== (int) $role->id
                ) {
                    throw ValidationException::withMessages([
                        'officer_role_id' => 'The Officer Role cannot change while allocations or workflow steps use this responsibility.',
                    ]);
                }

                $removedRequestTypeIds = array_diff(
                    $previous['request_type_ids'],
                    $requestTypeIds->all()
                );
                if (
                    $removedRequestTypeIds !== []
                    && (
                        OfficerWorkAllocationScope::query()
                            ->whereIn('allocation_id', OfficerWorkAllocation::query()
                                ->select('id')
                                ->where('responsibility_id', $responsibility->id))
                            ->whereIn('request_type_id', $removedRequestTypeIds)
                            ->exists()
                        || WorkflowStep::query()
                            ->where('officer_responsibility_id', $responsibility->id)
                            ->exists()
                    )
                ) {
                    throw ValidationException::withMessages([
                        'request_type_ids' => 'A Request Type used by an allocation or workflow step cannot be removed from this responsibility.',
                    ]);
                }
            }

            $responsibility->requestTypes()->sync($requestTypeIds->all());
            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'OFFICER_RESPONSIBILITY_SAVED',
                'module' => 'OFFICER_WORK_ALLOCATION',
                'description' => 'Saved officer responsibility. Before: '.json_encode($previous, JSON_THROW_ON_ERROR)
                    .'; after: '.json_encode([
                        'code' => $responsibility->code,
                        'name' => $responsibility->name,
                        'officer_role_id' => (int) $role->id,
                        'request_type_ids' => $requestTypeIds->all(),
                        'is_active' => (bool) $responsibility->is_active,
                    ], JSON_THROW_ON_ERROR).'.',
                'target_type' => OfficerResponsibilityDefinition::class,
                'target_id' => $responsibility->id,
                'ip_address' => $ipAddress,
            ]);

            return $responsibility->load(['officerRole', 'requestTypes']);
        });
    }

    public function createAllocation(array $data, User $actor, string $ipAddress): OfficerWorkAllocation
    {
        $scopeDepartmentIds = collect($data['scopes'] ?? [])
            ->pluck('department_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
        $this->authorizeAllocationMutation(
            $actor,
            [(int) $data['responsibility_id']],
            $scopeDepartmentIds
        );

        return DB::transaction(function () use ($data, $actor, $ipAddress): OfficerWorkAllocation {
            $responsibility = OfficerResponsibilityDefinition::query()
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail((int) $data['responsibility_id']);

            $officer = User::query()
                ->with(['accountStatus.category', 'roles'])
                ->lockForUpdate()
                ->findOrFail((int) $data['officer_user_id']);

            if (
                ! $officer->accountStatus
                || $officer->accountStatus->value_code !== 'ACTIVE'
                || ! $officer->accountStatus->is_active
                || $officer->accountStatus->category?->category_code !== 'ACCOUNT_STATUS'
                || ! $officer->accountStatus->category?->is_active
                || ! $officer->roles()
                    ->where('roles.id', $responsibility->officer_role_id)
                    ->where('roles.is_active', true)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'officer_user_id' => 'Choose an active user with the responsibility officer role.',
                ]);
            }

            $designation = strtoupper((string) $data['designation']);
            if (! in_array($designation, ['PRIMARY', 'BACKUP'], true)) {
                throw ValidationException::withMessages([
                    'designation' => 'Choose Primary or Backup.',
                ]);
            }

            $start = Carbon::parse((string) $data['effective_start_at']);
            $end = isset($data['effective_end_at']) && trim((string) $data['effective_end_at']) !== ''
                ? Carbon::parse((string) $data['effective_end_at'])
                : null;
            if ($end && ! $end->gt($start)) {
                throw ValidationException::withMessages([
                    'effective_end_at' => 'Effective end must be after effective start.',
                ]);
            }

            $scopeTuples = collect($data['scopes'] ?? [])
                ->map(fn (array $scope): array => [
                    'department_id' => (int) ($scope['department_id'] ?? 0),
                    'request_type_id' => (int) ($scope['request_type_id'] ?? 0),
                ])
                ->unique(fn (array $scope): string => $scope['department_id'].':'.$scope['request_type_id'])
                ->values();
            if ($scopeTuples->isEmpty()) {
                throw ValidationException::withMessages([
                    'scopes' => 'Select at least one Department and Request Type pair.',
                ]);
            }
            $this->authorizeAllocationMutation(
                $actor,
                [(int) $responsibility->id],
                $scopeTuples->pluck('department_id')->all()
            );

            foreach ($scopeTuples as $scope) {
                $departmentIsActive = Department::query()
                    ->whereKey($scope['department_id'])
                    ->where('is_active', true)
                    ->exists();
                $requestTypeIsCompatible = $responsibility->requestTypes()
                    ->whereKey($scope['request_type_id'])
                    ->where('request_types.is_active', true)
                    ->exists();
                if (! $departmentIsActive || ! $requestTypeIsCompatible) {
                    throw ValidationException::withMessages([
                        'scopes' => 'Each selected scope must use an active Department and a compatible active Request Type.',
                    ]);
                }
            }

            $activeStatusId = $this->activeManagerAssignmentStatusId();
            $allocation = OfficerWorkAllocation::query()->create([
                'responsibility_id' => $responsibility->id,
                'officer_role_id' => $responsibility->officer_role_id,
                'officer_user_id' => $officer->id,
                'designation' => $designation,
                'status_id' => $activeStatusId,
                'effective_start_at' => $start,
                'effective_end_at' => $end,
                'assigned_by' => $actor->id,
                'reason' => trim((string) ($data['reason'] ?? '')) ?: null,
            ]);

            foreach ($scopeTuples as $scope) {
                OfficerWorkAllocationScope::query()->create([
                    'allocation_id' => $allocation->id,
                    'department_id' => $scope['department_id'],
                    'request_type_id' => $scope['request_type_id'],
                ]);

                if ($designation === 'PRIMARY') {
                    $this->assertNoPrimaryOverlap(
                        $allocation,
                        $scope['department_id'],
                        $scope['request_type_id']
                    );
                }
            }

            $this->recordAllocationHistory($allocation, 'CREATED', $actor);
            $this->recordAllocationHistory($allocation, 'ACTIVATED', $actor);
            $this->audit($actor, 'OFFICER_WORK_ALLOCATION_CREATED', $allocation, $ipAddress);

            return $allocation->load(['responsibility', 'officerRole', 'officer', 'scopes']);
        });
    }

    public function replaceAllocation(
        OfficerWorkAllocation $allocation,
        array $data,
        User $actor,
        string $ipAddress
    ): OfficerWorkAllocation {
        return DB::transaction(function () use (
            $allocation,
            $data,
            $actor,
            $ipAddress
        ): OfficerWorkAllocation {
            $original = OfficerWorkAllocation::query()->findOrFail($allocation->id);
            $responsibilityIds = collect([
                (int) $original->responsibility_id,
                (int) $data['responsibility_id'],
            ])->unique()->sort()->values();

            foreach ($responsibilityIds as $responsibilityId) {
                OfficerResponsibilityDefinition::query()
                    ->lockForUpdate()
                    ->findOrFail($responsibilityId);
            }

            $locked = OfficerWorkAllocation::query()
                ->lockForUpdate()
                ->findOrFail($allocation->id);
            if ($locked->revoked_at !== null) {
                throw ValidationException::withMessages([
                    'allocation_id' => 'A revoked allocation cannot be replaced.',
                ]);
            }
            $this->authorizeAllocationMutation(
                $actor,
                $responsibilityIds->all(),
                [
                    ...$locked->scopes()->pluck('department_id')->map(
                        static fn ($id): int => (int) $id
                    )->all(),
                    ...collect($data['scopes'] ?? [])
                        ->pluck('department_id')
                        ->map(static fn ($id): int => (int) $id)
                        ->all(),
                ]
            );

            $now = Carbon::now();
            $locked->update([
                'status_id' => $this->inactiveManagerAssignmentStatusId(),
                'revoked_at' => $now,
                'revoked_by' => $actor->id,
                'effective_end_at' => $now,
                'revocation_reason' => 'Replaced by allocation '.$locked->id.'.',
            ]);
            $this->recordAllocationHistory($locked, 'REPLACED', $actor);
            $this->audit($actor, 'OFFICER_WORK_ALLOCATION_REPLACED', $locked, $ipAddress);
            $this->revokeActingsForAllocation(
                $locked,
                'Allocation replaced.',
                $actor,
                $ipAddress
            );

            return $this->createAllocation($data, $actor, $ipAddress);
        });
    }

    public function revokeAllocation(OfficerWorkAllocation $allocation, string $reason, User $actor, string $ipAddress): OfficerWorkAllocation
    {
        return DB::transaction(function () use ($allocation, $reason, $actor, $ipAddress): OfficerWorkAllocation {
            $candidate = OfficerWorkAllocation::query()->findOrFail($allocation->id);
            OfficerResponsibilityDefinition::query()
                ->lockForUpdate()
                ->findOrFail($candidate->responsibility_id);
            $locked = OfficerWorkAllocation::query()->lockForUpdate()->findOrFail($allocation->id);
            $this->authorizeAllocationMutation(
                $actor,
                [(int) $locked->responsibility_id],
                $locked->scopes()->pluck('department_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all()
            );
            $inactiveStatusId = $this->inactiveManagerAssignmentStatusId();
            $now = Carbon::now();
            $locked->update([
                'status_id' => $inactiveStatusId,
                'revoked_at' => $now,
                'revoked_by' => $actor->id,
                'revocation_reason' => trim($reason),
            ]);
            $this->revokeActingsForAllocation($locked, trim($reason), $actor, $ipAddress);
            $this->recordAllocationHistory($locked, 'REVOKED', $actor);
            $this->audit($actor, 'OFFICER_WORK_ALLOCATION_REVOKED', $locked, $ipAddress);

            return $locked;
        });
    }

    public function revokeActingAllocation(
        OfficerActingWorkAllocation $acting,
        string $reason,
        User $actor,
        string $ipAddress
    ): OfficerActingWorkAllocation {
        return DB::transaction(function () use ($acting, $reason, $actor, $ipAddress): OfficerActingWorkAllocation {
            $candidate = OfficerActingWorkAllocation::query()->findOrFail($acting->id);
            $primaryCandidate = OfficerWorkAllocation::query()
                ->findOrFail($candidate->primary_allocation_id);
            OfficerResponsibilityDefinition::query()
                ->lockForUpdate()
                ->findOrFail($primaryCandidate->responsibility_id);
            $locked = OfficerActingWorkAllocation::query()
                ->lockForUpdate()
                ->findOrFail($acting->id);
            $scope = OfficerWorkAllocationScope::query()
                ->findOrFail($locked->acting_scope_id);
            $this->authorizeAllocationMutation(
                $actor,
                [(int) $primaryCandidate->responsibility_id],
                [(int) $scope->department_id]
            );
            $inactiveStatusId = $this->inactiveManagerAssignmentStatusId();
            $now = Carbon::now();
            $locked->update([
                'status_id' => $inactiveStatusId,
                'revoked_at' => $now,
                'revoked_by' => $actor->id,
                'effective_end_at' => $now,
                'revocation_reason' => trim($reason),
            ]);
            $this->audit(
                $actor,
                'OFFICER_ACTING_WORK_ALLOCATION_REVOKED',
                $locked,
                $ipAddress
            );

            return $locked;
        });
    }

    public function createActingAllocation(array $data, User $actor, string $ipAddress): OfficerActingWorkAllocation
    {
        return DB::transaction(function () use ($data, $actor, $ipAddress): OfficerActingWorkAllocation {
            $primaryCandidate = OfficerWorkAllocation::query()
                ->findOrFail((int) $data['primary_allocation_id']);
            OfficerResponsibilityDefinition::query()
                ->lockForUpdate()
                ->findOrFail($primaryCandidate->responsibility_id);
            $primary = OfficerWorkAllocation::query()
                ->with('officer.accountStatus.category')
                ->lockForUpdate()
                ->findOrFail((int) $data['primary_allocation_id']);
            $backup = OfficerWorkAllocation::query()
                ->with('officer.accountStatus.category')
                ->lockForUpdate()
                ->findOrFail((int) $data['backup_allocation_id']);
            $scope = OfficerWorkAllocationScope::query()
                ->lockForUpdate()
                ->findOrFail((int) $data['acting_scope_id']);
            $activeStatusId = $this->activeManagerAssignmentStatusId();
            $this->authorizeAllocationMutation(
                $actor,
                [(int) $primary->responsibility_id],
                [(int) $scope->department_id]
            );

            if (
                $primary->designation !== 'PRIMARY'
                || $backup->designation !== 'BACKUP'
                || (int) $primary->responsibility_id !== (int) $backup->responsibility_id
                || (int) $primary->officer_role_id !== (int) $backup->officer_role_id
                || (int) $primary->officer_user_id === (int) $backup->officer_user_id
                || ! $primary->responsibility?->is_active
                || (int) $scope->allocation_id !== (int) $primary->id
                || ! $primary->scopes()->whereKey($scope->id)->exists()
                || ! $backup->scopes()
                    ->where('department_id', $scope->department_id)
                    ->where('request_type_id', $scope->request_type_id)
                    ->exists()
                || (int) $primary->status_id !== $activeStatusId
                || (int) $backup->status_id !== $activeStatusId
                || $primary->revoked_at !== null
                || $backup->revoked_at !== null
                || ! $this->isActiveAllocationOfficer($primary)
                || ! $this->isActiveAllocationOfficer($backup)
                || ! $primary->responsibility
                || ! $primary->responsibility
                    ->requestTypes()
                    ->whereKey($scope->request_type_id)
                    ->where('request_types.is_active', true)
                    ->exists()
                || ! Department::query()
                    ->whereKey($scope->department_id)
                    ->where('is_active', true)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'acting_scope_id' => 'Choose an active Primary and Backup with the same responsibility, role, and exact Department / Request Type scope.',
                ]);
            }

            $start = Carbon::parse((string) $data['effective_start_at']);
            $end = Carbon::parse((string) $data['effective_end_at']);
            if (! $end->gt($start)) {
                throw ValidationException::withMessages([
                    'effective_end_at' => 'Effective end must be after effective start.',
                ]);
            }

            foreach ([$primary, $backup] as $allocation) {
                if (
                    Carbon::parse($allocation->effective_start_at)->gt($start)
                    || (
                        $allocation->effective_end_at !== null
                        && Carbon::parse($allocation->effective_end_at)->lt($end)
                    )
                ) {
                    throw ValidationException::withMessages([
                        'effective_start_at' => 'The Acting period must be within both Primary and Backup allocation periods.',
                    ]);
                }
            }

            $overlap = OfficerActingWorkAllocation::query()
                ->where('status_id', $activeStatusId)
                ->where('effective_start_at', '<', $end)
                ->where('effective_end_at', '>', $start)
                ->whereHas('primaryAllocation', fn ($query) => $query
                    ->where('responsibility_id', $primary->responsibility_id))
                ->whereHas('actingScope', fn ($query) => $query
                    ->where('department_id', $scope->department_id)
                    ->where('request_type_id', $scope->request_type_id))
                ->lockForUpdate()
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages([
                    'effective_start_at' => 'This period overlaps an existing Acting assignment for this exact scope.',
                ]);
            }

            $acting = OfficerActingWorkAllocation::query()->create([
                'primary_allocation_id' => $primary->id,
                'backup_allocation_id' => $backup->id,
                'acting_scope_id' => $scope->id,
                'status_id' => $activeStatusId,
                'effective_start_at' => $start,
                'effective_end_at' => $end,
                'reason' => trim((string) $data['reason']),
                'assigned_by' => $actor->id,
                'activated_at' => Carbon::now(),
            ]);

            $this->audit($actor, 'OFFICER_ACTING_WORK_ALLOCATION_CREATED', $acting, $ipAddress);

            return $acting;
        });
    }

    private function assertNoPrimaryOverlap(
        OfficerWorkAllocation $allocation,
        int $departmentId,
        int $requestTypeId
    ): void {
        $activeStatusId = $this->activeManagerAssignmentStatusId();
        $now = Carbon::now();
        $conflict = OfficerWorkAllocation::query()
            ->whereKeyNot($allocation->id)
            ->where('designation', 'PRIMARY')
            ->where('status_id', $activeStatusId)
            ->where('responsibility_id', $allocation->responsibility_id)
            ->where('effective_start_at', '<', $allocation->effective_end_at ?? $now->copy()->addCentury())
            ->where(function ($query) use ($allocation): void {
                $query->whereNull('effective_end_at')
                    ->orWhere('effective_end_at', '>', $allocation->effective_start_at);
            })
            ->whereHas('scopes', fn ($scope) => $scope
                ->where('department_id', $departmentId)
                ->where('request_type_id', $requestTypeId))
            ->lockForUpdate()
            ->exists();
        if ($conflict) {
            throw ValidationException::withMessages([
                'scope' => 'A Primary Officer already overlaps this department and Request Type scope.',
            ]);
        }
    }

    private function recordAllocationHistory(
        OfficerWorkAllocation $allocation,
        string $eventType,
        User $actor
    ): void {
        OfficerWorkAllocationHistory::query()->create([
            'allocation_id' => $allocation->id,
            'event_type' => $eventType,
            'responsibility_id' => $allocation->responsibility_id,
            'officer_role_id' => $allocation->officer_role_id,
            'officer_user_id' => $allocation->officer_user_id,
            'designation' => $allocation->designation,
            'status_id' => $allocation->status_id,
            'effective_start_at' => $allocation->effective_start_at,
            'effective_end_at' => $allocation->effective_end_at,
            'performed_by' => $actor->id,
            'scope_snapshot' => $allocation->scopes()->get()->map(fn ($scope) => [
                'department_id' => $scope->department_id,
                'request_type_id' => $scope->request_type_id,
            ])->all(),
            'reason' => $eventType === 'REVOKED'
                ? $allocation->revocation_reason
                : $allocation->reason,
            'created_at' => now(),
        ]);
    }

    private function revokeActingsForAllocation(
        OfficerWorkAllocation $allocation,
        string $reason,
        User $actor,
        string $ipAddress
    ): void {
        $now = Carbon::now();
        $inactiveStatusId = $this->inactiveManagerAssignmentStatusId();
        $activeStatusId = $this->activeManagerAssignmentStatusId();

        OfficerActingWorkAllocation::query()
            ->where(function ($query) use ($allocation): void {
                $query->where('primary_allocation_id', $allocation->id)
                    ->orWhere('backup_allocation_id', $allocation->id);
            })
            ->where('status_id', $activeStatusId)
            ->where('effective_end_at', '>', $now)
            ->whereNull('revoked_at')
            ->lockForUpdate()
            ->get()
            ->each(function (OfficerActingWorkAllocation $acting) use (
                $actor,
                $inactiveStatusId,
                $ipAddress,
                $now,
                $reason
            ): void {
                $acting->update([
                    'status_id' => $inactiveStatusId,
                    'revoked_at' => $now,
                    'revoked_by' => $actor->id,
                    'revocation_reason' => $reason,
                ]);
                $this->audit(
                    $actor,
                    'OFFICER_ACTING_WORK_ALLOCATION_REVOKED',
                    $acting,
                    $ipAddress
                );
            });
    }

    private function audit(User $actor, string $action, Model $target, string $ipAddress): void
    {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'OFFICER_WORK_ALLOCATION',
            'description' => "{$action} performed.",
            'target_type' => $target::class,
            'target_id' => $target->id,
            'ip_address' => $ipAddress,
        ]);
    }

    private function isActiveAllocationOfficer(OfficerWorkAllocation $allocation): bool
    {
        $officer = $allocation->officer;

        return $officer !== null
            && $officer->accountStatus?->value_code === 'ACTIVE'
            && $officer->accountStatus?->is_active
            && $officer->accountStatus?->category?->category_code === 'ACCOUNT_STATUS'
            && $officer->accountStatus?->category?->is_active
            && $officer->roles()
                ->where('roles.id', $allocation->officer_role_id)
                ->where('roles.is_active', true)
                ->exists();
    }

    private function authorizeAllocationMutation(
        User $actor,
        array $responsibilityIds,
        array $departmentIds
    ): void {
        $responsibilityIds = array_values(array_unique(array_map(
            'intval',
            $responsibilityIds
        )));
        $responsibilities = OfficerResponsibilityDefinition::query()
            ->with('officerRole')
            ->whereIn('id', $responsibilityIds)
            ->get();
        abort_unless($responsibilities->count() === count($responsibilityIds), 403);
        abort_unless(
            $responsibilities->every(fn (OfficerResponsibilityDefinition $responsibility): bool => ! in_array(
                $responsibility->code,
                self::REGISTRATION_RESPONSIBILITY_CODES,
                true
            )),
            403
        );

        $roleNames = $responsibilities
            ->pluck('officerRole.role_name')
            ->filter()
            ->unique()
            ->values();
        abort_unless($roleNames->count() === 1, 403);

        $requestedDepartmentIds = array_values(array_unique(array_map(
            'intval',
            $departmentIds
        )));
        $isDepartmentManager = $actor->hasSelectedRole('Department Manager')
            && $actor->hasPermission('officer-acting-assignments.manage');

        if ($isDepartmentManager) {
            $authorizedDepartmentIds = $this->authorizedManagerDepartmentIdsFor($actor);

            abort_unless(
                $requestedDepartmentIds !== []
                    && array_diff($requestedDepartmentIds, $authorizedDepartmentIds) === [],
                403
            );

            $departmentRoleIds = Department::query()
                ->whereIn('id', $requestedDepartmentIds)
                ->pluck('officer_role_id', 'id');
            abort_unless(
                $departmentRoleIds->count() === count($requestedDepartmentIds)
                    && $departmentRoleIds->every(
                        fn ($roleId): bool => (int) $roleId === (int) $responsibilities->first()->officer_role_id
                    ),
                403
            );

            return;
        }

        $this->authorizeSystemAdministrator($actor);
        abort_unless(
            in_array($roleNames->first(), ['Finance Officer', 'IT Officer'], true),
            403
        );
    }

    private function authorizeSystemAdministrator(User $actor): void
    {
        abort_unless(
            $actor->hasSelectedRole('System Administrator')
                && $actor->hasPermission('officer-work-allocations.manage-non-hr'),
            403
        );
    }

    private function activeManagerAssignmentStatusId(): int
    {
        return $this->lookupStatusId('ACTIVE');
    }

    private function inactiveManagerAssignmentStatusId(): int
    {
        return $this->lookupStatusId('INACTIVE');
    }

    private function lookupStatusId(string $code): int
    {
        $id = LookupValue::query()
            ->where('value_code', $code)
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query
                ->where('category_code', 'MANAGER_ASSIGNMENT_STATUS')
                ->where('is_active', true))
            ->value('id');
        if (! $id) {
            throw new \RuntimeException("Required MANAGER_ASSIGNMENT_STATUS {$code} lookup value was not found.");
        }

        return (int) $id;
    }
}
