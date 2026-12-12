<?php

namespace App\Services;

use App\Contracts\DepartmentRepositoryInterface;
use App\Contracts\DepartmentServiceInterface;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DepartmentManagerAssignment;
use App\Models\LookupCategory;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DepartmentService implements DepartmentServiceInterface
{
    public function __construct(
        private DepartmentRepositoryInterface $departmentRepository
    ) {}

    public function getDepartments(string $search = ''): Collection
    {
        return $this->departmentRepository->search($search);
    }

    public function createDepartment(array $data): Department
    {
        return DB::transaction(function () use ($data) {
            return $this->departmentRepository->create([
                'department_name' => trim($data['department_name']),
                'description' => $this->normalizeDescription($data['description'] ?? null),
            ]);
        });
    }

    public function updateDepartment(Department $department, array $data): Department
    {
        return DB::transaction(function () use ($department, $data) {
            if (!$department->is_active || $department->merged_into_department_id !== null) {
                throw ValidationException::withMessages([
                    'department' => 'Inactive or merged departments cannot be edited.',
                ]);
            }

            return $this->departmentRepository->update($department, [
                'department_name' => trim($data['department_name']),
                'description' => $this->normalizeDescription($data['description'] ?? null),
            ]);
        });
    }

    public function deactivateDepartment(
        Department $department,
        string $reason,
        User $actor,
        string $ipAddress
    ): Department {
        return DB::transaction(function () use ($department, $reason, $actor, $ipAddress) {
            $department = Department::query()
                ->lockForUpdate()
                ->findOrFail($department->id);

            $this->ensureActiveDepartment($department);

            if ($department->users()->exists()) {
                throw ValidationException::withMessages([
                    'department' => 'Move all employees to another active department before deactivation.',
                ]);
            }

            $activeStatusId = $this->lookupValueId(
                'MANAGER_ASSIGNMENT_STATUS',
                'ACTIVE'
            );

            $inactiveStatusId = $this->lookupValueId(
                'MANAGER_ASSIGNMENT_STATUS',
                'INACTIVE'
            );

            $this->ensureNoOpenManagerTasks($department, $activeStatusId);

            $this->closeActiveManagerAssignments(
                $department,
                $activeStatusId,
                $inactiveStatusId
            );

            $department->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivation_reason' => trim($reason),
            ])->save();

            $this->writeAuditLog(
                $actor,
                'DEPARTMENT_DEACTIVATED',
                'Department deactivated. Department: ' .
                    $department->department_name .
                    '. Reason: ' . trim($reason),
                $department,
                $ipAddress
            );

            return $department->refresh();
        });
    }

    public function mergeDepartments(
        Department $source,
        Department $destination,
        string $reason,
        User $actor,
        string $ipAddress
    ): Department {
        if ($source->id === $destination->id) {
            throw ValidationException::withMessages([
                'destination_department_id' => 'A department cannot be merged into itself.',
            ]);
        }

        return DB::transaction(function () use (
            $source,
            $destination,
            $reason,
            $actor,
            $ipAddress
        ) {
            $departments = Department::query()
                ->whereIn('id', [$source->id, $destination->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $sourceDepartment = $departments->get($source->id);
            $destinationDepartment = $departments->get($destination->id);

            if (!$sourceDepartment || !$destinationDepartment) {
                throw ValidationException::withMessages([
                    'department' => 'The selected department could not be found.',
                ]);
            }

            $this->ensureActiveDepartment($sourceDepartment);
            $this->ensureActiveDepartment($destinationDepartment);

            if ($sourceDepartment->merged_into_department_id !== null) {
                throw ValidationException::withMessages([
                    'department' => 'This department has already been merged.',
                ]);
            }

            $activeStatusId = $this->lookupValueId(
                'MANAGER_ASSIGNMENT_STATUS',
                'ACTIVE'
            );

            $inactiveStatusId = $this->lookupValueId(
                'MANAGER_ASSIGNMENT_STATUS',
                'INACTIVE'
            );

            $this->ensureNoOpenManagerTasks(
                $sourceDepartment,
                $activeStatusId
            );

            $employees = User::query()
                ->where('department_id', $sourceDepartment->id)
                ->lockForUpdate()
                ->get(['id']);

            $employeeIds = $employees->pluck('id')->all();

            if (!empty($employeeIds)) {
                User::query()
                    ->whereIn('id', $employeeIds)
                    ->update([
                        'department_id' => $destinationDepartment->id,
                    ]);
            }

            $this->closeActiveManagerAssignments(
                $sourceDepartment,
                $activeStatusId,
                $inactiveStatusId
            );

            $sourceDepartment->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivation_reason' => trim($reason),
                'merged_into_department_id' => $destinationDepartment->id,
            ])->save();

            $this->writeAuditLog(
                $actor,
                'DEPARTMENT_MERGED',
                sprintf(
                    'Department "%s" merged into "%s". Employees transferred: %d. Reason: %s',
                    $sourceDepartment->department_name,
                    $destinationDepartment->department_name,
                    count($employeeIds),
                    trim($reason)
                ),
                $sourceDepartment,
                $ipAddress
            );

            return $sourceDepartment->refresh();
        });
    }

    public function reactivateDepartment(
        Department $department,
        User $actor,
        string $ipAddress
    ): Department {
        return DB::transaction(function () use ($department, $actor, $ipAddress) {
            $department = Department::query()
                ->lockForUpdate()
                ->findOrFail($department->id);

            if ($department->is_active) {
                throw ValidationException::withMessages([
                    'department' => 'This department is already active.',
                ]);
            }

            if ($department->merged_into_department_id !== null) {
                throw ValidationException::withMessages([
                    'department' => 'A merged department cannot be reactivated through the normal reactivation process.',
                ]);
            }

            $department->forceFill([
                'is_active' => true,
                'deactivated_at' => null,
                'deactivation_reason' => null,
            ])->save();

            $this->writeAuditLog(
                $actor,
                'DEPARTMENT_REACTIVATED',
                'Department reactivated: ' . $department->department_name,
                $department,
                $ipAddress
            );

            return $department->refresh();
        });
    }

    private function ensureActiveDepartment(Department $department): void
    {
        if (!$department->is_active) {
            throw ValidationException::withMessages([
                'department' => 'The selected department is inactive.',
            ]);
        }
    }

    private function ensureNoOpenManagerTasks(
        Department $department,
        int $activeAssignmentStatusId
    ): void {
        $managerIds = DepartmentManagerAssignment::query()
            ->where('department_id', $department->id)
            ->where('status_id', $activeAssignmentStatusId)
            ->lockForUpdate()
            ->pluck('user_id')
            ->unique()
            ->values();

        if ($managerIds->isEmpty()) {
            return;
        }

        $taskStatusIds = LookupCategory::query()
            ->where('category_code', 'TASK_STATUS')
            ->first()
            ?->values()
            ->whereIn('value_code', ['PENDING', 'IN_PROGRESS'])
            ->pluck('id');

        if (!$taskStatusIds || $taskStatusIds->count() !== 2) {
            throw new RuntimeException(
                'Required TASK_STATUS lookup values are missing.'
            );
        }

        $hasOpenTasks = Task::query()
            ->whereIn('assigned_to', $managerIds)
            ->whereIn('status_id', $taskStatusIds)
            ->lockForUpdate()
            ->exists();

        if ($hasOpenTasks) {
            throw ValidationException::withMessages([
                'department' => 'Active managers have pending or in-progress tasks. Reassign or complete those tasks before proceeding.',
            ]);
        }
    }

    private function closeActiveManagerAssignments(
        Department $department,
        int $activeStatusId,
        int $inactiveStatusId
    ): void {
        DepartmentManagerAssignment::query()
            ->where('department_id', $department->id)
            ->where('status_id', $activeStatusId)
            ->lockForUpdate()
            ->get()
            ->each(function (DepartmentManagerAssignment $assignment) use ($inactiveStatusId) {
                $assignment->forceFill([
                    'status_id' => $inactiveStatusId,
                    'end_date' => now()->toDateString(),
                    'active_primary_department_id' => null,
                ])->save();
            });
    }

    private function lookupValueId(string $categoryCode, string $valueCode): int
    {
        $category = LookupCategory::query()
            ->where('category_code', $categoryCode)
            ->first();

        $value = $category?->values()
            ->where('value_code', $valueCode)
            ->first();

        if (!$value) {
            throw new RuntimeException(
                "Lookup value {$categoryCode}.{$valueCode} was not found."
            );
        }

        return (int) $value->id;
    }

    private function writeAuditLog(
        User $actor,
        string $action,
        string $description,
        Department $department,
        string $ipAddress
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'ORGANIZATION',
            'description' => $description,
            'target_type' => Department::class,
            'target_id' => $department->id,
            'ip_address' => $ipAddress,
        ]);
    }

    private function normalizeDescription(?string $description): ?string
    {
        $description = trim((string) $description);

        return $description === '' ? null : $description;
    }
}