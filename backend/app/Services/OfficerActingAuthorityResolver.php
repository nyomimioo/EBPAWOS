<?php

namespace App\Services;

use App\Models\Department;
use App\Models\LookupValue;
use App\Models\OfficerActingAssignment;
use App\Models\OfficerActingWorkAllocation;
use App\Models\OfficerResponsibility;
use App\Models\OfficerResponsibilityDefinition;
use App\Models\OfficerWorkAllocation;
use App\Models\OfficerWorkAllocationScope;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OfficerActingAuthorityResolver
{
    public function __construct(
        private readonly WorkflowStepAssigneeEligibility $managerEligibility
    ) {}

    public function resolve(
        Department $department,
        Role $officerRole,
        User $requester,
        bool $lockForUpdate = true,
        ?OfficerResponsibilityDefinition $responsibility = null,
        ?RequestType $requestType = null
    ): User {
        return $this->resolveWithProvenance(
            $department,
            $officerRole,
            $requester,
            $lockForUpdate,
            $responsibility,
            $requestType
        )->user;
    }

    public function resolveWithProvenance(
        Department $department,
        Role $officerRole,
        User $requester,
        bool $lockForUpdate = true,
        ?OfficerResponsibilityDefinition $responsibility = null,
        ?RequestType $requestType = null
    ): OfficerAssigneeProvenance {
        if ($responsibility !== null) {
            if (! $requestType) {
                throw ValidationException::withMessages([
                    'workflow' => 'The workflow step responsibility is missing its Request Type scope.',
                ]);
            }

            return $this->resolveDynamicAllocation(
                $department,
                $officerRole,
                $requester,
                $responsibility,
                $requestType,
                $lockForUpdate
            );
        }

        if (! $this->isOfficerRole($officerRole)) {
            throw ValidationException::withMessages([
                'workflow' => 'The workflow role is not a supported Officer responsibility.',
            ]);
        }
        if (
            (int) $department->id !== (int) $requester->department_id
            || ! $department->is_active
        ) {
            throw ValidationException::withMessages([
                'workflow' => 'Officer authority must remain within the requester department.',
            ]);
        }

        $responsibilities = OfficerResponsibility::query()
            ->where('department_id', $department->id)
            ->where('officer_role_id', $officerRole->id)
            ->with('primaryOfficer.accountStatus.category')
            ->get();
        if ($responsibilities->count() !== 1) {
            throw ValidationException::withMessages([
                'workflow' => "No unique Primary {$officerRole->role_name} responsibility is configured for this department.",
            ]);
        }

        $responsibility = $responsibilities->first();
        $primary = $responsibility->primaryOfficer;
        if (! $this->isEligibleOfficer($primary, $department, $officerRole)) {
            throw ValidationException::withMessages([
                'workflow' => "The configured Primary {$officerRole->role_name} is no longer an active eligible member of this department.",
            ]);
        }

        $assignments = $this->effectiveActingAssignmentsQuery(
            $officerRole,
            [$department->id],
            $lockForUpdate
        )->get();

        if ($assignments->count() > 1) {
            throw ValidationException::withMessages([
                'workflow' => 'Multiple effective Acting Officer assignments are ambiguous.',
            ]);
        }

        $assignment = $assignments->first();
        if ($assignment && (int) $assignment->original_officer_id !== (int) $primary->id) {
            throw ValidationException::withMessages([
                'workflow' => 'The effective Acting assignment conflicts with the configured Primary Officer responsibility.',
            ]);
        }

        $authorized = $assignment?->actingOfficer ?? $primary;
        if (! $this->isEligibleOfficer($authorized, $department, $officerRole)) {
            throw ValidationException::withMessages([
                'workflow' => 'No active eligible Officer approver is available for this department.',
            ]);
        }
        if ((int) $authorized->id === (int) $requester->id) {
            throw ValidationException::withMessages([
                'workflow' => 'An Officer cannot approve their own request.',
            ]);
        }

        return new OfficerAssigneeProvenance(
            $authorized,
            basis: $assignment ? 'ACTING' : 'PRIMARY'
        );
    }

    private function resolveDynamicAllocation(
        Department $department,
        Role $officerRole,
        User $requester,
        OfficerResponsibilityDefinition $responsibility,
        RequestType $requestType,
        bool $lockForUpdate
    ): OfficerAssigneeProvenance {
        if (
            ! Schema::hasTable('officer_work_allocations')
            || ! Schema::hasTable('officer_work_allocation_scopes')
            || ! Schema::hasTable('officer_acting_work_allocations')
        ) {
            throw ValidationException::withMessages([
                'workflow' => 'Dynamic Officer Work Allocation is not available until its additive migration is installed.',
            ]);
        }

        if (
            ! $responsibility->is_active
            || (int) $responsibility->officer_role_id !== (int) $officerRole->id
            || ! $officerRole->is_active
            || ! $department->is_active
            || ! $requestType->is_active
            || (int) $requester->department_id !== (int) $department->id
        ) {
            throw ValidationException::withMessages([
                'workflow' => 'No valid Officer responsibility is configured for this workflow step.',
            ]);
        }

        if (! $responsibility->requestTypes()->whereKey($requestType->id)->exists()) {
            throw ValidationException::withMessages([
                'workflow' => 'The workflow responsibility does not cover this Request Type.',
            ]);
        }

        $allocationDepartment = $department;
        if (
            $officerRole->role_name === 'HR Officer'
            && $responsibility->code === 'HR_LEAVE'
        ) {
            $allocationDepartment = $this->activeHumanResourcesDepartment($officerRole);
            if (
                $requestType->type_name !== 'Leave Request'
                || ! $allocationDepartment
                || ! $this->isCrossDepartmentHrLeaveScope(
                    $officerRole,
                    $responsibility,
                    (int) $allocationDepartment->id,
                    (int) $requestType->id
                )
            ) {
                throw ValidationException::withMessages([
                    'workflow' => 'The HR Leave responsibility must use the active Human Resources department allocation for Leave Request.',
                ]);
            }
        }

        $activeStatusIds = LookupValue::query()
            ->where('value_code', 'ACTIVE')
            ->where('is_active', true)
            ->whereHas('category', fn ($category) => $category
                ->where('category_code', 'MANAGER_ASSIGNMENT_STATUS'))
            ->pluck('id');

        $now = Carbon::now();
        $primaryAllocations = OfficerWorkAllocation::query()
            ->where('responsibility_id', $responsibility->id)
            ->where('officer_role_id', $officerRole->id)
            ->where('designation', 'PRIMARY')
            ->whereNull('revoked_at')
            ->whereIn('status_id', $activeStatusIds)
            ->where('effective_start_at', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('effective_end_at')
                    ->orWhere('effective_end_at', '>', $now);
            })
            ->whereHas('scopes', fn ($scope) => $scope
                ->where('department_id', $allocationDepartment->id)
                ->where('request_type_id', $requestType->id))
            ->with(['officer.accountStatus.category', 'scopes'])
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->get();

        if ($primaryAllocations->count() !== 1) {
            throw ValidationException::withMessages([
                'workflow' => 'No unique active Primary Officer is configured for this department and Request Type.',
            ]);
        }

        $primary = $primaryAllocations->first();
        if (! $this->isEligibleDynamicOfficer($primary->officer, $officerRole)) {
            throw ValidationException::withMessages([
                'workflow' => 'The configured Primary Officer is no longer active or eligible.',
            ]);
        }
        if (
            $this->allocationScopeDepartmentIdForRequest(
                $primary,
                $officerRole,
                (int) $responsibility->id,
                (int) $department->id,
                (int) $requestType->id
            ) !== (int) $allocationDepartment->id
        ) {
            throw ValidationException::withMessages([
                'workflow' => 'The active Primary Officer assignment is not authorized for this Leave Request scope.',
            ]);
        }
        if ((int) $primary->officer_user_id === (int) $requester->id) {
            throw ValidationException::withMessages([
                'workflow' => 'An Officer cannot approve their own request.',
            ]);
        }

        $scope = $primary->scopes
            ->first(fn ($item) => (int) $item->department_id === (int) $allocationDepartment->id
                && (int) $item->request_type_id === (int) $requestType->id);
        if (! $scope) {
            throw ValidationException::withMessages([
                'workflow' => 'The Primary Officer assignment does not cover this exact scope.',
            ]);
        }

        $actingAllocations = OfficerActingWorkAllocation::query()
            ->where('acting_scope_id', $scope->id)
            ->whereIn('status_id', $activeStatusIds)
            ->where('effective_start_at', '<=', $now)
            ->where('effective_end_at', '>', $now)
            ->with(['backupAllocation.officer.accountStatus.category'])
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->get();

        if ($actingAllocations->count() > 1) {
            throw ValidationException::withMessages([
                'workflow' => 'Multiple effective Acting Officer assignments are ambiguous.',
            ]);
        }

        $acting = $actingAllocations->first();
        if ($acting) {
            $backup = $acting->backupAllocation;
            if (
                ! $backup
                || $backup->designation !== 'BACKUP'
                || (int) $acting->primary_allocation_id !== (int) $primary->id
                || (int) $backup->responsibility_id !== (int) $primary->responsibility_id
                || (int) $backup->officer_role_id !== (int) $officerRole->id
                || ! $activeStatusIds->contains(
                    fn ($statusId): bool => (int) $statusId === (int) $backup->status_id
                )
                || $backup->revoked_at !== null
                || Carbon::parse($backup->effective_start_at)->gt($now)
                || (
                    $backup->effective_end_at !== null
                    && Carbon::parse($backup->effective_end_at)->lte($now)
                )
                || ! $backup->scopes()
                    ->where('department_id', $allocationDepartment->id)
                    ->where('request_type_id', $requestType->id)
                    ->exists()
                || $this->allocationScopeDepartmentIdForRequest(
                    $backup,
                    $officerRole,
                    (int) $responsibility->id,
                    (int) $department->id,
                    (int) $requestType->id
                ) !== (int) $allocationDepartment->id
                || ! $this->isEligibleDynamicOfficer($backup->officer, $officerRole)
            ) {
                throw ValidationException::withMessages([
                    'workflow' => 'The Acting Officer assignment is not valid for this exact scope.',
                ]);
            }
            if ((int) $backup->officer_user_id === (int) $requester->id) {
                throw ValidationException::withMessages([
                    'workflow' => 'An Officer cannot approve their own request.',
                ]);
            }

            return new OfficerAssigneeProvenance(
                $backup->officer,
                (int) $primary->id,
                (int) $responsibility->id,
                (int) $acting->id,
                'ACTING'
            );
        }

        return new OfficerAssigneeProvenance(
            $primary->officer,
            (int) $primary->id,
            (int) $responsibility->id,
            null,
            'PRIMARY'
        );
    }

    public function allocationScopeDepartmentIdForRequest(
        OfficerWorkAllocation $allocation,
        Role $officerRole,
        int $responsibilityId,
        int $requestDepartmentId,
        int $requestTypeId,
        bool $requireCurrentEffectiveness = true
    ): ?int {
        $allocation->loadMissing([
            'responsibility.requestTypes',
            'officer.accountStatus.category',
            'scopes.department',
            'scopes.requestType',
        ]);
        $responsibility = $allocation->responsibility;
        $requestType = RequestType::query()
            ->whereKey($requestTypeId)
            ->where('is_active', true)
            ->first();
        $activeStatusIds = $requireCurrentEffectiveness
            ? $this->activeManagerAssignmentStatusIds()
            : collect();
        if (
            ! $responsibility
            || (int) $responsibility->id !== $responsibilityId
            || ! $responsibility->is_active
            || (int) $responsibility->officer_role_id !== (int) $officerRole->id
            || ! $officerRole->is_active
            || ! $requestType
            || ! $responsibility->requestTypes->contains(
                fn (RequestType $type): bool => (int) $type->id === $requestTypeId
                    && $type->is_active
            )
            || ! Department::query()
                ->whereKey($requestDepartmentId)
                ->where('is_active', true)
                ->exists()
            || (int) $allocation->officer_role_id !== (int) $officerRole->id
            || (
                $requireCurrentEffectiveness
                && (
                    $allocation->revoked_at !== null
                    || ! $activeStatusIds->contains(
                        fn ($statusId): bool => (int) $statusId === (int) $allocation->status_id
                    )
                    || ! $this->allocationIsEffectiveNow($allocation, Carbon::now())
                )
            )
            || ! $this->isEligibleDynamicOfficer($allocation->officer, $officerRole)
        ) {
            return null;
        }

        if (
            $officerRole->role_name === 'HR Officer'
            && $responsibility->code === 'HR_LEAVE'
        ) {
            $hrDepartment = $this->activeHumanResourcesDepartment($officerRole);
            if (
                ! $hrDepartment
                || ! $this->isCrossDepartmentHrLeaveScope(
                    $officerRole,
                    $responsibility,
                    (int) $hrDepartment->id,
                    $requestTypeId
                )
                || (int) $allocation->officer?->department_id !== (int) $hrDepartment->id
                || ! $this->wasAssignedByHrDepartmentManager($allocation, $hrDepartment)
                || ! $allocation->scopes->contains(
                    fn (OfficerWorkAllocationScope $scope): bool => (int) $scope->department_id
                            === (int) $hrDepartment->id
                        && (int) $scope->request_type_id === $requestTypeId
                )
            ) {
                return null;
            }

            return (int) $hrDepartment->id;
        }

        return $allocation->scopes->contains(
            fn (OfficerWorkAllocationScope $scope): bool => (int) $scope->department_id
                    === $requestDepartmentId
                && (int) $scope->request_type_id === $requestTypeId
        )
            ? $requestDepartmentId
            : null;
    }

    public function isCrossDepartmentHrLeaveScope(
        Role $officerRole,
        OfficerResponsibilityDefinition $responsibility,
        int $sourceDepartmentId,
        int $requestTypeId
    ): bool {
        $hrDepartment = $this->activeHumanResourcesDepartment($officerRole);

        return $hrDepartment !== null
            && (int) $hrDepartment->id === $sourceDepartmentId
            && $officerRole->role_name === 'HR Officer'
            && $responsibility->code === 'HR_LEAVE'
            && $responsibility->is_active
            && (int) $responsibility->officer_role_id === (int) $officerRole->id
            && $responsibility->requestTypes()
                ->whereKey($requestTypeId)
                ->where('request_types.type_name', 'Leave Request')
                ->where('request_types.is_active', true)
                ->exists();
    }

    private function activeHumanResourcesDepartment(Role $officerRole): ?Department
    {
        $departments = Department::query()
            ->where('department_name', 'Human Resources')
            ->where('officer_role_id', $officerRole->id)
            ->where('is_active', true)
            ->get();

        return $departments->count() === 1 ? $departments->first() : null;
    }

    private function wasAssignedByHrDepartmentManager(
        OfficerWorkAllocation $allocation,
        Department $hrDepartment
    ): bool {
        if ($allocation->assigned_by === null) {
            return false;
        }

        $managerRole = Role::query()
            ->where('role_name', 'Department Manager')
            ->where('is_active', true)
            ->first();

        return $managerRole !== null
            && $this->managerEligibility
                ->departmentManagerEligibleUsersQuery($managerRole, $hrDepartment, 'PRIMARY')
                ->whereKey($allocation->assigned_by)
                ->exists();
    }

    private function isEligibleDynamicOfficer(?User $user, Role $role): bool
    {
        return $user !== null
            && $user->accountStatus?->value_code === 'ACTIVE'
            && $user->accountStatus?->is_active
            && $user->accountStatus?->category?->category_code === 'ACCOUNT_STATUS'
            && $user->accountStatus?->category?->is_active
            && $user->roles()
                ->where('roles.id', $role->id)
                ->where('roles.is_active', true)
                ->exists();
    }

    public function isEffectiveActingAllocation(
        int $actingAllocationId,
        ?User $expectedOfficer,
        Role $officerRole,
        int $primaryAllocationId,
        int $responsibilityId,
        int $departmentId,
        int $requestTypeId
    ): bool {
        $activeStatusIds = $this->activeManagerAssignmentStatusIds();
        if ($activeStatusIds->isEmpty() || ! $officerRole->is_active) {
            return false;
        }

        $now = Carbon::now();
        $acting = OfficerActingWorkAllocation::query()
            ->with([
                'primaryAllocation.responsibility.requestTypes',
                'primaryAllocation.scopes',
                'primaryAllocation.officer.accountStatus.category',
                'backupAllocation.scopes',
                'backupAllocation.officer.accountStatus.category',
                'actingScope',
            ])
            ->whereKey($actingAllocationId)
            ->whereIn('status_id', $activeStatusIds)
            ->whereNull('revoked_at')
            ->where('effective_start_at', '<=', $now)
            ->where('effective_end_at', '>', $now)
            ->first();

        $primary = $acting?->primaryAllocation;
        $backup = $acting?->backupAllocation;
        $scope = $acting?->actingScope;
        $responsibility = $primary?->responsibility;
        $sourceDepartmentId = $primary && $responsibility
            ? $this->allocationScopeDepartmentIdForRequest(
                $primary,
                $officerRole,
                (int) $responsibility->id,
                $departmentId,
                $requestTypeId
            )
            : null;
        $backupSourceDepartmentId = $backup && $responsibility
            ? $this->allocationScopeDepartmentIdForRequest(
                $backup,
                $officerRole,
                $responsibilityId,
                $departmentId,
                $requestTypeId
            )
            : null;
        if (
            ! $acting
            || ! $primary
            || ! $backup
            || ! $scope
            || ! $responsibility
            || ! $responsibility->is_active
            || (int) $acting->primary_allocation_id !== $primaryAllocationId
            || (int) $primary->id !== $primaryAllocationId
            || (int) $primary->responsibility_id !== $responsibilityId
            || (int) $backup->responsibility_id !== $responsibilityId
            || (int) $primary->officer_role_id !== (int) $officerRole->id
            || (int) $backup->officer_role_id !== (int) $officerRole->id
            || $primary->designation !== 'PRIMARY'
            || $backup->designation !== 'BACKUP'
            || (int) $primary->officer_user_id === (int) $backup->officer_user_id
            || (
                $expectedOfficer !== null
                && (int) $backup->officer_user_id !== (int) $expectedOfficer->id
            )
            || ! $activeStatusIds->contains(
                fn ($statusId): bool => (int) $statusId === (int) $primary->status_id
            )
            || ! $activeStatusIds->contains(
                fn ($statusId): bool => (int) $statusId === (int) $backup->status_id
            )
            || $primary->revoked_at !== null
            || $backup->revoked_at !== null
            || ! $this->allocationIsEffectiveNow($primary, $now)
            || ! $this->allocationIsEffectiveNow($backup, $now)
            || ! $this->isEligibleDynamicOfficer($primary->officer, $officerRole)
            || $sourceDepartmentId === null
            || (int) $scope->allocation_id !== $primaryAllocationId
            || (int) $scope->department_id !== $sourceDepartmentId
            || (int) $scope->request_type_id !== $requestTypeId
            || ! $primary->scopes->contains(
                fn ($primaryScope): bool => (int) $primaryScope->id === (int) $scope->id
            )
            || ! $backup->scopes->contains(
                fn ($backupScope): bool => (int) $backupScope->department_id === $sourceDepartmentId
                    && (int) $backupScope->request_type_id === $requestTypeId
            )
            || $backupSourceDepartmentId !== $sourceDepartmentId
            || ! $this->scopeIsUsable($scope, $responsibility->requestTypes)
            || ! $responsibility->requestTypes->contains(
                fn (RequestType $type): bool => (int) $type->id === $requestTypeId
                    && $type->is_active
            )
            || ! $this->isEligibleDynamicOfficer($backup->officer, $officerRole)
        ) {
            return false;
        }

        return true;
    }

    public function authorizedDepartmentIdsFor(User $actor, Role $officerRole): array
    {
        if (
            ! $this->isOfficerRole($officerRole)
            || ! $officerRole->is_active
            || $actor->accountStatus?->value_code !== 'ACTIVE'
            || ! $actor->accountStatus?->is_active
            || $actor->accountStatus?->category?->category_code !== 'ACCOUNT_STATUS'
            || ! $actor->accountStatus?->category?->is_active
            || ! $actor->roles()
                ->where('roles.id', $officerRole->id)
                ->where('roles.is_active', true)
                ->exists()
        ) {
            return [];
        }

        $dynamicDepartmentIds = $this->dynamicAuthorizedDepartmentIds(
            $actor,
            $officerRole
        );

        $responsibilities = OfficerResponsibility::query()
            ->where('officer_role_id', $officerRole->id)
            ->whereHas('department', fn ($query) => $query->where('is_active', true))
            ->with([
                'department',
                'primaryOfficer.accountStatus.category',
            ])
            ->get()
            ->groupBy('department_id');

        if ($responsibilities->isEmpty()) {
            return $dynamicDepartmentIds;
        }

        $activeAssignments = $this->effectiveActingAssignmentsQuery(
            $officerRole,
            $responsibilities->keys()->map(static fn ($id): int => (int) $id)->all(),
            false
        )->get()->groupBy('department_id');

        $authorizedDepartmentIds = [];
        foreach ($responsibilities as $departmentId => $departmentResponsibilities) {
            if ($departmentResponsibilities->count() !== 1) {
                continue;
            }

            $responsibility = $departmentResponsibilities->first();
            $department = $responsibility->department;
            $primary = $responsibility->primaryOfficer;
            if (
                ! $department
                || ! $department->is_active
                || ! $this->isEligibleOfficer($primary, $department, $officerRole)
            ) {
                continue;
            }

            $assignments = $activeAssignments->get($departmentId, collect());
            if ($assignments->count() > 1) {
                continue;
            }

            $assignment = $assignments->first();
            if (
                $assignment
                && (int) $assignment->original_officer_id !== (int) $primary->id
            ) {
                continue;
            }

            $authorizedOfficer = $assignment?->actingOfficer ?? $primary;
            if (
                $this->isEligibleOfficer($authorizedOfficer, $department, $officerRole)
                && (int) $authorizedOfficer->id === (int) $actor->id
            ) {
                $authorizedDepartmentIds[] = (int) $departmentId;
            }
        }

        return array_values(array_unique([
            ...$authorizedDepartmentIds,
            ...$dynamicDepartmentIds,
        ]));
    }

    public function authorizedRequestTypeIdsFor(User $actor, Role $officerRole): array
    {
        if (! Schema::hasTable('officer_work_allocations')) {
            return [];
        }

        $now = Carbon::now();
        $activeStatusIds = LookupValue::query()
            ->where('value_code', 'ACTIVE')
            ->where('is_active', true)
            ->whereHas('category', fn ($category) => $category
                ->where('category_code', 'MANAGER_ASSIGNMENT_STATUS')
                ->where('is_active', true))
            ->pluck('id');

        $primaryScopeIds = OfficerWorkAllocation::query()
            ->where('officer_user_id', $actor->id)
            ->where('officer_role_id', $officerRole->id)
            ->where('designation', 'PRIMARY')
            ->whereIn('status_id', $activeStatusIds)
            ->where('effective_start_at', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('effective_end_at')
                    ->orWhere('effective_end_at', '>', $now);
            })
            ->pluck('id');

        $requestTypeIds = OfficerWorkAllocationScope::query()
            ->whereIn('allocation_id', $primaryScopeIds)
            ->pluck('request_type_id');

        $actingScopeIds = OfficerActingWorkAllocation::query()
            ->whereIn('status_id', $activeStatusIds)
            ->where('effective_start_at', '<=', $now)
            ->where('effective_end_at', '>', $now)
            ->whereHas('backupAllocation', fn ($backup) => $backup
                ->where('officer_user_id', $actor->id)
                ->where('officer_role_id', $officerRole->id)
                ->where('designation', 'BACKUP'))
            ->pluck('acting_scope_id');

        $actingRequestTypeIds = OfficerWorkAllocationScope::query()
            ->whereIn('id', $actingScopeIds)
            ->pluck('request_type_id');

        return array_values(array_unique([
            ...$requestTypeIds->map(fn ($id): int => (int) $id)->all(),
            ...$actingRequestTypeIds->map(fn ($id): int => (int) $id)->all(),
        ]));
    }

    public function isOfficerRole(?Role $role): bool
    {
        return $role !== null
            && in_array($role->role_name, ['HR Officer', 'Finance Officer', 'IT Officer'], true);
    }

    public function legacyAuthorizedDepartmentIdsFor(User $actor, Role $officerRole): array
    {
        if (! $this->actorCanUseOfficerRole($actor, $officerRole)) {
            return [];
        }

        $responsibilities = OfficerResponsibility::query()
            ->where('officer_role_id', $officerRole->id)
            ->whereHas('department', fn ($query) => $query->where('is_active', true))
            ->with(['department', 'primaryOfficer.accountStatus.category'])
            ->get()
            ->groupBy('department_id');

        if ($responsibilities->isEmpty()) {
            return [];
        }

        $activeAssignments = $this->effectiveActingAssignmentsQuery(
            $officerRole,
            $responsibilities->keys()->map(static fn ($id): int => (int) $id)->all(),
            false
        )->get()->groupBy('department_id');
        $authorized = [];

        foreach ($responsibilities as $departmentId => $departmentResponsibilities) {
            if ($departmentResponsibilities->count() !== 1) {
                continue;
            }

            $responsibility = $departmentResponsibilities->first();
            $department = $responsibility->department;
            $primary = $responsibility->primaryOfficer;
            if (
                ! $department
                || ! $department->is_active
                || ! $this->isEligibleOfficer($primary, $department, $officerRole)
            ) {
                continue;
            }

            $assignments = $activeAssignments->get($departmentId, collect());
            if ($assignments->count() > 1) {
                continue;
            }

            $assignment = $assignments->first();
            if (
                $assignment
                && (int) $assignment->original_officer_id !== (int) $primary->id
            ) {
                continue;
            }

            $authorizedOfficer = $assignment?->actingOfficer ?? $primary;
            if (
                $this->isEligibleOfficer($authorizedOfficer, $department, $officerRole)
                && (int) $authorizedOfficer->id === (int) $actor->id
            ) {
                $authorized[] = (int) $departmentId;
            }
        }

        return array_values(array_unique($authorized));
    }

    /**
     * @return list<array{department_id:int,request_type_id:int,responsibility_id:int,basis:string}>
     */
    public function authorizedScopeTuplesFor(User $actor, Role $officerRole): array
    {
        if (
            ! Schema::hasTable('officer_work_allocations')
            || ! Schema::hasTable('officer_work_allocation_scopes')
            || ! Schema::hasTable('officer_acting_work_allocations')
            || ! $this->actorCanUseOfficerRole($actor, $officerRole)
        ) {
            return [];
        }

        $activeStatusIds = $this->activeManagerAssignmentStatusIds();
        if ($activeStatusIds->isEmpty()) {
            return [];
        }

        $now = Carbon::now();
        $tuples = [];
        $primaryAllocations = OfficerWorkAllocation::query()
            ->where('officer_user_id', $actor->id)
            ->where('officer_role_id', $officerRole->id)
            ->where('designation', 'PRIMARY')
            ->whereIn('status_id', $activeStatusIds)
            ->whereNull('revoked_at')
            ->where('effective_start_at', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('effective_end_at')
                    ->orWhere('effective_end_at', '>', $now);
            })
            ->with(['responsibility.requestTypes', 'scopes.department', 'scopes.requestType'])
            ->get();

        foreach ($primaryAllocations as $primary) {
            $responsibility = $primary->responsibility;
            if (! $responsibility || ! $responsibility->is_active) {
                continue;
            }

            foreach ($primary->scopes as $scope) {
                if (! $this->scopeIsUsable($scope, $responsibility->requestTypes)) {
                    continue;
                }

                $tupleDepartments = [(int) $scope->department_id];
                if ($this->isCrossDepartmentHrLeaveScope(
                    $officerRole,
                    $responsibility,
                    (int) $scope->department_id,
                    (int) $scope->request_type_id
                )) {
                    if (
                        $this->allocationScopeDepartmentIdForRequest(
                            $primary,
                            $officerRole,
                            (int) $responsibility->id,
                            (int) $scope->department_id,
                            (int) $scope->request_type_id
                        ) !== (int) $scope->department_id
                    ) {
                        continue;
                    }

                    $tupleDepartments = Department::query()
                        ->where('is_active', true)
                        ->pluck('id')
                        ->map(static fn ($id): int => (int) $id)
                        ->all();
                }

                $actingAssignments = OfficerActingWorkAllocation::query()
                    ->where('acting_scope_id', $scope->id)
                    ->whereIn('status_id', $activeStatusIds)
                    ->whereNull('revoked_at')
                    ->where('effective_start_at', '<=', $now)
                    ->where('effective_end_at', '>', $now)
                    ->get();

                $hasEffectiveActingAssignment = $actingAssignments->contains(
                    fn (OfficerActingWorkAllocation $acting): bool => $this->isEffectiveActingAllocation(
                        (int) $acting->id,
                        null,
                        $officerRole,
                        (int) $primary->id,
                        (int) $responsibility->id,
                        (int) $scope->department_id,
                        (int) $scope->request_type_id
                    )
                );
                if ($hasEffectiveActingAssignment) {
                    continue;
                }

                foreach ($tupleDepartments as $tupleDepartmentId) {
                    $tuples[] = [
                        'department_id' => $tupleDepartmentId,
                        'request_type_id' => (int) $scope->request_type_id,
                        'responsibility_id' => (int) $responsibility->id,
                        'basis' => 'PRIMARY',
                    ];
                }
            }
        }

        $actingAssignments = OfficerActingWorkAllocation::query()
            ->whereIn('status_id', $activeStatusIds)
            ->whereNull('revoked_at')
            ->where('effective_start_at', '<=', $now)
            ->where('effective_end_at', '>', $now)
            ->whereHas('backupAllocation', fn ($query) => $query
                ->where('officer_user_id', $actor->id)
                ->where('officer_role_id', $officerRole->id)
                ->where('designation', 'BACKUP'))
            ->with([
                'primaryAllocation.responsibility.requestTypes',
                'primaryAllocation.scopes.department',
                'primaryAllocation.scopes.requestType',
                'backupAllocation.officer.accountStatus.category',
                'actingScope.department',
                'actingScope.requestType',
            ])
            ->get();

        foreach ($actingAssignments as $acting) {
            $primary = $acting->primaryAllocation;
            $scope = $acting->actingScope;
            $responsibility = $primary?->responsibility;

            if (
                ! $primary
                || ! $scope
                || ! $responsibility
                || ! $this->isEffectiveActingAllocation(
                    (int) $acting->id,
                    $actor,
                    $officerRole,
                    (int) $primary->id,
                    (int) $responsibility->id,
                    (int) $scope->department_id,
                    (int) $scope->request_type_id
                )
            ) {
                continue;
            }

            $tupleDepartments = $this->isCrossDepartmentHrLeaveScope(
                $officerRole,
                $responsibility,
                (int) $scope->department_id,
                (int) $scope->request_type_id
            )
                ? Department::query()
                    ->where('is_active', true)
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all()
                : [(int) $scope->department_id];

            foreach ($tupleDepartments as $tupleDepartmentId) {
                $tuples[] = [
                    'department_id' => $tupleDepartmentId,
                    'request_type_id' => (int) $scope->request_type_id,
                    'responsibility_id' => (int) $responsibility->id,
                    'basis' => 'ACTING',
                ];
            }
        }

        return collect($tuples)
            ->unique(fn (array $tuple): string => implode(':', [
                $tuple['department_id'],
                $tuple['request_type_id'],
                $tuple['responsibility_id'],
                $tuple['basis'],
            ]))
            ->values()
            ->all();
    }

    private function dynamicAuthorizedDepartmentIds(
        User $actor,
        Role $officerRole
    ): array {
        if (! Schema::hasTable('officer_work_allocations')) {
            return [];
        }

        $now = Carbon::now();
        $activeStatusIds = LookupValue::query()
            ->where('value_code', 'ACTIVE')
            ->where('is_active', true)
            ->whereHas('category', fn ($category) => $category
                ->where('category_code', 'MANAGER_ASSIGNMENT_STATUS')
                ->where('is_active', true))
            ->pluck('id');

        $primaryIds = OfficerWorkAllocation::query()
            ->where('officer_user_id', $actor->id)
            ->where('officer_role_id', $officerRole->id)
            ->where('designation', 'PRIMARY')
            ->whereIn('status_id', $activeStatusIds)
            ->where('effective_start_at', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('effective_end_at')
                    ->orWhere('effective_end_at', '>', $now);
            })
            ->pluck('id');

        $primaryDepartmentIds = OfficerWorkAllocationScope::query()
            ->whereIn('allocation_id', $primaryIds)
            ->pluck('department_id');

        $actingScopeIds = OfficerActingWorkAllocation::query()
            ->whereIn('status_id', $activeStatusIds)
            ->where('effective_start_at', '<=', $now)
            ->where('effective_end_at', '>', $now)
            ->whereHas('backupAllocation', fn ($backup) => $backup
                ->where('officer_user_id', $actor->id)
                ->where('officer_role_id', $officerRole->id)
                ->where('designation', 'BACKUP'))
            ->pluck('acting_scope_id');

        $actingDepartmentIds = OfficerWorkAllocationScope::query()
            ->whereIn('id', $actingScopeIds)
            ->pluck('department_id');

        return array_values(array_unique([
            ...$primaryDepartmentIds->map(fn ($id): int => (int) $id)->all(),
            ...$actingDepartmentIds->map(fn ($id): int => (int) $id)->all(),
        ]));
    }

    private function actorCanUseOfficerRole(User $actor, Role $officerRole): bool
    {
        return $this->isOfficerRole($officerRole)
            && $officerRole->is_active
            && $actor->accountStatus?->value_code === 'ACTIVE'
            && $actor->accountStatus?->is_active
            && $actor->accountStatus?->category?->category_code === 'ACCOUNT_STATUS'
            && $actor->accountStatus?->category?->is_active
            && $actor->roles()
                ->where('roles.id', $officerRole->id)
                ->where('roles.is_active', true)
                ->exists();
    }

    private function activeManagerAssignmentStatusIds(): Collection
    {
        return LookupValue::query()
            ->where('value_code', 'ACTIVE')
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query
                ->where('category_code', 'MANAGER_ASSIGNMENT_STATUS')
                ->where('is_active', true))
            ->pluck('id');
    }

    private function allocationIsEffectiveNow(OfficerWorkAllocation $allocation, Carbon $now): bool
    {
        return Carbon::parse($allocation->effective_start_at)->lte($now)
            && (
                $allocation->effective_end_at === null
                || Carbon::parse($allocation->effective_end_at)->gt($now)
            );
    }

    private function scopeIsUsable(
        OfficerWorkAllocationScope $scope,
        \Illuminate\Database\Eloquent\Collection $requestTypes
    ): bool {
        return $scope->department?->is_active === true
            && $scope->requestType?->is_active === true
            && $requestTypes->contains(
                fn (RequestType $requestType): bool => (int) $requestType->id
                    === (int) $scope->request_type_id
            );
    }

    private function effectiveActingAssignmentsQuery(
        Role $officerRole,
        ?array $departmentIds,
        bool $lockForUpdate
    ): Builder {
        $now = Carbon::now();
        $activeStatusIds = LookupValue::query()
            ->where('value_code', 'ACTIVE')
            ->where('is_active', true)
            ->whereHas('category', fn ($category) => $category
                ->where('category_code', 'MANAGER_ASSIGNMENT_STATUS')
                ->where('is_active', true))
            ->pluck('id');

        $query = OfficerActingAssignment::query()
            ->with(['actingOfficer.accountStatus.category'])
            ->where('officer_role_id', $officerRole->id)
            ->whereIn('status_id', $activeStatusIds)
            ->where('effective_start_at', '<=', $now)
            ->where('effective_end_at', '>', $now)
            ->when(
                $departmentIds !== null,
                fn ($builder) => $builder->whereIn('department_id', $departmentIds)
            );

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query;
    }

    private function isEligibleOfficer(?User $user, Department $department, Role $role): bool
    {
        return $user !== null
            && (int) $user->department_id === (int) $department->id
            && $user->accountStatus?->value_code === 'ACTIVE'
            && $user->accountStatus?->is_active
            && $user->accountStatus?->category?->category_code === 'ACCOUNT_STATUS'
            && $user->accountStatus?->category?->is_active
            && $user->roles()
                ->where('roles.id', $role->id)
                ->where('roles.is_active', true)
                ->exists();
    }
}
