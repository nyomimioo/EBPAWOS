<?php

namespace App\Console\Commands;

use App\Models\LookupCategory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class CreateSystemAdministrator extends Command
{
    ////admin@2026!
    //systemadmin@2026
    protected $signature = 'ebpawos:create-admin';

    protected $description = 'Create the initial EBPAWOS System Administrator account';

    public function handle(): int
    {
        // 1. Prevent creating another System Administrator.
        $adminRole = Role::where('role_name', 'System Administrator')->first();

        if (! $adminRole) {
            $this->components->error('System Administrator role was not found. Run the database seeders first.');

            return self::FAILURE;
        }

        if ($adminRole->users()->exists()) {
            $this->components->error('A System Administrator account already exists.');

            return self::FAILURE;
        }

        // 2. Collect account information.
        $name = $this->ask('Enter System Administrator name');
        $personalEmail = $this->ask('Enter personal email');
        $companyEmail = $this->ask('Enter company email (login email)');
        $employeeNumber = $this->ask('Enter employee number');

        // 3. Validate account information.
        $validator = Validator::make([
            'name' => $name,
            'personal_email' => $personalEmail,
            'company_email' => $companyEmail,
            'employee_number' => $employeeNumber,
        ], [
            'name' => ['required', 'string', 'max:150'],
            'personal_email' => ['required', 'email', 'max:255', 'unique:users,personal_email'],
            'company_email' => ['required', 'email', 'max:255', 'unique:users,company_email'],
            'employee_number' => ['required', 'string', 'max:50', 'unique:users,employee_number'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        // 4. Collect and validate password.
        $password = $this->secret('Enter password');
        $passwordConfirmation = $this->secret('Confirm password');

        if ($password !== $passwordConfirmation) {
            $this->components->error('Password confirmation does not match.');

            return self::FAILURE;
        }

        $passwordValidator = Validator::make(
            ['password' => $password],
            ['password' => ['required', 'string', Password::min(12)]]
        );

        if ($passwordValidator->fails()) {
            foreach ($passwordValidator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use (
                $adminRole,
                $name,
                $personalEmail,
                $companyEmail,
                $employeeNumber,
                $password
            ) {
                // 5. Retrieve ACTIVE account status.
                $accountStatus = LookupCategory::where('category_code', 'ACCOUNT_STATUS')
                    ->firstOrFail()
                    ->values()
                    ->where('value_code', 'ACTIVE')
                    ->firstOrFail();

                // 6. Retrieve ACTIVE onboarding status.
                $onboardingStatus = LookupCategory::where('category_code', 'ONBOARDING_STATUS')
                    ->firstOrFail()
                    ->values()
                    ->where('value_code', 'ACTIVE')
                    ->firstOrFail();

                // 7. Create System Administrator account.
                $user = User::create([
                    'name' => $name,
                    'personal_email' => $personalEmail,
                    'company_email' => $companyEmail,
                    'employee_number' => $employeeNumber,
                    'department_id' => null,
                    'account_status_id' => $accountStatus->id,
                    'onboarding_status_id' => $onboardingStatus->id,
                    'must_change_password' => true,
                    'password' => $password,
                ]);

                // 8. Assign System Administrator role.
                $user->roles()->attach($adminRole->id, [
                    'assigned_at' => now(),
                ]);
            });

            $this->components->info('System Administrator account created successfully.');

            return self::SUCCESS;

        } catch (\Throwable $exception) {
            report($exception);

            $this->components->error(
                'Unable to create System Administrator account. Please check the application logs.'
            );

            return self::FAILURE;
        }
    }
}
