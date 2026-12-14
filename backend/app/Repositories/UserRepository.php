<?php

namespace App\Repositories;

use App\Contracts\UserRepositoryInterface;
use App\Models\LookupCategory;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class UserRepository extends BaseRepository implements UserRepositoryInterface
{
    public function __construct(User $model)
    {
        parent::__construct($model);
    }

    public function search(
        string $search = '',
        ?int $departmentId = null,
        ?int $positionId = null,
        ?int $accountStatusId = null
    ): LengthAwarePaginator {
        return $this->model->newQuery()
            ->with([
                'department',
                'position',
                'accountStatus',
                'onboardingStatus',
                'roles',
            ])
            ->when(trim($search) !== '', function ($query) use ($search) {
                $search = trim($search);

                $query->where(function ($query) use ($search) {
                    $query->where('employee_number', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('personal_email', 'like', "%{$search}%")
                        ->orWhere('company_email', 'like', "%{$search}%");
                });
            })
            ->when($departmentId !== null, function ($query) use ($departmentId) {
                $query->where('department_id', $departmentId);
            })
            ->when($positionId !== null, function ($query) use ($positionId) {
                $query->where('position_id', $positionId);
            })
            ->when($accountStatusId !== null, function ($query) use ($accountStatusId) {
                $query->where('account_status_id', $accountStatusId);
            })
            ->orderBy('employee_number')
            ->paginate(15)
            ->withQueryString();
    }

    public function findWithDetails(int $id): User
    {
        return $this->model->newQuery()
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
            ->selectRaw(
                'MAX(CAST(SUBSTRING(employee_number, 5) AS UNSIGNED)) AS max_sequence'
            )
            ->value('max_sequence');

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
