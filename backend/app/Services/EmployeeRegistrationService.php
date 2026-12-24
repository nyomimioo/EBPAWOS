<?php

namespace App\Services;

use App\Contracts\NotificationServiceInterface;
use App\Contracts\UserRepositoryInterface;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\EmployeeRegistration;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EmployeeRegistrationService
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly EmployeeRegistrationAuthority $authority,
        private readonly CompanyEmailGeneratorService $companyEmailGenerator,
        private readonly EmployeeInvitationService $invitations,
        private readonly NotificationServiceInterface $notifications
    ) {}

    public function register(
        array $data,
        User $actor,
        Role $selectedRole,
        string $ipAddress
    ): EmployeeRegistration {
        $this->authority->assertCanRegister($actor, $selectedRole);

        $connection = DB::connection();
        $lockName = 'ebpawos_employee_number_generation';
        $hasAdvisoryLock = $connection->getDriverName() === 'mysql';
        if ($hasAdvisoryLock) {
            $lock = $connection->selectOne('SELECT GET_LOCK(?, 15) AS acquired', [$lockName]);
            if ((int) ($lock->acquired ?? 0) !== 1) {
                throw new RuntimeException(
                    'Unable to safely allocate an employee number. Please try again.'
                );
            }
        }

        try {
            return DB::transaction(function () use ($data, $actor, $selectedRole, $ipAddress): EmployeeRegistration {
                $state = DB::table('employee_registration_hr_assignment_state')
                    ->where('id', 1)
                    ->lockForUpdate()
                    ->first();
                if (! $state) {
                    throw new RuntimeException('The Employee Registration assignment state is missing.');
                }
                $this->authority->assertCanRegister($actor, $selectedRole);

                $department = Department::query()
                    ->where('is_active', true)
                    ->whereNull('merged_into_department_id')
                    ->lockForUpdate()
                    ->findOrFail((int) $data['department_id']);
                $position = Position::query()
                    ->where('department_id', $department->id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->find((int) $data['position_id']);
                if (! $position) {
                    throw ValidationException::withMessages([
                        'position_id' => 'Select an active position in the selected department.',
                    ]);
                }

                if (
                    ! $position->roles()
                        ->where('roles.is_active', true)
                        ->where('roles.role_name', '!=', 'System Administrator')
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'position_id' => 'The selected position must have at least one active role other than System Administrator.',
                    ]);
                }

                $personalEmail = Str::lower(trim((string) $data['personal_email']));
                $employee = User::query()
                    ->where('personal_email', $personalEmail)
                    ->lockForUpdate()
                    ->first();
                $latestRegistration = $employee
                    ? EmployeeRegistration::query()
                        ->where('employee_user_id', $employee->id)
                        ->lockForUpdate()
                        ->latest('submitted_at')
                        ->first()
                    : null;

                if (
                    $employee
                    && (
                        ! $latestRegistration
                        || $latestRegistration->status !== EmployeeRegistration::STATUS_REJECTED
                        || $employee->company_email !== null
                        || $employee->accountStatus?->value_code === 'ACTIVE'
                    )
                ) {
                    throw ValidationException::withMessages([
                        'personal_email' => 'An account or non-rejected registration already uses this personal email.',
                    ]);
                }

                if (! $employee) {
                    $employee = $this->userRepository->createEmployee([
                        'name' => trim((string) $data['name']),
                        'personal_email' => $personalEmail,
                        'employee_number' => $this->userRepository->nextEmployeeNumber(),
                        'department_id' => $department->id,
                        'position_id' => $position->id,
                        'account_status_id' => $this->lookupId('ACCOUNT_STATUS', 'INACTIVE'),
                        'onboarding_status_id' => $this->lookupId(
                            'ONBOARDING_STATUS',
                            'PENDING_EMAIL_SETUP'
                        ),
                        'registered_by' => $actor->id,
                        'must_change_password' => true,
                        'password' => Str::random(64),
                    ]);
                } else {
                    $employee->forceFill([
                        'name' => trim((string) $data['name']),
                        'personal_email' => $personalEmail,
                        'department_id' => $department->id,
                        'position_id' => $position->id,
                        'registered_by' => $actor->id,
                        'onboarding_status_id' => $this->lookupId(
                            'ONBOARDING_STATUS',
                            'PENDING_EMAIL_SETUP'
                        ),
                    ])->save();
                }

                $registration = EmployeeRegistration::query()->create([
                    'employee_user_id' => $employee->id,
                    'registered_by' => $actor->id,
                    'department_id' => $department->id,
                    'position_id' => $position->id,
                    'status' => EmployeeRegistration::STATUS_PENDING_IT_REVIEW,
                    'registration_notes' => trim((string) ($data['registration_notes'] ?? '')) ?: null,
                    'submitted_at' => Carbon::now(),
                ]);

                AuditLog::query()->create([
                    'user_id' => $actor->id,
                    'action' => 'EMPLOYEE_REGISTRATION_SUBMITTED',
                    'module' => 'EMPLOYEE_REGISTRATION',
                    'description' => sprintf(
                        'Employee %s was submitted for independent IT review in department "%s".',
                        $employee->employee_number,
                        $department->department_name
                    ),
                    'target_type' => EmployeeRegistration::class,
                    'target_id' => $registration->id,
                    'ip_address' => $ipAddress,
                ]);
                $this->notifications->createForUserWithSystemMessage(
                    $actor,
                    'EMPLOYEE_REGISTERED',
                    'EMPLOYEE_REGISTERED_NOTICE',
                    [
                        'name' => $employee->name,
                        'employee_number' => $employee->employee_number,
                    ],
                    EmployeeRegistration::class,
                    (int) $registration->id
                );
                $this->notifyRegistrationReviewers($employee, $registration);

                return $registration->load(['employee', 'department', 'position', 'registeredBy']);
            });
        } finally {
            if ($hasAdvisoryLock) {
                $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lockName]);
            }
        }
    }

    public function review(
        EmployeeRegistration $registration,
        string $decision,
        ?string $reason,
        User $reviewer,
        Role $selectedRole,
        string $ipAddress
    ): EmployeeRegistration {
        if (! in_array($decision, ['APPROVE', 'REJECT'], true)) {
            throw new \InvalidArgumentException('Unsupported Employee Registration decision.');
        }
        if ($decision === 'REJECT' && trim((string) $reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required to reject an Employee Registration.',
            ]);
        }

        $this->authority->assertCanReview($reviewer, $selectedRole);

        $result = DB::transaction(function () use (
            $registration,
            $decision,
            $reason,
            $reviewer,
            $selectedRole,
            $ipAddress
        ): array {
            $lockedRegistration = EmployeeRegistration::query()
                ->lockForUpdate()
                ->findOrFail($registration->id);
            $this->authority->assertCanReview($reviewer, $selectedRole);

            if ($lockedRegistration->status !== EmployeeRegistration::STATUS_PENDING_IT_REVIEW) {
                throw ValidationException::withMessages([
                    'registration' => 'This Employee Registration has already been reviewed.',
                ]);
            }
            if ((int) $lockedRegistration->registered_by === (int) $reviewer->id) {
                throw ValidationException::withMessages([
                    'registration' => 'You cannot review an Employee Registration that you submitted.',
                ]);
            }

            $now = Carbon::now();
            $comments = trim((string) $reason);
            $employee = User::query()
                ->lockForUpdate()
                ->findOrFail($lockedRegistration->employee_user_id);

            if ($decision === 'REJECT') {
                $lockedRegistration->forceFill([
                    'status' => EmployeeRegistration::STATUS_REJECTED,
                    'reviewed_by' => $reviewer->id,
                    'reviewed_at' => $now,
                    'review_comments' => $comments,
                ])->save();

                AuditLog::query()->create([
                    'user_id' => $reviewer->id,
                    'action' => 'EMPLOYEE_REGISTRATION_REJECTED',
                    'module' => 'EMPLOYEE_REGISTRATION',
                    'description' => 'Employee registration '.$employee->employee_number
                        .' was rejected. Reason: '.$comments,
                    'target_type' => EmployeeRegistration::class,
                    'target_id' => $lockedRegistration->id,
                    'ip_address' => $ipAddress,
                ]);
                $this->notifications->createForUserWithSystemMessage(
                    $lockedRegistration->registeredBy,
                    'REQUEST_REJECTED',
                    'REQUEST_REJECTED',
                    [
                        'reference' => $employee->employee_number,
                        'reason' => $comments,
                    ],
                    EmployeeRegistration::class,
                    (int) $lockedRegistration->id
                );

                return [$lockedRegistration, null];
            }

            if ($employee->company_email !== null) {
                throw ValidationException::withMessages([
                    'employee' => 'A company email already exists for this registration; it will not be overwritten.',
                ]);
            }

            $companyEmail = $this->companyEmailGenerator->generate($employee);
            $employee->forceFill([
                'company_email' => $companyEmail,
                'company_email_recorded_by' => $reviewer->id,
                'company_email_recorded_at' => $now,
                'onboarding_status_id' => $this->lookupId(
                    'ONBOARDING_STATUS',
                    'PENDING_ACTIVATION'
                ),
            ])->save();
            $lockedRegistration->forceFill([
                'status' => EmployeeRegistration::STATUS_APPROVED,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $now,
                'review_comments' => $comments ?: null,
            ])->save();

            AuditLog::query()->create([
                'user_id' => $reviewer->id,
                'action' => 'EMPLOYEE_REGISTRATION_APPROVED',
                'module' => 'EMPLOYEE_REGISTRATION',
                'description' => 'Employee registration '.$employee->employee_number.' approved by IT.',
                'target_type' => EmployeeRegistration::class,
                'target_id' => $lockedRegistration->id,
                'ip_address' => $ipAddress,
            ]);
            $this->notifications->createForUserWithSystemMessage(
                $lockedRegistration->registeredBy,
                'REQUEST_APPROVED',
                'REQUEST_APPROVED',
                ['reference' => $employee->employee_number],
                EmployeeRegistration::class,
                (int) $lockedRegistration->id
            );
            AuditLog::query()->create([
                'user_id' => $reviewer->id,
                'action' => 'COMPANY_EMAIL_GENERATED',
                'module' => 'EMPLOYEE_REGISTRATION',
                'description' => 'Generated company email for employee '.$employee->employee_number.'.',
                'target_type' => User::class,
                'target_id' => $employee->id,
                'ip_address' => $ipAddress,
            ]);

            return [
                $lockedRegistration,
                $this->invitations->createForApprovedEmployee($employee, $reviewer),
            ];
        });

        if ($result[1]) {
            $this->invitations->send(
                (int) $result[1]['invitation']->id,
                $result[1]['token']
            );
        }

        return $result[0]->refresh();
    }

    public function resendInvitation(
        EmployeeRegistration $registration,
        User $actor,
        Role $selectedRole,
        string $ipAddress
    ): void {
        $this->authority->assertCanRegister($actor, $selectedRole);

        $delivery = DB::transaction(function () use (
            $registration,
            $actor,
            $selectedRole,
            $ipAddress
        ): array {
            DB::table('employee_registration_hr_assignment_state')
                ->where('id', 1)
                ->lockForUpdate()
                ->first();
            $this->authority->assertCanRegister($actor, $selectedRole);

            $lockedRegistration = EmployeeRegistration::query()
                ->lockForUpdate()
                ->findOrFail($registration->id);
            $employee = User::query()
                ->with('accountStatus')
                ->lockForUpdate()
                ->findOrFail($lockedRegistration->employee_user_id);

            if (
                $lockedRegistration->status !== EmployeeRegistration::STATUS_APPROVED
                || ! $employee->company_email
                || $employee->accountStatus?->value_code === 'ACTIVE'
            ) {
                throw ValidationException::withMessages([
                    'invitation' => 'Only approved employees who have not activated their account can receive a new invitation.',
                ]);
            }

            $delivery = $this->invitations->createForApprovedEmployee($employee, $actor);
            AuditLog::query()->create([
                'user_id' => $actor->id,
                'action' => 'EMPLOYEE_INVITATION_RESEND_REQUESTED',
                'module' => 'EMPLOYEE_REGISTRATION',
                'description' => 'A new activation invitation was requested for employee '
                    .$employee->employee_number.'.',
                'target_type' => EmployeeRegistration::class,
                'target_id' => $lockedRegistration->id,
                'ip_address' => $ipAddress,
            ]);

            return $delivery;
        });

        $this->invitations->send(
            (int) $delivery['invitation']->id,
            $delivery['token']
        );
    }

    private function lookupId(string $categoryCode, string $valueCode): int
    {
        $id = LookupValue::query()
            ->where('value_code', $valueCode)
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query
                ->where('category_code', $categoryCode)
                ->where('is_active', true))
            ->value('id');

        if (! $id) {
            throw new RuntimeException(
                "Required lookup value {$categoryCode}.{$valueCode} is missing or inactive."
            );
        }

        return (int) $id;
    }

    private function notifyRegistrationReviewers(
        User $employee,
        EmployeeRegistration $registration
    ): void {
        $reviewers = User::query()
            ->whereHas('roles', fn ($roles) => $roles
                ->where('roles.role_name', EmployeeRegistrationAuthority::IT_ROLE)
                ->where('roles.is_active', true)
                ->whereHas('permissions', fn ($permissions) => $permissions
                    ->where('permission_name', 'employee-registrations.review')))
            ->whereHas('accountStatus', fn ($status) => $status
                ->where('value_code', 'ACTIVE')
                ->where('is_active', true)
                ->whereHas('category', fn ($category) => $category
                    ->where('category_code', 'ACCOUNT_STATUS')
                    ->where('is_active', true)))
            ->whereDoesntHave('roles', fn ($roles) => $roles
                ->where('roles.role_name', 'System Administrator')
                ->where('roles.is_active', true))
            ->get();

        foreach ($reviewers as $reviewer) {
            $this->notifications->createForUser(
                $reviewer,
                'EMPLOYEE_REGISTERED',
                'Employee registration awaiting review',
                sprintf(
                    '%s (%s) is awaiting your Employee Registration review.',
                    $employee->name,
                    $employee->employee_number
                ),
                EmployeeRegistration::class,
                (int) $registration->id
            );
        }
    }
}
