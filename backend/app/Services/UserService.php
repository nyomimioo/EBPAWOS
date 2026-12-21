<?php

namespace App\Services;

use App\Contracts\UserRepositoryInterface;
use App\Contracts\UserServiceInterface;
use App\Events\EmployeeRegistered;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UserService implements UserServiceInterface
{
    public function __construct(
        protected UserRepositoryInterface $userRepository,
        private readonly DataAccessScopeService $dataAccessScope
    ) {}

    public function getUsers(
        User $viewer,
        Role $selectedRole,
        string $search = '',
        ?int $departmentId = null,
        ?int $positionId = null,
        ?int $accountStatusId = null,
        array $filters = []
    ): LengthAwarePaginator {
        return $this->userRepository->search(
            $viewer,
            $selectedRole,
            $search,
            $departmentId,
            $positionId,
            $accountStatusId,
            $filters
        );
    }

    public function getUserDetails(
        int $id,
        User $viewer,
        Role $selectedRole
    ): User
    {
        return $this->userRepository->findWithDetails(
            $id,
            $viewer,
            $selectedRole
        );
    }

    public function getAccountStatuses(): Collection
    {
        return $this->userRepository->getAccountStatuses();
    }

    public function registerEmployee(
        array $data,
        User $actor,
        Role $selectedRole,
        string $ipAddress
    ): User {
        $authorizedDepartmentIds = $this->dataAccessScope
            ->authorizedDepartmentIds($actor, $selectedRole);
        if (
            $authorizedDepartmentIds !== null
            && ! in_array((int) $data['department_id'], $authorizedDepartmentIds, true)
        ) {
            throw ValidationException::withMessages([
                'department_id' => 'You are not authorized to register employees in this Department.',
            ]);
        }

        $connection = DB::connection();
        $lockName = 'ebpawos_employee_number_generation';
        $lock = $connection->selectOne(
            'SELECT GET_LOCK(?, 15) AS acquired',
            [$lockName]
        );

        if ((int) ($lock->acquired ?? 0) !== 1) {
            throw new RuntimeException(
                'Unable to safely allocate an employee number. Please try again.'
            );
        }

        try {
            $employee = $connection->transaction(function () use (
                $data,
                $actor,
                $ipAddress
            ): User {
                $department = Department::query()
                    ->where('is_active', true)
                    ->whereNull('merged_into_department_id')
                    ->lockForUpdate()
                    ->find((int) $data['department_id']);

                if (!$department) {
                    throw ValidationException::withMessages([
                        'department_id' => 'Select an active department.',
                    ]);
                }

                $position = Position::query()
                    ->where('department_id', $department->id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->find((int) $data['position_id']);

                if (!$position) {
                    throw ValidationException::withMessages([
                        'position_id' => 'Select an active position in the selected department.',
                    ]);
                }

                $roles = $position->roles()
                    ->where('roles.role_name', '!=', 'System Administrator')
                    ->orderBy('roles.id')
                    ->lockForUpdate()
                    ->get();

                if ($roles->isEmpty()) {
                    throw ValidationException::withMessages([
                        'position_id' => 'The selected position has no eligible roles assigned. Choose a position with at least one non-administrator role.',
                    ]);
                }

                $accountStatusId = $this->lookupValueId(
                    'ACCOUNT_STATUS',
                    'INACTIVE'
                );
                $onboardingStatusId = $this->lookupValueId(
                    'ONBOARDING_STATUS',
                    'PENDING_EMAIL_SETUP'
                );

                $employeeNumber = $this->userRepository->nextEmployeeNumber();
                $employee = $this->userRepository->createEmployee([
                    'name' => trim($data['name']),
                    'personal_email' => trim($data['personal_email']),
                    'employee_number' => $employeeNumber,
                    'department_id' => $department->id,
                    'position_id' => $position->id,
                    'account_status_id' => $accountStatusId,
                    'onboarding_status_id' => $onboardingStatusId,
                    'registered_by' => $actor->id,
                    'must_change_password' => true,
                    'password' => Str::random(64),
                ]);

                $this->userRepository->assignRolesFromPosition(
                    $employee,
                    $position,
                    $roles,
                    $actor
                );

                AuditLog::create([
                    'user_id' => $actor->id,
                    'action' => 'EMPLOYEE_REGISTERED',
                    'module' => 'USER_MANAGEMENT',
                    'description' => sprintf(
                        'Employee %s registered in department "%s" and position "%s".',
                        $employeeNumber,
                        $department->department_name,
                        $position->position_name
                    ),
                    'target_type' => User::class,
                    'target_id' => $employee->id,
                    'ip_address' => $ipAddress,
                ]);

                foreach ($roles as $role) {
                    AuditLog::create([
                        'user_id' => $actor->id,
                        'action' => 'USER_ROLE_ASSIGNED',
                        'module' => 'RBAC',
                        'description' => sprintf(
                            'Role "%s" assigned to employee %s from position "%s".',
                            $role->role_name,
                            $employeeNumber,
                            $position->position_name
                        ),
                        'target_type' => User::class,
                        'target_id' => $employee->id,
                        'ip_address' => $ipAddress,
                    ]);
                }

                return $employee;
            });
        } finally {
            $connection->selectOne(
                'SELECT RELEASE_LOCK(?) AS released',
                [$lockName]
            );
        }

        event(new EmployeeRegistered((int) $employee->id));

        return $employee;
    }

    private function lookupValueId(string $categoryCode, string $valueCode): int
    {
        $value = LookupValue::query()
            ->where('value_code', $valueCode)
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query
                ->where('category_code', $categoryCode)
                ->where('is_active', true))
            ->first();

        if (!$value) {
            throw new RuntimeException(
                "Required lookup value {$categoryCode}.{$valueCode} is missing or inactive."
            );
        }

        return (int) $value->id;
    }
}
