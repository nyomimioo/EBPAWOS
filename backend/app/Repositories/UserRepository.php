<?php

namespace App\Repositories;

use App\Contracts\UserRepositoryInterface;
use App\Filters\EmployeeFilter;
use App\Models\LookupCategory;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\DataAccessScopeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class UserRepository extends BaseRepository implements UserRepositoryInterface
{
    public function __construct(
        User $model,
        private readonly DataAccessScopeService $dataAccessScope
    ) {
        parent::__construct($model);
    }

    public function search(
        User $viewer,
        Role $selectedRole,
        string $search = '',
        ?int $departmentId = null,
        ?int $positionId = null,
        ?int $accountStatusId = null,
        array $filters = []
    ): LengthAwarePaginator {
        $filters += [
            'search' => $search,
            'department_id' => $departmentId,
            'position_id' => $positionId,
            'account_status_id' => $accountStatusId,
        ];

        $query = $this->dataAccessScope
            ->employees($viewer, $selectedRole)
            ->with([
                'department',
                'position',
                'accountStatus',
                'onboardingStatus',
                'roles',
            ])
            ->select('users.*');

        return (new EmployeeFilter)->paginate($query, $filters);
    }

    public function findWithDetails(
        int $id,
        User $viewer,
        Role $selectedRole
    ): User
    {
        return $this->dataAccessScope
            ->employees($viewer, $selectedRole)
            ->with([
                'department',
                'position',
                'accountStatus',
                'onboardingStatus',
                'gender',
                'roles',
                'registeredBy',
                'companyEmailRecordedBy',
                'address.buildingNumber.street.ward.township.city.region.country',
                'profileAddressDraft.country',
                'profileAddressDraft.region',
                'profileAddressDraft.city',
                'profileAddressDraft.township',
                'profileAddressDraft.ward',
                'profileAddressDraft.street',
            ])
            ->findOrFail($id);
    }

    public function getAccountStatuses(): Collection
    {
        $category = LookupCategory::query()
            ->where('category_code', 'ACCOUNT_STATUS')
            ->where('is_active', true)
            ->first();

        if (!$category) {
            return collect();
        }

        return $category->values()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
    }

    public function nextEmployeeNumber(): string
    {
        $lastSequence = $this->model->newQuery()
            ->where('employee_number', 'like', 'EMP-%')
            ->pluck('employee_number')
            ->map(static function (string $employeeNumber): int {
                if (! preg_match('/^EMP-(\d+)$/i', $employeeNumber, $matches)) {
                    return 0;
                }

                return (int) $matches[1];
            })
            ->max();

        return 'EMP-' . str_pad(
            (string) ((int) $lastSequence + 1),
            6,
            '0',
            STR_PAD_LEFT
        );
    }

    public function createEmployee(array $attributes): User
    {
        return User::query()->create($attributes);
    }

    public function assignRolesFromPosition(
        User $employee,
        Position $position,
        Collection $roles,
        User $assignedBy
    ): void {
        $assignedAt = now();
        $syncData = [];

        foreach ($roles as $role) {
            if (!$role instanceof Role) {
                throw new LogicException(
                    'Position role mapping returned an invalid role.'
                );
            }

            $syncData[$role->id] = ['assigned_at' => $assignedAt];
        }

        $employee->roles()->sync($syncData);

        foreach ($roles as $role) {
            DB::table('user_role_assignment_sources')->insert([
                'user_id' => $employee->id,
                'role_id' => $role->id,
                'source_type' => 'POSITION',
                'source_id' => $position->id,
                'assigned_by' => $assignedBy->id,
                'assigned_at' => $assignedAt,
                'created_at' => $assignedAt,
                'updated_at' => $assignedAt,
            ]);
        }
    }
}
