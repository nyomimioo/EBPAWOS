<?php

namespace App\Services;

use App\Models\Department;
use App\Models\LookupValue;
use App\Models\OfficerActingAssignment;
use App\Models\OfficerResponsibility;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class OfficerActingAuthorityResolver
{
    public function resolve(
        Department $department,
        Role $officerRole,
        User $requester,
        bool $lockForUpdate = true
    ): User
    {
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

        return $authorized;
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
            return [];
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

        return array_values(array_unique($authorizedDepartmentIds));
    }

    public function isOfficerRole(?Role $role): bool
    {
        return $role !== null
            && in_array($role->role_name, ['HR Officer', 'Finance Officer', 'IT Officer'], true);
    }

    private function effectiveActingAssignmentsQuery(
        Role $officerRole,
        ?array $departmentIds,
        bool $lockForUpdate
    ): Builder
    {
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
