<?php

namespace Tests\Feature;

use App\Mail\EmployeeActivationInvitation;
use App\Models\EmployeeRegistration;
use App\Models\User;
use App\Services\EmployeeInvitationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EmployeeInvitationActivationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        $this->createSchema();
        $this->createRecords();
    }

    public function test_activation_assigns_all_active_position_roles_except_system_administrator(): void
    {
        $token = 'one-time-test-token';
        $this->createInvitation($token, now()->addHour());

        $employee = app(EmployeeInvitationService::class)->activate(
            $token,
            'Secure-Test-Password-92!'
        );

        $this->assertSame('ACTIVE', $employee->accountStatus->value_code);
        $this->assertFalse($employee->must_change_password);
        $this->assertTrue($employee->roles()->where('role_name', 'Employee/Requester')->exists());
        $this->assertTrue($employee->roles()->where('role_name', 'Department Manager')->exists());
        $this->assertFalse($employee->roles()->where('role_name', 'System Administrator')->exists());
        $this->assertFalse($employee->roles()->where('role_name', 'Inactive Role')->exists());
        $this->assertSame(2, DB::table('user_role_assignment_sources')
            ->where('user_id', $employee->id)
            ->where('source_type', 'POSITION')
            ->count());
        $this->assertSame(
            EmployeeRegistration::STATUS_ACTIVATED,
            EmployeeRegistration::query()->value('status')
        );
        $this->assertNotNull(DB::table('employee_invitations')->value('activated_at'));
        $this->assertSame(1, DB::table('audit_logs')
            ->where('action', 'EMPLOYEE_ACCOUNT_ACTIVATED')
            ->count());

        try {
            app(EmployeeInvitationService::class)->activate(
                $token,
                'Secure-Test-Password-92!'
            );
            $this->fail('An activated invitation must not be reusable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('invitation', $exception->errors());
        }
    }

    public function test_activation_fails_when_position_has_no_active_non_admin_roles(): void
    {
        DB::table('position_role')->where('role_id', '!=', 2)->delete();
        $this->createInvitation('no-assignable-role-token', now()->addHour());

        try {
            app(EmployeeInvitationService::class)->activate(
                'no-assignable-role-token',
                'Secure-Test-Password-92!'
            );
            $this->fail('A position without assignable roles must not activate.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('invitation', $exception->errors());
        }

        $this->assertSame('INACTIVE', User::query()->findOrFail(1)->accountStatus->value_code);
        $this->assertSame(0, DB::table('role_user')->count());
    }

    public function test_expired_invitation_cannot_activate_employee(): void
    {
        $token = 'expired-test-token';
        $this->createInvitation($token, now()->subSecond());

        try {
            app(EmployeeInvitationService::class)->activate(
                $token,
                'Secure-Test-Password-92!'
            );
            $this->fail('An expired invitation must not activate an account.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('invitation', $exception->errors());
        }

        $this->assertSame('INACTIVE', User::query()->findOrFail(1)->accountStatus->value_code);
        $this->assertSame(0, DB::table('role_user')->count());
    }

    public function test_inactive_employee_cannot_authenticate_before_activation(): void
    {
        config(['services.recaptcha.secret_key' => 'test-secret']);
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response([
                'success' => true,
                'score' => 0.9,
                'action' => 'login',
            ]),
        ]);

        $this->post(route('login.store'), [
            'company_email' => 'new.employee.000071@ebpawos.com',
            'password' => 'temporary',
            'g-recaptcha-response' => 'test-token',
        ])->assertSessionHasErrors('company_email');

        $this->assertGuest();
    }

    public function test_invitation_is_sent_to_the_personal_email_address(): void
    {
        Mail::fake();
        $token = 'mail-delivery-test-token';
        DB::table('employee_invitations')->insert([
            'user_id' => 1,
            'token_hash' => hash('sha256', $token),
            'recipient_email' => 'employee.personal@example.test',
            'sent_by' => 2,
            'invitation_status_id' => 6,
            'sent_at' => null,
            'expires_at' => now()->addDay(),
            'activated_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invitationId = (int) DB::table('employee_invitations')->value('id');

        app(EmployeeInvitationService::class)->send($invitationId, $token);

        Mail::assertSent(
            EmployeeActivationInvitation::class,
            fn (EmployeeActivationInvitation $mail): bool => $mail->hasTo('employee.personal@example.test')
        );
        $this->assertSame(
            'SENT',
            DB::table('lookup_values')
                ->where('id', DB::table('employee_invitations')
                    ->where('id', $invitationId)
                    ->value('invitation_status_id'))
                ->value('value_code')
        );
    }

    public function test_created_invitation_stores_a_hash_and_expires_after_24_hours(): void
    {
        $now = now();
        $delivery = app(EmployeeInvitationService::class)->createForApprovedEmployee(
            User::query()->findOrFail(1),
            User::query()->findOrFail(2)
        );
        $invitation = $delivery['invitation'];

        $this->assertSame(
            hash('sha256', $delivery['token']),
            $invitation->token_hash
        );
        $this->assertNotSame($delivery['token'], $invitation->token_hash);
        $this->assertSame(
            $now->copy()->addHours(24)->format('Y-m-d H:i:s'),
            $invitation->expires_at->format('Y-m-d H:i:s')
        );
        $this->assertSame(
            'employee.personal@example.test',
            $invitation->recipient_email
        );
    }

    private function createInvitation(string $token, $expiresAt): void
    {
        DB::table('employee_invitations')->insert([
            'user_id' => 1,
            'token_hash' => hash('sha256', $token),
            'recipient_email' => 'employee.personal@example.test',
            'sent_by' => 2,
            'invitation_status_id' => 4,
            'sent_at' => now(),
            'expires_at' => $expiresAt,
            'activated_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('category_code');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('employee_number')->nullable();
            $table->string('personal_email')->nullable();
            $table->string('company_email')->nullable();
            $table->unsignedBigInteger('position_id')->nullable();
            $table->unsignedInteger('account_status_id')->nullable();
            $table->unsignedInteger('onboarding_status_id')->nullable();
            $table->boolean('must_change_password')->default(true);
            $table->string('password')->nullable();
            $table->unsignedBigInteger('company_email_recorded_by')->nullable();
            $table->dateTime('company_email_recorded_at')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('position_role', function (Blueprint $table): void {
            $table->unsignedBigInteger('position_id');
            $table->unsignedInteger('role_id');
            $table->dateTime('assigned_at')->nullable();
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->dateTime('assigned_at')->nullable();
        });
        Schema::create('user_role_assignment_sources', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->string('source_type');
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('assigned_by');
            $table->dateTime('assigned_at');
            $table->timestamps();
        });
        Schema::create('positions', function (Blueprint $table): void {
            $table->id();
            $table->string('position_name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('employee_registrations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_user_id');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('employee_invitations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('token_hash')->unique();
            $table->string('recipient_email');
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->unsignedInteger('invitation_status_id');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('activated_at')->nullable();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('module');
            $table->text('description');
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
    }

    private function createRecords(): void
    {
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'ACCOUNT_STATUS', 'is_active' => true],
            ['id' => 2, 'category_code' => 'ONBOARDING_STATUS', 'is_active' => true],
            ['id' => 3, 'category_code' => 'INVITATION_STATUS', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'INACTIVE', 'is_active' => true],
            ['id' => 2, 'category_id' => 1, 'value_code' => 'ACTIVE', 'is_active' => true],
            ['id' => 3, 'category_id' => 2, 'value_code' => 'ACTIVE', 'is_active' => true],
            ['id' => 9, 'category_id' => 2, 'value_code' => 'INVITATION_SENT', 'is_active' => true],
            ['id' => 4, 'category_id' => 3, 'value_code' => 'SENT', 'is_active' => true],
            ['id' => 5, 'category_id' => 3, 'value_code' => 'ACTIVATED', 'is_active' => true],
            ['id' => 6, 'category_id' => 3, 'value_code' => 'PENDING', 'is_active' => true],
            ['id' => 7, 'category_id' => 3, 'value_code' => 'REVOKED', 'is_active' => true],
            ['id' => 8, 'category_id' => 3, 'value_code' => 'FAILED', 'is_active' => true],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'Employee/Requester', 'is_active' => true],
            ['id' => 2, 'role_name' => 'System Administrator', 'is_active' => true],
            ['id' => 3, 'role_name' => 'Department Manager', 'is_active' => true],
            ['id' => 4, 'role_name' => 'Inactive Role', 'is_active' => false],
        ]);
        DB::table('positions')->insert([
            'id' => 1,
            'position_name' => 'Employee',
            'is_active' => true,
        ]);
        DB::table('position_role')->insert([
            ['position_id' => 1, 'role_id' => 1, 'assigned_at' => now()],
            ['position_id' => 1, 'role_id' => 2, 'assigned_at' => now()],
            ['position_id' => 1, 'role_id' => 3, 'assigned_at' => now()],
            ['position_id' => 1, 'role_id' => 4, 'assigned_at' => now()],
        ]);
        DB::table('users')->insert([
            'id' => 1,
            'name' => 'New Employee',
            'employee_number' => 'EMP-000071',
            'personal_email' => 'employee.personal@example.test',
            'company_email' => 'new.employee.000071@ebpawos.com',
            'position_id' => 1,
            'account_status_id' => 1,
            'onboarding_status_id' => 3,
            'must_change_password' => true,
            'password' => bcrypt('temporary'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('users')->insert([
            'id' => 2,
            'name' => 'Reviewer',
            'employee_number' => 'EMP-000002',
            'personal_email' => 'reviewer@example.test',
            'position_id' => 1,
            'account_status_id' => 2,
            'onboarding_status_id' => 3,
            'must_change_password' => false,
            'password' => bcrypt('temporary'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_registrations')->insert([
            'employee_user_id' => 1,
            'status' => EmployeeRegistration::STATUS_APPROVED,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
