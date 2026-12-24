<?php

namespace App\Services;

use App\Contracts\UserRepositoryInterface;
use App\Mail\EmployeeActivationInvitation;
use App\Models\AuditLog;
use App\Models\EmployeeInvitation;
use App\Models\EmployeeRegistration;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmployeeInvitationService
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository
    ) {}

    /**
     * @return array{invitation:EmployeeInvitation,token:string}
     */
    public function createForApprovedEmployee(User $employee, ?User $sentBy): array
    {
        $registration = EmployeeRegistration::query()
            ->where('employee_user_id', $employee->id)
            ->where('status', EmployeeRegistration::STATUS_APPROVED)
            ->lockForUpdate()
            ->first();

        if (
            ! $registration
            || ! $employee->company_email
            || ! $employee->personal_email
            || $employee->accountStatus?->value_code === 'ACTIVE'
        ) {
            throw ValidationException::withMessages([
                'invitation' => 'Only an IT-approved employee without an active account can receive an invitation.',
            ]);
        }

        $pendingStatusId = $this->lookupId('INVITATION_STATUS', 'PENDING');
        $revokedStatusId = $this->lookupId('INVITATION_STATUS', 'REVOKED');
        $employee->employeeInvitations()
            ->whereIn('invitation_status_id', [
                $pendingStatusId,
                $this->lookupId('INVITATION_STATUS', 'SENT'),
            ])
            ->lockForUpdate()
            ->get()
            ->each(fn (EmployeeInvitation $oldInvitation) => $oldInvitation
                ->forceFill(['invitation_status_id' => $revokedStatusId])
                ->save());

        $token = bin2hex(random_bytes(32));
        $expiresAt = Carbon::now()->addHours(24);
        $invitation = EmployeeInvitation::query()->create([
            'user_id' => $employee->id,
            'token_hash' => hash('sha256', $token),
            'recipient_email' => $employee->personal_email,
            'sent_by' => $sentBy?->id,
            'invitation_status_id' => $pendingStatusId,
            'sent_at' => null,
            'expires_at' => $expiresAt,
        ]);

        $this->audit(
            $sentBy,
            'EMPLOYEE_INVITATION_CREATED',
            'Activation invitation created for employee '.$employee->employee_number.'.',
            $invitation
        );

        return ['invitation' => $invitation, 'token' => $token];
    }

    public function send(int $invitationId, string $token): void
    {
        $invitation = EmployeeInvitation::query()
            ->with('user')
            ->findOrFail($invitationId);
        if (! hash_equals($invitation->token_hash, hash('sha256', $token))) {
            throw ValidationException::withMessages([
                'invitation' => 'The activation invitation is no longer available.',
            ]);
        }

        try {
            Mail::to($invitation->recipient_email)->send(
                new EmployeeActivationInvitation(
                    $invitation->user,
                    $token,
                    $invitation->expires_at
                )
            );
        } catch (TransportExceptionInterface $exception) {
            $invitation->forceFill([
                'invitation_status_id' => $this->lookupId('INVITATION_STATUS', 'FAILED'),
            ])->save();
            $invitation->user->forceFill([
                'onboarding_status_id' => $this->lookupId(
                    'ONBOARDING_STATUS',
                    'PENDING_ACTIVATION'
                ),
            ])->save();
            $this->audit(
                null,
                'EMPLOYEE_INVITATION_DELIVERY_FAILED',
                'Activation invitation delivery failed for employee '.$invitation->user->employee_number.'.',
                $invitation
            );

            throw $exception;
        }

        $invitation->forceFill([
            'invitation_status_id' => $this->lookupId('INVITATION_STATUS', 'SENT'),
            'sent_at' => Carbon::now(),
        ])->save();
        $invitation->user->forceFill([
            'onboarding_status_id' => $this->lookupId('ONBOARDING_STATUS', 'INVITATION_SENT'),
        ])->save();
        $this->audit(
            $invitation->sentBy,
            'EMPLOYEE_INVITATION_SENT',
            'Activation invitation sent to the employee personal email address.',
            $invitation
        );
    }

    public function findForActivation(string $token): ?EmployeeInvitation
    {
        $invitation = EmployeeInvitation::query()
            ->with(['user.accountStatus', 'user.employeeRegistration'])
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if (
            ! $invitation
            || $invitation->invitationStatus?->value_code !== 'SENT'
            || $invitation->activated_at !== null
            || ! $invitation->expires_at->isFuture()
            || $invitation->user?->employeeRegistration?->status
                !== EmployeeRegistration::STATUS_APPROVED
            || $invitation->user?->accountStatus?->value_code === 'ACTIVE'
            || Str::lower((string) $invitation->recipient_email)
                !== Str::lower((string) $invitation->user?->personal_email)
        ) {
            return null;
        }

        return $invitation;
    }

    public function isExpiredActivationToken(string $token): bool
    {
        $invitation = EmployeeInvitation::query()
            ->with(['user.employeeRegistration'])
            ->where('token_hash', hash('sha256', $token))
            ->first();

        return $invitation !== null
            && $invitation->invitationStatus?->value_code === 'SENT'
            && $invitation->activated_at === null
            && ! $invitation->expires_at->isFuture()
            && $invitation->user?->employeeRegistration?->status
                === EmployeeRegistration::STATUS_APPROVED
            && Str::lower((string) $invitation->recipient_email)
                === Str::lower((string) $invitation->user?->personal_email);
    }

    public function activate(string $token, string $password): User
    {
        return DB::transaction(function () use ($token, $password): User {
            $invitation = EmployeeInvitation::query()
                ->lockForUpdate()
                ->where('token_hash', hash('sha256', $token))
                ->first();
            $sentStatusId = $this->lookupId('INVITATION_STATUS', 'SENT');

            if (
                ! $invitation
                || (int) $invitation->invitation_status_id !== $sentStatusId
                || $invitation->activated_at !== null
                || ! $invitation->expires_at->isFuture()
            ) {
                throw ValidationException::withMessages([
                    'invitation' => 'This invitation is invalid, expired, or has already been used.',
                ]);
            }

            $employee = User::query()
                ->with('accountStatus')
                ->lockForUpdate()
                ->findOrFail($invitation->user_id);
            $registration = EmployeeRegistration::query()
                ->lockForUpdate()
                ->where('employee_user_id', $employee->id)
                ->first();

            if (
                ! $registration
                || $registration->status !== EmployeeRegistration::STATUS_APPROVED
                || ! $employee->company_email
                || ! $employee->personal_email
                || Str::lower((string) $invitation->recipient_email)
                    !== Str::lower((string) $employee->personal_email)
                || $employee->accountStatus?->value_code === 'ACTIVE'
            ) {
                throw ValidationException::withMessages([
                    'invitation' => 'This employee registration is not eligible for activation.',
                ]);
            }

            $position = Position::query()
                ->whereKey($employee->position_id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();
            $roles = $position
                ? $position->roles()
                    ->where('roles.is_active', true)
                    ->where('roles.role_name', '!=', 'System Administrator')
                    ->orderBy('roles.id')
                    ->get()
                : collect();

            if ($roles->isEmpty()) {
                throw ValidationException::withMessages([
                    'invitation' => 'The employee position has no active assignable roles.',
                ]);
            }

            $employee->forceFill([
                'password' => $password,
                'must_change_password' => false,
                'account_status_id' => $this->lookupId('ACCOUNT_STATUS', 'ACTIVE'),
                'onboarding_status_id' => $this->lookupId('ONBOARDING_STATUS', 'ACTIVE'),
            ])->save();
            $this->userRepository->assignRolesFromPosition(
                $employee,
                $position,
                $roles,
                $employee
            );
            foreach ($roles as $role) {
                $this->audit(
                    $employee,
                    'USER_ROLE_ASSIGNED',
                    sprintf(
                        'Role "%s" assigned from position "%s" when the employee activated.',
                        $role->role_name,
                        $position->position_name
                    ),
                    $employee
                );
            }

            $now = Carbon::now();
            $invitation->forceFill([
                'invitation_status_id' => $this->lookupId('INVITATION_STATUS', 'ACTIVATED'),
                'activated_at' => $now,
            ])->save();
            $employee->employeeInvitations()
                ->whereKeyNot($invitation->id)
                ->whereIn('invitation_status_id', [
                    $this->lookupId('INVITATION_STATUS', 'PENDING'),
                    $sentStatusId,
                ])
                ->update([
                    'invitation_status_id' => $this->lookupId('INVITATION_STATUS', 'REVOKED'),
                    'updated_at' => $now,
                ]);
            $registration->forceFill([
                'status' => EmployeeRegistration::STATUS_ACTIVATED,
            ])->save();

            $this->audit(
                $employee,
                'EMPLOYEE_ACCOUNT_ACTIVATED',
                'Employee activated account '.$employee->employee_number.'.',
                $registration
            );

            return $employee->fresh(['accountStatus']);
        });
    }

    public function requestResend(string $token, ?string $ipAddress = null): void
    {
        $tokenHash = hash('sha256', $token);
        $invitation = EmployeeInvitation::query()
            ->with('user.employeeRegistration')
            ->where('token_hash', $tokenHash)
            ->first();
        $registration = $invitation?->user?->employeeRegistration;
        $eligible = $invitation !== null
            && $invitation->invitationStatus?->value_code === 'SENT'
            && $invitation->activated_at === null
            && ! $invitation->expires_at->isFuture()
            && $registration?->status === EmployeeRegistration::STATUS_APPROVED
            && Str::lower((string) $invitation->recipient_email)
                === Str::lower((string) $invitation->user?->personal_email);

        $this->audit(
            null,
            'EMPLOYEE_INVITATION_RESEND_REQUESTED',
            'An invitation resend was requested.',
            $registration ?? $invitation,
            $ipAddress
        );

        if (! $eligible || ! $registration) {
            return;
        }

        $delivery = DB::transaction(function () use ($registration): array {
            $lockedRegistration = EmployeeRegistration::query()
                ->lockForUpdate()
                ->findOrFail($registration->id);
            $employee = User::query()
                ->lockForUpdate()
                ->findOrFail($lockedRegistration->employee_user_id);
            if (
                $lockedRegistration->status !== EmployeeRegistration::STATUS_APPROVED
                || $employee->accountStatus?->value_code === 'ACTIVE'
            ) {
                return [];
            }

            $expiredStatusId = $this->lookupId('INVITATION_STATUS', 'EXPIRED');
            $this->audit(
                null,
                'EMPLOYEE_INVITATION_EXPIRED',
                'An activation invitation expired.',
                $lockedRegistration
            );
            $invitation = EmployeeInvitation::query()
                ->where('user_id', $employee->id)
                ->where('invitation_status_id', $this->lookupId('INVITATION_STATUS', 'SENT'))
                ->where('expires_at', '<=', Carbon::now())
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();
            if (! $invitation) {
                return [];
            }
            $invitation->forceFill(['invitation_status_id' => $expiredStatusId])->save();

            return $this->createForApprovedEmployee($employee, null);
        });

        if ($delivery !== []) {
            DB::afterCommit(fn () => $this->send(
                (int) $delivery['invitation']->id,
                $delivery['token']
            ));
        }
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
            throw new \RuntimeException(
                "Required lookup value {$categoryCode}.{$valueCode} is missing or inactive."
            );
        }

        return (int) $id;
    }

    private function audit(
        ?User $actor,
        string $action,
        string $description,
        EmployeeInvitation|EmployeeRegistration|User|null $target,
        ?string $ipAddress = null
    ): void {
        AuditLog::query()->create([
            'user_id' => $actor?->id,
            'action' => $action,
            'module' => 'EMPLOYEE_REGISTRATION',
            'description' => $description,
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target?->getKey(),
            'ip_address' => $ipAddress,
        ]);
    }
}
