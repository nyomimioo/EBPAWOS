<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmployeeRegistrationAuthority
{
    public const HR_ROLE = 'HR Officer';

    public const IT_ROLE = 'IT Officer';

    public function canRegister(User $actor, ?Role $selectedRole): bool
    {
        return $this->hasOperationalRole(
            $actor,
            $selectedRole,
            self::HR_ROLE,
            'employee-registrations.create'
        ) && $this->isCurrentRegistrationHrOfficer($actor);
    }

    public function assertCanRegister(User $actor, ?Role $selectedRole): void
    {
        if (! $this->canRegister($actor, $selectedRole)) {
            throw new AuthorizationException(
                'Only the currently designated active Registration HR Officer may register employees.'
            );
        }
    }

    public function canReview(User $actor, ?Role $selectedRole): bool
    {
        return $this->hasOperationalRole(
            $actor,
            $selectedRole,
            self::IT_ROLE,
            'employee-registrations.review'
        );
    }

    public function assertCanReview(User $actor, ?Role $selectedRole): void
    {
        if (! $this->canReview($actor, $selectedRole)) {
            throw new AuthorizationException(
                'An active IT Officer with Employee Registration review authority is required.'
            );
        }
    }

    public function isCurrentRegistrationHrOfficer(User $actor): bool
    {
        if (
            ! Schema::hasTable('employee_registration_hr_assignment_state')
            || ! Schema::hasTable('employee_registration_hr_assignments')
        ) {
            return false;
        }

        return DB::table('employee_registration_hr_assignment_state')
            ->join(
                'employee_registration_hr_assignments',
                'employee_registration_hr_assignments.id',
                '=',
                'employee_registration_hr_assignment_state.current_assignment_id'
            )
            ->where('employee_registration_hr_assignment_state.id', 1)
            ->where('employee_registration_hr_assignments.status', 'ACTIVE')
            ->where('employee_registration_hr_assignments.hr_officer_user_id', $actor->id)
            ->exists();
    }

    private function hasOperationalRole(
        User $actor,
        ?Role $selectedRole,
        string $roleName,
        string $permission
    ): bool {
        if (
            ! $selectedRole
            || ! $selectedRole->is_active
            || $selectedRole->role_name !== $roleName
            || ! $actor->hasSelectedRole($roleName)
            || ! $actor->hasPermission($permission)
            || ! $actor->roles()
                ->whereKey($selectedRole->id)
                ->where('roles.is_active', true)
                ->exists()
            || ! $this->hasActiveAccount($actor)
            || $this->hasActiveSystemAdministratorRole($actor)
        ) {
            return false;
        }

        return Schema::hasTable('employee_registrations');
    }

    private function hasActiveAccount(User $actor): bool
    {
        return $actor->accountStatus?->value_code === 'ACTIVE'
            && $actor->accountStatus?->is_active
            && $actor->accountStatus?->category?->category_code === 'ACCOUNT_STATUS'
            && $actor->accountStatus?->category?->is_active;
    }

    private function hasActiveSystemAdministratorRole(User $actor): bool
    {
        return $actor->roles()
            ->where('roles.role_name', 'System Administrator')
            ->where('roles.is_active', true)
            ->exists();
    }
}
