<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

class EmployeeFieldVisibilityService
{
    private const PERSONAL_INFORMATION_ROLES = [
        'Department Manager',
        'HR Officer',
        'System Administrator',
    ];

    private const HIDDEN_PERSONAL_FIELDS = [
        'personal_email',
        'gender_id',
        'gender',
        'address',
        'profileAddressDraft',
        'can_view_personal_information',
    ];

    public function __construct(
        private readonly DataAccessScopeService $dataAccessScope,
        private readonly SelectedRoleContext $selectedRoleContext
    ) {}

    public function protectEmployee(
        User $viewer,
        Role $selectedRole,
        User $employee
    ): User {
        $visible = $this->canViewPersonalInformation(
            $viewer,
            $selectedRole,
            $employee
        );

        return $this->applyVisibility($employee, $visible);
    }

    public function protectPage(
        LengthAwarePaginator $employees,
        User $viewer,
        Role $selectedRole
    ): LengthAwarePaginator {
        $records = $employees->getCollection();
        $employeeIds = $records
            ->reject(fn (User $employee): bool => $viewer->is($employee))
            ->pluck('id')
            ->all();
        $roleCanSeePersonalInformation = $this->selectedRoleIsCurrent(
            $viewer,
            $selectedRole
        ) && in_array(
            $selectedRole->role_name,
            self::PERSONAL_INFORMATION_ROLES,
            true
        );

        $authorizedIds = collect();
        if (
            $employeeIds !== []
            && $roleCanSeePersonalInformation
        ) {
            $authorizedIds = $this->dataAccessScope
                ->employees($viewer, $selectedRole)
                ->whereKey($employeeIds)
                ->pluck('users.id');
        }

        $records->transform(function (User $employee) use (
            $viewer,
            $authorizedIds,
            $roleCanSeePersonalInformation
        ): User {
            $visible = $viewer->is($employee)
                || (
                    $roleCanSeePersonalInformation
                    && $authorizedIds->contains($employee->getKey())
                );

            return $this->applyVisibility($employee, $visible);
        });

        return $employees;
    }

    private function canViewPersonalInformation(
        User $viewer,
        Role $selectedRole,
        User $employee
    ): bool {
        if ($viewer->is($employee)) {
            return true;
        }

        if (
            ! $this->selectedRoleIsCurrent($viewer, $selectedRole)
            || ! in_array($selectedRole->role_name, self::PERSONAL_INFORMATION_ROLES, true)
        ) {
            return false;
        }

        return $this->dataAccessScope
            ->employees($viewer, $selectedRole)
            ->whereKey($employee->getKey())
            ->exists();
    }

    private function selectedRoleIsCurrent(User $viewer, Role $selectedRole): bool
    {
        $request = app(Request::class);
        if (! $request->hasSession()) {
            return false;
        }

        $currentRole = $this->selectedRoleContext->currentRole($viewer, $request);

        return $currentRole !== null
            && (int) $currentRole->getKey() === (int) $selectedRole->getKey();
    }

    private function applyVisibility(User $employee, bool $visible): User
    {
        $employee = clone $employee;
        $employee->setAttribute('can_view_personal_information', $visible);

        if (! $visible) {
            $employee->setAttribute('personal_email', null);
            $employee->setAttribute('gender_id', null);
            $employee->unsetRelation('gender');
            $employee->unsetRelation('address');
            $employee->unsetRelation('profileAddressDraft');
            $employee->makeHidden(self::HIDDEN_PERSONAL_FIELDS);
        } else {
            $employee->makeHidden(['can_view_personal_information']);
        }

        return $employee;
    }
}
