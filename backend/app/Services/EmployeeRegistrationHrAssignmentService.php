<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\EmployeeRegistrationHrAssignment;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EmployeeRegistrationHrAssignmentService
{
    public function current(): ?EmployeeRegistrationHrAssignment
    {
        $this->assertSchemaInstalled();
        $assignmentId = DB::table('employee_registration_hr_assignment_state')
            ->where('id', 1)
            ->value('current_assignment_id');

        return $assignmentId
            ? EmployeeRegistrationHrAssignment::query()
                ->with(['hrOfficer.accountStatus', 'assignedBy'])
                ->where('status', EmployeeRegistrationHrAssignment::STATUS_ACTIVE)
                ->findOrFail($assignmentId)
            : null;
    }

    public function history()
    {
        $this->assertSchemaInstalled();

        return EmployeeRegistrationHrAssignment::query()
            ->with(['hrOfficer', 'assignedBy', 'endedBy', 'replacement'])
            ->latest('assigned_at')
            ->paginate(25);
    }

    public function eligibleOfficers()
    {
        return User::query()
            ->whereHas('roles', fn ($roles) => $roles
                ->where('roles.role_name', 'HR Officer')
                ->where('roles.is_active', true))
            ->whereHas('accountStatus', fn ($status) => $status
                ->where('value_code', 'ACTIVE')
                ->where('is_active', true)
                ->whereHas('category', fn ($category) => $category
                    ->where('category_code', 'ACCOUNT_STATUS')
                    ->where('is_active', true)))
            ->whereDoesntHave('roles', fn ($roles) => $roles
                ->where('roles.role_name', 'System Administrator')
                ->where('roles.is_active', true))
            ->orderBy('name')
            ->get();
    }

    public function schemaInstalled(): bool
    {
        return Schema::hasTable('employee_registration_hr_assignments')
            && Schema::hasTable('employee_registration_hr_assignment_state');
    }

    public function assign(User $actor, Role $selectedRole, int $officerId, string $ipAddress): EmployeeRegistrationHrAssignment
    {
        $this->assertAdministrator($actor, $selectedRole);
        $this->assertSchemaInstalled();

        return DB::transaction(function () use (
            $actor,
            $selectedRole,
            $officerId,
            $ipAddress
        ): EmployeeRegistrationHrAssignment {
            $this->assertCanManage($actor, $selectedRole);

            $hrRole = Role::query()
                ->where('role_name', 'HR Officer')
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $hrRole) {
                throw ValidationException::withMessages([
                    'hr_officer_user_id' => 'The active HR Officer role is unavailable.',
                ]);
            }

            $state = DB::table('employee_registration_hr_assignment_state')
                ->where('id', 1)
                ->lockForUpdate()
                ->first();

            if (! $state) {
                throw new RuntimeException('The Employee Registration assignment state is missing.');
            }

            $officer = User::query()
                ->with(['accountStatus.category'])
                ->lockForUpdate()
                ->find($officerId);
            if (! $officer || ! $this->isEligibleOfficer($officer, $hrRole)) {
                throw ValidationException::withMessages([
                    'hr_officer_user_id' => 'Select an active user with the active HR Officer role.',
                ]);
            }

            $current = $state->current_assignment_id
                ? EmployeeRegistrationHrAssignment::query()
                    ->lockForUpdate()
                    ->findOrFail($state->current_assignment_id)
                : null;

            if ($current && (int) $current->hr_officer_user_id === (int) $officer->id) {
                return $current->load(['hrOfficer', 'assignedBy']);
            }

            $now = Carbon::now();
            $assignment = EmployeeRegistrationHrAssignment::query()->create([
                'hr_officer_user_id' => $officer->id,
                'assigned_by' => $actor->id,
                'assigned_at' => $now,
                'status' => EmployeeRegistrationHrAssignment::STATUS_ACTIVE,
            ]);

            if ($current) {
                $current->forceFill([
                    'status' => EmployeeRegistrationHrAssignment::STATUS_REPLACED,
                    'ended_by' => $actor->id,
                    'ended_at' => $now,
                    'end_reason' => 'Replaced by assignment '.$assignment->id.'.',
                    'replaced_by' => $assignment->id,
                ])->save();
            }

            DB::table('employee_registration_hr_assignment_state')
                ->where('id', 1)
                ->update([
                    'current_assignment_id' => $assignment->id,
                    'updated_at' => $now,
                ]);

            AuditLog::query()->create([
                'user_id' => $actor->id,
                'action' => $current ? 'EMPLOYEE_REGISTRATION_HR_REPLACED' : 'EMPLOYEE_REGISTRATION_HR_ASSIGNED',
                'module' => 'EMPLOYEE_REGISTRATION',
                'description' => sprintf(
                    '%s was designated as the Employee Registration HR Officer.',
                    $officer->name
                ),
                'target_type' => EmployeeRegistrationHrAssignment::class,
                'target_id' => $assignment->id,
                'ip_address' => $ipAddress,
            ]);

            return $assignment->load(['hrOfficer', 'assignedBy']);
        });
    }

    public function revoke(
        User $actor,
        Role $selectedRole,
        string $reason,
        string $ipAddress
    ): EmployeeRegistrationHrAssignment {
        $this->assertAdministrator($actor, $selectedRole);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required to revoke the Registration HR Officer assignment.',
            ]);
        }
        $this->assertSchemaInstalled();

        return DB::transaction(function () use (
            $actor,
            $selectedRole,
            $reason,
            $ipAddress
        ): EmployeeRegistrationHrAssignment {
            $this->assertCanManage($actor, $selectedRole);

            Role::query()
                ->where('role_name', 'HR Officer')
                ->lockForUpdate()
                ->first();

            $state = DB::table('employee_registration_hr_assignment_state')
                ->where('id', 1)
                ->lockForUpdate()
                ->first();
            if (! $state || ! $state->current_assignment_id) {
                throw ValidationException::withMessages([
                    'assignment' => 'There is no current Registration HR Officer assignment to revoke.',
                ]);
            }

            $assignment = EmployeeRegistrationHrAssignment::query()
                ->lockForUpdate()
                ->findOrFail($state->current_assignment_id);
            $now = Carbon::now();
            $assignment->forceFill([
                'status' => EmployeeRegistrationHrAssignment::STATUS_REVOKED,
                'ended_by' => $actor->id,
                'ended_at' => $now,
                'end_reason' => $reason,
            ])->save();

            DB::table('employee_registration_hr_assignment_state')
                ->where('id', 1)
                ->update([
                    'current_assignment_id' => null,
                    'updated_at' => $now,
                ]);

            AuditLog::query()->create([
                'user_id' => $actor->id,
                'action' => 'EMPLOYEE_REGISTRATION_HR_REVOKED',
                'module' => 'EMPLOYEE_REGISTRATION',
                'description' => sprintf(
                    'Employee Registration HR Officer %s was revoked. Reason: %s',
                    $assignment->hrOfficer?->name ?? $assignment->hr_officer_user_id,
                    $reason
                ),
                'target_type' => EmployeeRegistrationHrAssignment::class,
                'target_id' => $assignment->id,
                'ip_address' => $ipAddress,
            ]);

            return $assignment->load(['hrOfficer', 'assignedBy', 'endedBy']);
        });
    }

    public function assertCanManage(User $actor, Role $selectedRole): void
    {
        if (
            ! $selectedRole->is_active
            || $selectedRole->role_name !== 'System Administrator'
            || ! $actor->roles()->whereKey($selectedRole->id)->where('roles.is_active', true)->exists()
            || ! $actor->hasSelectedRole('System Administrator')
            || ! $actor->hasPermission('employee-registration-settings.manage')
            || $actor->accountStatus?->value_code !== 'ACTIVE'
            || ! $actor->accountStatus?->is_active
        ) {
            abort(403);
        }
    }

    private function assertAdministrator(User $actor, Role $selectedRole): void
    {
        $this->assertCanManage($actor, $selectedRole);
    }

    private function isEligibleOfficer(User $officer, Role $hrRole): bool
    {
        return $officer->accountStatus?->value_code === 'ACTIVE'
            && $officer->accountStatus?->is_active
            && $officer->accountStatus?->category?->category_code === 'ACCOUNT_STATUS'
            && $officer->accountStatus?->category?->is_active
            && $officer->roles()
                ->whereKey($hrRole->id)
                ->where('roles.is_active', true)
                ->exists()
            && ! $officer->roles()
                ->where('roles.role_name', 'System Administrator')
                ->where('roles.is_active', true)
                ->exists();
    }

    private function assertSchemaInstalled(): void
    {
        if (! $this->schemaInstalled()) {
            throw new RuntimeException(
                'The Employee Registration assignment tables have not been installed.'
            );
        }
    }
}
