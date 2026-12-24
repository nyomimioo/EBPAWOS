<?php

namespace Tests\Feature;

use App\Contracts\NotificationServiceInterface;
use App\Models\EmployeeRegistration;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\CompanyEmailGeneratorService;
use App\Services\EmployeeInvitationService;
use App\Services\EmployeeRegistrationAuthority;
use App\Services\EmployeeRegistrationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class EmployeeRegistrationServiceTest extends TestCase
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

    public function test_registration_is_independent_of_request_types_and_workflows(): void
    {
        $authority = Mockery::mock(EmployeeRegistrationAuthority::class);
        $authority->shouldReceive('assertCanRegister')->twice();
        $notifications = Mockery::mock(NotificationServiceInterface::class);
        $notifications->shouldReceive('createForUserWithSystemMessage')
            ->once()
            ->andReturn(new Notification);

        $registration = $this->service($authority, $notifications)->register(
            [
                'name' => 'New Employee',
                'personal_email' => 'new.employee@example.test',
                'department_id' => 1,
                'position_id' => 1,
            ],
            User::query()->findOrFail(1),
            Role::query()->findOrFail(1),
            '127.0.0.1'
        );

        $this->assertSame('EMP-000071', $registration->employee->employee_number);
        $this->assertSame('PENDING_IT_REVIEW', $registration->status);
        $this->assertFalse(Schema::hasColumn('employee_registrations', 'request_id'));
        $this->assertFalse(Schema::hasTable('requests'));
        $this->assertFalse(Schema::hasTable('request_types'));
        $this->assertFalse(Schema::hasTable('workflow_steps'));
        $this->assertSame('INACTIVE', $registration->employee->accountStatus->value_code);
        $this->assertSame(0, $registration->employee->roles()->count());
        $this->assertSame(0, DB::table('employee_invitations')->count());
    }

    public function test_registration_accepts_a_position_mapped_to_a_non_requester_role(): void
    {
        DB::table('roles')->insert([
            'id' => 3,
            'role_name' => 'Department Manager',
            'is_active' => true,
        ]);
        DB::table('position_role')->delete();
        DB::table('position_role')->insert([
            'position_id' => 1,
            'role_id' => 3,
            'assigned_at' => now(),
        ]);

        $authority = Mockery::mock(EmployeeRegistrationAuthority::class);
        $authority->shouldReceive('assertCanRegister')->twice();
        $notifications = Mockery::mock(NotificationServiceInterface::class);
        $notifications->shouldReceive('createForUserWithSystemMessage')
            ->once()
            ->andReturn(new Notification);

        $registration = $this->service($authority, $notifications)->register(
            [
                'name' => 'New Department Manager',
                'personal_email' => 'new.manager@example.test',
                'department_id' => 1,
                'position_id' => 1,
            ],
            User::query()->findOrFail(1),
            Role::query()->findOrFail(1),
            '127.0.0.1'
        );

        $this->assertSame(EmployeeRegistration::STATUS_PENDING_IT_REVIEW, $registration->status);
        $this->assertSame(1, (int) $registration->position_id);
        $this->assertSame(0, $registration->employee->roles()->count());
    }

    public function test_registration_notifies_active_it_reviewers_with_the_review_authority(): void
    {
        $reviewerRoleId = (int) DB::table('roles')->insertGetId([
            'role_name' => 'IT Officer',
            'is_active' => true,
        ]);
        $reviewer = User::query()->create([
            'name' => 'IT Reviewer',
            'personal_email' => 'reviewer@example.test',
            'account_status_id' => 1,
        ]);
        DB::table('role_user')->insert([
            'user_id' => $reviewer->id,
            'role_id' => $reviewerRoleId,
            'assigned_at' => now(),
        ]);
        $permissionId = (int) DB::table('permissions')->insertGetId([
            'permission_name' => 'employee-registrations.review',
        ]);
        DB::table('permission_role')->insert([
            'permission_id' => $permissionId,
            'role_id' => $reviewerRoleId,
        ]);

        $unprivilegedRoleId = (int) DB::table('roles')->insertGetId([
            'role_name' => 'IT Officer',
            'is_active' => true,
        ]);
        $unprivilegedReviewer = User::query()->create([
            'name' => 'IT Officer Without Registration Review',
            'account_status_id' => 1,
        ]);
        DB::table('role_user')->insert([
            'user_id' => $unprivilegedReviewer->id,
            'role_id' => $unprivilegedRoleId,
            'assigned_at' => now(),
        ]);

        $inactiveRoleId = (int) DB::table('roles')->insertGetId([
            'role_name' => 'IT Officer',
            'is_active' => true,
        ]);
        $inactiveReviewer = User::query()->create([
            'name' => 'Inactive IT Reviewer',
            'account_status_id' => 2,
        ]);
        DB::table('role_user')->insert([
            'user_id' => $inactiveReviewer->id,
            'role_id' => $inactiveRoleId,
            'assigned_at' => now(),
        ]);
        DB::table('permission_role')->insert([
            'permission_id' => $permissionId,
            'role_id' => $inactiveRoleId,
        ]);

        $adminReviewRoleId = (int) DB::table('roles')->insertGetId([
            'role_name' => 'IT Officer',
            'is_active' => true,
        ]);
        $adminRoleId = (int) DB::table('roles')->insertGetId([
            'role_name' => 'System Administrator',
            'is_active' => true,
        ]);
        $adminReviewer = User::query()->create([
            'name' => 'System Administrator and IT Officer',
            'account_status_id' => 1,
        ]);
        DB::table('role_user')->insert([
            [
                'user_id' => $adminReviewer->id,
                'role_id' => $adminReviewRoleId,
                'assigned_at' => now(),
            ],
            [
                'user_id' => $adminReviewer->id,
                'role_id' => $adminRoleId,
                'assigned_at' => now(),
            ],
        ]);
        DB::table('permission_role')->insert([
            'permission_id' => $permissionId,
            'role_id' => $adminReviewRoleId,
        ]);

        $authority = Mockery::mock(EmployeeRegistrationAuthority::class);
        $authority->shouldReceive('assertCanRegister')->twice();
        $notifications = Mockery::mock(NotificationServiceInterface::class);
        $notifications->shouldReceive('createForUserWithSystemMessage')
            ->once()
            ->andReturn(new Notification);
        $notifications->shouldReceive('createForUser')
            ->once()
            ->withArgs(function (
                User $recipient,
                string $type,
                string $title,
                string $message,
                ?string $relatedType,
                ?int $relatedId
            ) use ($reviewer): bool {
                return (int) $recipient->id === (int) $reviewer->id
                    && $type === 'EMPLOYEE_REGISTERED'
                    && $title === 'Employee registration awaiting review'
                    && str_contains($message, 'EMP-000071')
                    && $relatedType === EmployeeRegistration::class
                    && $relatedId === 1;
            })
            ->andReturn(new Notification);

        $registration = $this->service($authority, $notifications)->register(
            [
                'name' => 'New Employee',
                'personal_email' => 'new.employee@example.test',
                'department_id' => 1,
                'position_id' => 1,
            ],
            User::query()->findOrFail(1),
            Role::query()->findOrFail(1),
            '127.0.0.1'
        );

        $this->assertSame(EmployeeRegistration::STATUS_PENDING_IT_REVIEW, $registration->status);
    }

    public function test_existing_pending_registration_is_not_silently_reassigned_or_duplicated(): void
    {
        $authority = Mockery::mock(EmployeeRegistrationAuthority::class);
        $authority->shouldReceive('assertCanRegister')->times(4);
        $notifications = Mockery::mock(NotificationServiceInterface::class);
        $notifications->shouldReceive('createForUserWithSystemMessage')
            ->once()
            ->andReturn(new Notification);
        $service = $this->service($authority, $notifications);
        $input = [
            'name' => 'New Employee',
            'personal_email' => 'new.employee@example.test',
            'department_id' => 1,
            'position_id' => 1,
        ];

        $service->register(
            $input,
            User::query()->findOrFail(1),
            Role::query()->findOrFail(1),
            '127.0.0.1'
        );

        try {
            $service->register(
                $input,
                User::query()->findOrFail(1),
                Role::query()->findOrFail(1),
                '127.0.0.1'
            );
            $this->fail('A pending registration must not be silently replaced or duplicated.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('personal_email', $exception->errors());
        }

        $this->assertSame(1, DB::table('employee_registrations')->count());
        $this->assertSame(2, User::query()->count());
    }

    public function test_submitter_cannot_review_own_registration(): void
    {
        $registration = $this->createPendingRegistration();
        $authority = Mockery::mock(EmployeeRegistrationAuthority::class);
        $authority->shouldReceive('assertCanReview')->twice();
        $notifications = Mockery::mock(NotificationServiceInterface::class);
        $notifications->shouldNotReceive('createForUserWithSystemMessage');

        try {
            $this->service($authority, $notifications)->review(
                $registration,
                'APPROVE',
                null,
                User::query()->findOrFail(1),
                Role::query()->findOrFail(1),
                '127.0.0.1'
            );
            $this->fail('A submitter must not review their own registration.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('registration', $exception->errors());
        }

        $this->assertSame(
            EmployeeRegistration::STATUS_PENDING_IT_REVIEW,
            $registration->fresh()->status
        );
    }

    public function test_rejection_records_reviewer_reason_and_decision_time(): void
    {
        $registration = $this->createPendingRegistration();
        $authority = Mockery::mock(EmployeeRegistrationAuthority::class);
        $authority->shouldReceive('assertCanReview')->twice();
        $notifications = Mockery::mock(NotificationServiceInterface::class);
        $notifications->shouldReceive('createForUserWithSystemMessage')
            ->once()
            ->andReturn(new Notification);

        $reviewer = User::query()->create([
            'name' => 'Independent IT Reviewer',
            'employee_number' => 'EMP-000072',
            'personal_email' => 'reviewer@example.test',
            'account_status_id' => 1,
        ]);
        $reviewed = $this->service($authority, $notifications)->review(
            $registration,
            'REJECT',
            'Missing required employee information.',
            $reviewer,
            Role::query()->findOrFail(1),
            '127.0.0.1'
        );

        $this->assertSame(EmployeeRegistration::STATUS_REJECTED, $reviewed->status);
        $this->assertSame((int) $reviewer->id, (int) $reviewed->reviewed_by);
        $this->assertSame(
            'Missing required employee information.',
            $reviewed->review_comments
        );
        $this->assertNotNull($reviewed->reviewed_at);
        $this->assertSame(0, DB::table('employee_invitations')->count());
    }

    private function createPendingRegistration(): EmployeeRegistration
    {
        $employee = User::query()->create([
            'name' => 'Registration Candidate',
            'employee_number' => 'EMP-000071',
            'personal_email' => 'candidate@example.test',
            'department_id' => 1,
            'position_id' => 1,
            'account_status_id' => 2,
            'onboarding_status_id' => 3,
        ]);

        return EmployeeRegistration::query()->create([
            'employee_user_id' => $employee->id,
            'registered_by' => 1,
            'department_id' => 1,
            'position_id' => 1,
            'status' => EmployeeRegistration::STATUS_PENDING_IT_REVIEW,
            'submitted_at' => now(),
        ]);
    }

    private function service(
        EmployeeRegistrationAuthority $authority,
        NotificationServiceInterface $notifications
    ): EmployeeRegistrationService {
        $users = app(UserRepository::class);

        return new EmployeeRegistrationService(
            $users,
            $authority,
            new CompanyEmailGeneratorService,
            new EmployeeInvitationService($users),
            $notifications
        );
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
            $table->string('employee_number')->nullable()->unique();
            $table->string('personal_email')->nullable();
            $table->string('company_email')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('position_id')->nullable();
            $table->unsignedInteger('account_status_id')->nullable();
            $table->unsignedInteger('onboarding_status_id')->nullable();
            $table->boolean('must_change_password')->default(true);
            $table->string('password')->nullable();
            $table->unsignedBigInteger('registered_by')->nullable();
            $table->timestamps();
        });
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('merged_into_department_id')->nullable();
        });
        Schema::create('positions', function (Blueprint $table): void {
            $table->id();
            $table->string('position_name');
            $table->unsignedBigInteger('department_id');
            $table->boolean('is_active')->default(true);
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
        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name');
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('permission_id');
            $table->unsignedInteger('role_id');
        });
        Schema::create('employee_registrations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_user_id');
            $table->unsignedBigInteger('registered_by');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('position_id');
            $table->string('status');
            $table->text('registration_notes')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_comments')->nullable();
            $table->dateTime('submitted_at');
            $table->timestamps();
        });
        Schema::create('employee_registration_hr_assignment_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('current_assignment_id')->nullable();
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
        Schema::create('employee_invitations', function (Blueprint $table): void {
            $table->id();
        });
    }

    private function createRecords(): void
    {
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'ACCOUNT_STATUS', 'is_active' => true],
            ['id' => 2, 'category_code' => 'ONBOARDING_STATUS', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'ACTIVE', 'is_active' => true],
            ['id' => 2, 'category_id' => 1, 'value_code' => 'INACTIVE', 'is_active' => true],
            ['id' => 3, 'category_id' => 2, 'value_code' => 'PENDING_EMAIL_SETUP', 'is_active' => true],
        ]);
        DB::table('users')->insert([
            'id' => 1,
            'name' => 'Registration HR Officer',
            'employee_number' => 'EMP-000070',
            'department_id' => 1,
            'position_id' => 1,
            'account_status_id' => 1,
            'password' => bcrypt('temporary'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('departments')->insert([
            'id' => 1,
            'department_name' => 'Human Resources',
            'is_active' => true,
        ]);
        DB::table('positions')->insert([
            'id' => 1,
            'position_name' => 'Employee',
            'department_id' => 1,
            'is_active' => true,
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'HR Officer', 'is_active' => true],
            ['id' => 2, 'role_name' => 'Employee/Requester', 'is_active' => true],
        ]);
        DB::table('position_role')->insert([
            'position_id' => 1,
            'role_id' => 2,
            'assigned_at' => now(),
        ]);
        DB::table('employee_registration_hr_assignment_state')->insert([
            'id' => 1,
            'current_assignment_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
