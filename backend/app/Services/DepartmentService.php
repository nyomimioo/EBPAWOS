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
use Illuminate\Support\Facades\Schema;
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
                'officer_role_id' => $data['officer_role_id'] ?? null,
            ]);
        });
    }

    public function updateDepartment(Department $department, array $data): Department
    {
        return DB::transaction(function () use ($department, $data) {
            if (! $department->is_active || $department->merged_into_department_id !== null) {
                throw ValidationException::withMessages([
                    'department' => 'Inactive or merged departments cannot be edited.',
                ]);
            }

            $officerRoleId = isset($data['officer_role_id'])
                ? (int) $data['officer_role_id']
                : null;
            if (
                (int) ($department->officer_role_id ?? 0) !== (int) ($officerRoleId ?? 0)
                && Schema::hasTable('officer_work_allocation_scopes')
                && Schema::hasTable('officer_work_allocations')
            ) {
                $hasActiveMismatchedAllocations = DB::table('officer_work_allocation_scopes as scopes')
                    ->join('officer_work_allocations as allocations', 'allocations.id', '=', 'scopes.allocation_id')
                    ->join('officer_responsibility_definitions as responsibilities', 'responsibilities.id', '=', 'allocations.responsibility_id')
                    ->join('lookup_values as statuses', 'statuses.id', '=', 'allocations.status_id')
                    ->join('lookup_categories as categories', 'categories.id', '=', 'statuses.category_id')
                    ->where('scopes.department_id', $department->id)
                    ->whereNull('allocations.revoked_at')
                    ->where(fn ($query) => $query
                        ->whereNull('allocations.effective_end_at')
                        ->orWhere('allocations.effective_end_at', '>', now()))
                    ->where('statuses.value_code', 'ACTIVE')
                    ->where('categories.category_code', 'MANAGER_ASSIGNMENT_STATUS')
                    ->when(
                        $officerRoleId === null,
                        fn ($query) => $query->whereNotNull('responsibilities.officer_role_id'),
                        fn ($query) => $query->where('responsibilities.officer_role_id', '<>', $officerRoleId)
                    )
                    ->exists();
                if ($hasActiveMismatchedAllocations) {
                    throw ValidationException::withMessages([
                        'officer_role_id' => 'Revoke or let active Officer allocations expire before changing this department role.',
                    ]);
                }
            }

            return $this->departmentRepository->update($department, [
                'department_name' => trim($data['department_name']),
                'description' => $this->normalizeDescription($data['description'] ?? null),
                'officer_role_id' => $officerRoleId,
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

            $hasMergedSources = DB::table('department_merge_snapshots')
                ->where('merged_department_id', $department->id)
                ->whereNull('separated_at')
                ->exists();
            if ($hasMergedSources) {
                throw ValidationException::withMessages([
                    'department' => 'Separate this department to restore its original departments before deactivation.',
                ]);
            }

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
                'Department deactivated. Department: '.
                    $department->department_name.
                    '. Reason: '.trim($reason),
                $department,
                $ipAddress
            );

            return $department->refresh();
        });
    }

    public function mergeDepartments(
        array $data,
        User $actor,
        string $ipAddress
    ): Department {
        return DB::transaction(function () use ($data, $actor, $ipAddress) {
            $sourceIds = collect($data['department_ids'])
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort()
                ->values();

            if ($sourceIds->count() < 2) {
                throw ValidationException::withMessages([
                    'department_ids' => 'Select at least two departments to merge.',
                ]);
            }

            $sources = Department::query()
                ->whereIn('id', $sourceIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($sources->count() !== $sourceIds->count()) {
                throw ValidationException::withMessages([
                    'department_ids' => 'One or more selected departments are unavailable.',
                ]);
            }

            foreach ($sources as $source) {
                $this->ensureActiveDepartment($source);
                if ($source->merged_into_department_id !== null) {
                    throw ValidationException::withMessages([
                        'department_ids' => 'A selected department has already been merged.',
                    ]);
                }
            }

            $isMergedDepartment = DB::table('department_merge_snapshots')
                ->whereIn('merged_department_id', $sourceIds)
                ->whereNull('separated_at')
                ->exists();
            if ($isMergedDepartment) {
                throw ValidationException::withMessages([
                    'department_ids' => 'Separate a merged department before including it in another merger.',
                ]);
            }

            $activeStatusId = $this->lookupValueId('MANAGER_ASSIGNMENT_STATUS', 'ACTIVE');
            $inactiveStatusId = $this->lookupValueId('MANAGER_ASSIGNMENT_STATUS', 'INACTIVE');

            foreach ($sources as $source) {
                $this->ensureNoOpenManagerTasks($source, $activeStatusId);
            }

            $managerIds = collect([
                $data['primary_manager_id'] ?? null,
                $data['backup_manager_id'] ?? null,
            ])->filter(fn ($id) => $id !== null && $id !== '')->map(fn ($id) => (int) $id);

            if ($managerIds->unique()->count() !== $managerIds->count()) {
                throw ValidationException::withMessages([
                    'backup_manager_id' => 'The primary and backup managers must be different people.',
                ]);
            }

            if ($managerIds->isNotEmpty()) {
                $eligibleManagerIds = User::query()
                    ->whereIn('id', $managerIds)
                    ->whereIn('department_id', $sourceIds)
                    ->whereHas('accountStatus', function ($query) {
                        $query->where('value_code', 'ACTIVE')
                            ->where('is_active', true)
                            ->whereHas('category', fn ($category) => $category
                                ->where('category_code', 'ACCOUNT_STATUS')
                                ->where('is_active', true));
                    })
                    ->whereHas('roles', fn ($query) => $query
                        ->where('role_name', 'Department Manager')
                        ->where('roles.is_active', true))
                    ->lockForUpdate()
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id);

                if ($eligibleManagerIds->count() !== $managerIds->count()) {
                    throw ValidationException::withMessages([
                        'primary_manager_id' => 'Choose active Department Managers from the selected departments.',
                    ]);
                }
            }

            $employees = User::query()
                ->whereIn('department_id', $sourceIds)
                ->lockForUpdate()
                ->get(['id', 'department_id']);

            $assignments = DepartmentManagerAssignment::query()
                ->whereIn('department_id', $sourceIds)
                ->where('status_id', $activeStatusId)
                ->lockForUpdate()
                ->get();

            $target = Department::query()->create([
                'department_name' => trim($data['department_name']),
                'description' => $this->normalizeDescription($data['description'] ?? null),
                'officer_role_id' => $data['officer_role_id'] ?? null,
                'is_active' => true,
            ]);

            foreach ($sources as $source) {
                $sourceEmployees = $employees
                    ->where('department_id', $source->id)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all();
                $sourceAssignments = $assignments
                    ->where('department_id', $source->id)
                    ->map(fn (DepartmentManagerAssignment $assignment) => [
                        'id' => (int) $assignment->id,
                        'end_date' => $assignment->end_date?->toDateString(),
                        'active_primary_department_id' => $assignment->active_primary_department_id,
                    ])
                    ->values()
                    ->all();

                DB::table('department_merge_snapshots')->insert([
                    'department_id' => $source->id,
                    'merged_department_id' => $target->id,
                    'employee_ids' => json_encode($sourceEmployees, JSON_THROW_ON_ERROR),
                    'manager_assignments' => json_encode($sourceAssignments, JSON_THROW_ON_ERROR),
                    'separated_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($sourceEmployees !== []) {
                    User::query()
                        ->whereIn('id', $sourceEmployees)
                        ->update(['department_id' => $target->id]);
                }

                $this->closeActiveManagerAssignments(
                    $source,
                    $activeStatusId,
                    $inactiveStatusId
                );

                $source->forceFill([
                    'is_active' => false,
                    'deactivated_at' => now(),
                    'deactivation_reason' => trim($data['reason']),
                    'merged_into_department_id' => $target->id,
                ])->save();

                $this->writeAuditLog(
                    $actor,
                    'DEPARTMENT_MERGED',
                    sprintf(
                        'Department "%s" merged into "%s". Employees transferred: %d. Reason: %s',
                        $source->department_name,
                        $target->department_name,
                        count($sourceEmployees),
                        trim($data['reason'])
                    ),
                    $source,
                    $ipAddress
                );
            }

            foreach ([
                'PRIMARY' => $data['primary_manager_id'] ?? null,
                'BACKUP' => $data['backup_manager_id'] ?? null,
            ] as $assignmentType => $managerId) {
                if ($managerId === null || $managerId === '') {
                    continue;
                }

                DepartmentManagerAssignment::query()->create([
                    'department_id' => $target->id,
                    'user_id' => (int) $managerId,
                    'assigned_by' => $actor->id,
                    'assignment_type' => $assignmentType,
                    'status_id' => $activeStatusId,
                    'start_date' => now()->toDateString(),
                    'end_date' => null,
                    'reason' => trim($data['reason']),
                    'active_primary_department_id' => $assignmentType === 'PRIMARY'
                        ? $target->id
                        : null,
                ]);
            }

            return $target;
        });
    }

    public function separateDepartment(
        Department $department,
        string $reason,
        User $actor,
        string $ipAddress
    ): Department {
        return DB::transaction(function () use ($department, $reason, $actor, $ipAddress) {
            $target = Department::query()
                ->lockForUpdate()
                ->findOrFail($department->id);
            $this->ensureActiveDepartment($target);

            $snapshots = DB::table('department_merge_snapshots')
                ->where('merged_department_id', $target->id)
                ->whereNull('separated_at')
                ->orderBy('department_id')
                ->lockForUpdate()
                ->get();

            if ($snapshots->count() < 2) {
                throw ValidationException::withMessages([
                    'department' => 'This department does not have a reversible multi-department merger.',
                ]);
            }

            $sourceIds = $snapshots->pluck('department_id')->map(fn ($id) => (int) $id);
            $sources = Department::query()
                ->whereIn('id', $sourceIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($sources->count() !== $sourceIds->count()) {
                throw ValidationException::withMessages([
                    'department' => 'An original department is no longer available for restoration.',
                ]);
            }

            $employeeOrigins = [];
            foreach ($snapshots as $snapshot) {
                foreach (json_decode($snapshot->employee_ids, true, 512, JSON_THROW_ON_ERROR) as $employeeId) {
                    $employeeOrigins[(int) $employeeId] = (int) $snapshot->department_id;
                }
            }

            $currentEmployeeIds = User::query()
                ->where('department_id', $target->id)
                ->lockForUpdate()
                ->pluck('id')
                ->map(fn ($id) => (int) $id);

            if ($currentEmployeeIds->contains(fn ($id) => ! array_key_exists($id, $employeeOrigins))) {
                throw ValidationException::withMessages([
                    'department' => 'Reassign employees added after the merger before separating this department.',
                ]);
            }

            $activeStatusId = $this->lookupValueId('MANAGER_ASSIGNMENT_STATUS', 'ACTIVE');
            $inactiveStatusId = $this->lookupValueId('MANAGER_ASSIGNMENT_STATUS', 'INACTIVE');
            $this->ensureNoOpenManagerTasks($target, $activeStatusId);
            $this->closeActiveManagerAssignments($target, $activeStatusId, $inactiveStatusId);

            foreach ($snapshots as $snapshot) {
                $source = $sources->get((int) $snapshot->department_id);
                $employeeIds = json_decode($snapshot->employee_ids, true, 512, JSON_THROW_ON_ERROR);

                if ($employeeIds !== []) {
                    User::query()
                        ->whereIn('id', $employeeIds)
                        ->where('department_id', $target->id)
                        ->update(['department_id' => $source->id]);
                }

                $managerAssignments = json_decode(
                    $snapshot->manager_assignments,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
                foreach ($managerAssignments as $managerAssignment) {
                    DepartmentManagerAssignment::query()
                        ->whereKey($managerAssignment['id'])
                        ->update([
                            'status_id' => $activeStatusId,
                            'end_date' => $managerAssignment['end_date'],
                            'active_primary_department_id' => $managerAssignment['active_primary_department_id'],
                        ]);
                }

                $source->forceFill([
                    'is_active' => true,
                    'deactivated_at' => null,
                    'deactivation_reason' => null,
                    'merged_into_department_id' => null,
                ])->save();
                $this->writeAuditLog(
                    $actor,
                    'DEPARTMENT_SEPARATED',
                    sprintf(
                        'Department "%s" restored from "%s". Reason: %s',
                        $source->department_name,
                        $target->department_name,
                        trim($reason)
                    ),
                    $source,
                    $ipAddress
                );
            }

            DB::table('department_merge_snapshots')
                ->whereIn('department_id', $sourceIds)
                ->where('merged_department_id', $target->id)
                ->update([
                    'separated_at' => now(),
                    'updated_at' => now(),
                ]);

            $target->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivation_reason' => 'Separated: '.trim($reason),
            ])->save();

            $this->writeAuditLog(
                $actor,
                'DEPARTMENT_SEPARATED',
                'Merged department "'.$target->department_name.'" separated. Reason: '.trim($reason),
                $target,
                $ipAddress
            );

            return $target->refresh();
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

            $wasSeparatedMerge = DB::table('department_merge_snapshots')
                ->where('merged_department_id', $department->id)
                ->whereNotNull('separated_at')
                ->exists();
            if ($wasSeparatedMerge) {
                throw ValidationException::withMessages([
                    'department' => 'A department retired after separation cannot be reactivated.',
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
                'Department reactivated: '.$department->department_name,
                $department,
                $ipAddress
            );

            return $department->refresh();
        });
    }

    private function ensureActiveDepartment(Department $department): void
    {
        if (! $department->is_active) {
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

        if (! $taskStatusIds || $taskStatusIds->count() !== 2) {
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

        if (! $value) {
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
