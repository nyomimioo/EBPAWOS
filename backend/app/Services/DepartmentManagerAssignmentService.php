<?php

namespace App\Services;

use App\Contracts\DepartmentManagerAssignmentRepositoryInterface;
use App\Contracts\DepartmentManagerAssignmentServiceInterface;
use App\Contracts\NotificationServiceInterface;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DepartmentManagerAssignment;
use App\Models\LookupCategory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DepartmentManagerAssignmentService implements DepartmentManagerAssignmentServiceInterface
{
    public function __construct(
        private readonly DepartmentManagerAssignmentRepositoryInterface $assignmentRepository,
        private readonly NotificationServiceInterface $notificationService
    ) {}

    public function getAssignments(?int $departmentId = null): Collection
    {
        return $this->assignmentRepository->getAssignments($departmentId);
    }

    public function getPrimaryManager(int $departmentId): ?DepartmentManagerAssignment
    {
        return $this->assignmentRepository->findPrimaryForDepartment(
            $departmentId,
            $this->lookupValueId('MANAGER_ASSIGNMENT_STATUS', 'ACTIVE')
        );
    }

    public function getEligibleActingCandidates(int $departmentId): Collection
    {
        $primary = $this->getPrimaryManager($departmentId);
        $departmentManagerRole = Role::query()
            ->where('role_name', 'Department Manager')
            ->where('is_active', true)
            ->first();

        if (! $primary || ! $departmentManagerRole) {
            return collect();
        }

        return $this->assignmentRepository->eligibleActingCandidates(
            $departmentId,
            (int) $departmentManagerRole->id,
            (int) $primary->user_id
        );
    }

    public function getHistory(int $assignmentId): Collection
    {
        return $this->assignmentRepository->getHistory($assignmentId);
    }

    public function createActingAssignment(
        array $data,
        User $actor,
        string $ipAddress
    ): DepartmentManagerAssignment {
        $this->ensureAuthority($actor, 'department-manager-assignments.create');

        return DB::transaction(function () use ($data, $actor, $ipAddress): DepartmentManagerAssignment {
            $department = Department::query()
                ->lockForUpdate()
                ->findOrFail((int) $data['department_id']);

            if (! $department->is_active) {
                throw ValidationException::withMessages([
                    'department_id' => 'Choose an active Department.',
                ]);
            }

            $activeStatusId = $this->lookupValueId(
                'MANAGER_ASSIGNMENT_STATUS',
                'ACTIVE'
            );
            $primary = $this->assignmentRepository->lockPrimaryForDepartment(
                (int) $department->id,
                $activeStatusId
            );

            if (! $primary) {
                throw ValidationException::withMessages([
                    'department_id' => 'The Department has no active Primary Manager.',
                ]);
            }

            $departmentManagerRole = Role::query()
                ->where('role_name', 'Department Manager')
                ->where('is_active', true)
                ->first();

            if (! $departmentManagerRole) {
                throw ValidationException::withMessages([
                    'department_id' => 'The Department Manager role is unavailable.',
                ]);
            }

            if (
                ! $primary->user
                || ! $this->hasActiveAccount($primary->user)
                || ! $primary->user->roles()
                    ->where('roles.id', $departmentManagerRole->id)
                    ->where('roles.is_active', true)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'department_id' => 'The current Primary Manager is no longer eligible.',
                ]);
            }

            $target = User::query()
                ->with(['accountStatus.category', 'roles'])
                ->lockForUpdate()
                ->findOrFail((int) $data['acting_user_id']);

            if (
                (int) $target->department_id !== (int) $department->id
                || ! $this->hasActiveAccount($target)
                || ! $target->roles()
                    ->where('roles.id', $departmentManagerRole->id)
                    ->where('roles.is_active', true)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'acting_user_id' => 'Choose an active Department Manager from the selected Department.',
                ]);
            }

            if ((int) $target->id === (int) $primary->user_id) {
                throw ValidationException::withMessages([
                    'acting_user_id' => 'The current Primary Manager cannot be assigned as Acting Manager.',
                ]);
            }

            $start = $this->parseDateTime(
                $data['effective_start_at'],
                'effective_start_at'
            );
            $end = $this->parseDateTime(
                $data['effective_end_at'],
                'effective_end_at'
            );

            if (! $end->gt($start)) {
                throw ValidationException::withMessages([
                    'effective_end_at' => 'Effective end must be after effective start.',
                ]);
            }

            $this->assertNoActingConflict(
                (int) $department->id,
                $activeStatusId,
                $start,
                $end
            );

            $now = Carbon::now();
            $assignment = $this->assignmentRepository->createAssignment([
                'department_id' => $department->id,
                'user_id' => $target->id,
                'assigned_by' => $actor->id,
                'assignment_type' => 'ACTING',
                'status_id' => $activeStatusId,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'reason' => trim((string) $data['reason']),
                'active_primary_department_id' => null,
                'effective_start_at' => $start,
                'effective_end_at' => $end,
                'previous_primary_user_id' => $primary->user_id,
                'activated_at' => $now,
                'revoked_at' => null,
                'revoked_by' => null,
                'revocation_reason' => null,
            ]);

            $this->recordHistory(
                $assignment,
                'CREATED',
                $actor,
                $start,
                $end,
                trim((string) $data['reason'])
            );
            $this->recordHistory(
                $assignment,
                'ACTIVATED',
                $actor,
                $start,
                $end,
                trim((string) $data['reason'])
            );

            $this->writeAuditLog(
                $actor,
                'ACTING_ASSIGNMENT_CREATED',
                "Created Acting Department Manager assignment for {$target->name} in {$department->department_name}.",
                $assignment,
                $ipAddress
            );

            $this->notify(
                $target,
                'DEPARTMENT_MANAGER_ACTING_CREATED',
                'Department Manager Acting assignment created',
                "You have been formally assigned as Acting Department Manager for {$department->department_name}.",
                $assignment
            );

            if ($primary->user) {
                $this->notify(
                    $primary->user,
                    'DEPARTMENT_MANAGER_ACTING_CREATED',
                    'Department Manager Acting assignment created',
                    "An Acting Department Manager was assigned for {$department->department_name}.",
                    $assignment
                );
            }

            return $assignment;
        });
    }

    public function revokeActingAssignment(
        DepartmentManagerAssignment $assignment,
        string $reason,
        User $actor,
        string $ipAddress
    ): DepartmentManagerAssignment {
        $this->ensureAuthority($actor, 'department-manager-assignments.revoke');

        return DB::transaction(function () use ($assignment, $reason, $actor, $ipAddress): DepartmentManagerAssignment {
            $locked = $this->assignmentRepository->findForUpdate((int) $assignment->id);

            if ($locked->assignment_type !== 'ACTING') {
                throw ValidationException::withMessages([
                    'assignment' => 'Only Acting Department Manager assignments can be revoked.',
                ]);
            }

            $inactiveStatusId = $this->lookupValueId(
                'MANAGER_ASSIGNMENT_STATUS',
                'INACTIVE'
            );

            if ((int) $locked->status_id === $inactiveStatusId) {
                throw ValidationException::withMessages([
                    'assignment' => 'This Acting assignment is already revoked.',
                ]);
            }

            if ($locked->effective_start_at === null) {
                throw ValidationException::withMessages([
                    'assignment' => 'This Acting assignment has an ambiguous effective start.',
                ]);
            }

            $now = Carbon::now();
            $locked = $this->assignmentRepository->update($locked, [
                'status_id' => $inactiveStatusId,
                'revoked_at' => $now,
                'revoked_by' => $actor->id,
                'revocation_reason' => trim($reason),
                'effective_end_at' => $now,
                'end_date' => $now->toDateString(),
            ]);

            $this->recordHistory(
                $locked,
                'REVOKED',
                $actor,
                $locked->effective_start_at,
                $now,
                trim($reason)
            );

            $this->writeAuditLog(
                $actor,
                'ACTING_ASSIGNMENT_REVOKED',
                "Revoked Acting Department Manager assignment for {$locked->user?->name}.",
                $locked,
                $ipAddress
            );

            if ($locked->user) {
                $this->notify(
                    $locked->user,
                    'DEPARTMENT_MANAGER_ACTING_REVOKED',
                    'Department Manager Acting assignment revoked',
                    "Your Acting Department Manager assignment for {$locked->department?->department_name} was revoked.",
                    $locked
                );
            }

            if ($locked->previousPrimary) {
                $this->notify(
                    $locked->previousPrimary,
                    'DEPARTMENT_MANAGER_ACTING_REVOKED',
                    'Department Manager Acting assignment revoked',
                    "The Acting Department Manager assignment for {$locked->department?->department_name} was revoked.",
                    $locked
                );
            }

            return $locked;
        });
    }

    private function assertNoActingConflict(
        int $departmentId,
        int $activeStatusId,
        Carbon $start,
        Carbon $end
    ): void {
        $existingAssignments = $this->assignmentRepository
            ->lockActingAssignmentsForDepartment($departmentId, $activeStatusId);

        foreach ($existingAssignments as $existing) {
            if (
                $existing->effective_start_at === null
                || $existing->effective_end_at === null
            ) {
                throw ValidationException::withMessages([
                    'effective_start_at' => 'An existing Acting assignment has an ambiguous effective period.',
                ]);
            }

            if (! $existing->effective_end_at->gt(Carbon::now())) {
                continue;
            }

            if (
                $existing->effective_start_at->lt($end)
                && $existing->effective_end_at->gt($start)
            ) {
                throw ValidationException::withMessages([
                    'effective_start_at' => 'This period overlaps an existing Acting assignment for the Department.',
                ]);
            }
        }
    }

    private function recordHistory(
        DepartmentManagerAssignment $assignment,
        string $eventType,
        User $actor,
        Carbon $start,
        Carbon $end,
        string $reason
    ): void {
        $this->assignmentRepository->createHistory([
            'department_manager_assignment_id' => $assignment->id,
            'event_type' => $eventType,
            'department_id' => $assignment->department_id,
            'acting_user_id' => $assignment->user_id,
            'previous_primary_user_id' => $assignment->previous_primary_user_id,
            'performed_by' => $actor->id,
            'assignment_type' => $assignment->assignment_type,
            'status_id' => $assignment->status_id,
            'effective_start_at' => $start,
            'effective_end_at' => $end,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    private function writeAuditLog(
        User $actor,
        string $action,
        string $description,
        DepartmentManagerAssignment $assignment,
        string $ipAddress
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'DEPARTMENT_MANAGER_ASSIGNMENTS',
            'description' => $description,
            'target_type' => DepartmentManagerAssignment::class,
            'target_id' => $assignment->id,
            'ip_address' => $ipAddress,
        ]);
    }

    private function notify(
        User $recipient,
        string $typeCode,
        string $title,
        string $message,
        DepartmentManagerAssignment $assignment
    ): void {
        $this->notificationService->createForUser(
            $recipient,
            $typeCode,
            $title,
            $message,
            DepartmentManagerAssignment::class,
            $assignment->id
        );
    }

    private function ensureAuthority(User $actor, string $permission): void
    {
        abort_unless(
            $actor->hasSelectedRole('System Administrator')
                && $actor->hasPermission($permission),
            403
        );
    }

    private function hasActiveAccount(User $user): bool
    {
        return $user->accountStatus?->value_code === 'ACTIVE'
            && $user->accountStatus?->is_active
            && $user->accountStatus?->category?->category_code === 'ACCOUNT_STATUS'
            && $user->accountStatus?->category?->is_active;
    }

    private function parseDateTime(mixed $value, string $field): Carbon
    {
        $raw = (string) $value;
        try {
            $date = Carbon::createFromFormat('Y-m-d\TH:i', $raw);
        } catch (\Throwable) {
            $date = false;
        }

        if (! $date || $date->format('Y-m-d\TH:i') !== $raw) {
            throw ValidationException::withMessages([
                $field => 'Use a valid effective date/time value.',
            ]);
        }

        return $date;
    }

    private function lookupValueId(string $categoryCode, string $valueCode): int
    {
        $category = LookupCategory::query()
            ->where('category_code', $categoryCode)
            ->first();

        $value = $category?->values()
            ->where('value_code', $valueCode)
            ->where('is_active', true)
            ->first();

        if (! $value) {
            throw new RuntimeException(
                "Required {$categoryCode} lookup value {$valueCode} was not found."
            );
        }

        return (int) $value->id;
    }
}
