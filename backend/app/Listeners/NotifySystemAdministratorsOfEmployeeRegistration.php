<?php

namespace App\Listeners;

use App\Contracts\NotificationServiceInterface;
use App\Events\EmployeeRegistered;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class NotifySystemAdministratorsOfEmployeeRegistration
{
    public function __construct(
        private NotificationServiceInterface $notificationService
    ) {}

    public function handle(EmployeeRegistered $event): void
    {
        $employee = User::query()->findOrFail($event->employeeId);

        $administratorRole = Role::query()
            ->where('role_name', 'System Administrator')
            ->first();

        if (!$administratorRole) {
            throw new RuntimeException(
                'The System Administrator role is missing; employee registration notification cannot be delivered.'
            );
        }

        $recipients = $administratorRole->users()
            ->whereHas('accountStatus', fn ($query) => $query
                ->where('value_code', 'ACTIVE')
                ->whereHas('category', fn ($categoryQuery) => $categoryQuery
                    ->where('category_code', 'ACCOUNT_STATUS')))
            ->get();

        if ($recipients->isEmpty()) {
            Log::warning(
                'Employee registration notification has no System Administrator recipients.',
                ['employee_id' => $employee->id]
            );

            return;
        }

        foreach ($recipients as $recipient) {
            $this->notificationService->createForUser(
                $recipient,
                'EMPLOYEE_REGISTERED',
                'New employee registered',
                sprintf(
                    '%s (%s) is registered and awaiting company email setup.',
                    $employee->name,
                    $employee->employee_number
                ),
                User::class,
                (int) $employee->id
            );
        }
    }
}
