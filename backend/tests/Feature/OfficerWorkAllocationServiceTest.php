<?php

namespace Tests\Feature;

use App\Contracts\NotificationServiceInterface;
use App\Models\Department;
use App\Models\OfficerActingWorkAllocation;
use App\Models\OfficerResponsibilityDefinition;
use App\Models\OfficerWorkAllocation;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use App\Services\DataAccessScopeService;
use App\Services\EmployeeRegistrationAuthority;
use App\Services\OfficerActingAuthorityResolver;
use App\Services\OfficerWorkAllocationService;
use App\Services\WorkflowExecutionService;
use App\Services\WorkflowStepService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OfficerWorkAllocationServiceTest extends TestCase
{
    private User $administrator;

    private User $departmentManager;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        $this->createBaseSchema();
        $this->createBaseRecords();
        $migration = require database_path(
            'migrations/2026_12_21_160000_add_dynamic_officer_work_allocations.php'
        );
        $migration->up();
        $this->administrator = User::query()->findOrFail(1);
        $this->departmentManager = User::query()->findOrFail(7);
        $this->selectAdministratorRole();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_acting_uses_primary_scope_and_matches_backup_tuple_not_scope_row_id(): void
    {
        $responsibility = $this->responsibility();
        $primary = $this->allocation($responsibility, 2, 'PRIMARY', 1);
        $backup = $this->allocation($responsibility, 3, 'BACKUP', 1);
        $primaryScope = $primary->scopes()->firstOrFail();
        $backupScope = $backup->scopes()->firstOrFail();

        $this->assertNotSame((int) $primaryScope->id, (int) $backupScope->id);

        $acting = app(OfficerWorkAllocationService::class)->createActingAllocation(
            $this->actingData($primary, $backup, $primaryScope->id),
            $this->departmentManagerActor(),
            '127.0.0.1'
        );

        $this->assertSame((int) $primary->id, (int) $acting->primary_allocation_id);
        $this->assertSame((int) $primaryScope->id, (int) $acting->acting_scope_id);
    }

    public function test_acting_rejects_nonmatching_or_inactive_backup_scope(): void
    {
        $responsibility = $this->responsibility();
        $primary = $this->allocation($responsibility, 2, 'PRIMARY', 1);
        $otherScopeBackup = $this->allocation($responsibility, 3, 'BACKUP', 2);

        try {
            app(OfficerWorkAllocationService::class)->createActingAllocation(
                $this->actingData($primary, $otherScopeBackup, $primary->scopes()->firstOrFail()->id),
                $this->departmentManagerActor(),
                '127.0.0.1'
            );
            $this->fail('A Backup without the exact Department / Request Type tuple must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('acting_scope_id', $exception->errors());
        }

        $matchingBackup = $this->allocation($responsibility, 4, 'BACKUP', 1);
        $matchingBackup->update(['status_id' => $this->statusId('INACTIVE')]);

        try {
            app(OfficerWorkAllocationService::class)->createActingAllocation(
                $this->actingData($primary, $matchingBackup, $primary->scopes()->firstOrFail()->id),
                $this->departmentManagerActor(),
                '127.0.0.1'
            );
            $this->fail('An inactive Backup allocation must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('acting_scope_id', $exception->errors());
        }
    }

    public function test_acting_rejects_backup_outside_effective_period(): void
    {
        $responsibility = $this->responsibility();
        $primary = $this->allocation($responsibility, 2, 'PRIMARY', 1);
        $backup = $this->allocation($responsibility, 3, 'BACKUP', 1);
        $backup->update(['effective_end_at' => now()->subMinute()]);

        try {
            app(OfficerWorkAllocationService::class)->createActingAllocation(
                $this->actingData($primary, $backup, $primary->scopes()->firstOrFail()->id),
                $this->departmentManagerActor(),
                '127.0.0.1'
            );
            $this->fail('An Acting period outside the Backup allocation must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('effective_start_at', $exception->errors());
        }
    }

    public function test_acting_effective_dates_and_revocation_control_authority(): void
    {
        $responsibility = $this->responsibility();
        $primary = $this->allocation($responsibility, 2, 'PRIMARY', 1);
        $backup = $this->allocation($responsibility, 3, 'BACKUP', 1);
        $start = now()->addHour();
        $end = now()->addHours(3);
        $data = $this->actingData($primary, $backup, $primary->scopes()->firstOrFail()->id);
        $data['effective_start_at'] = $start->toDateTimeString();
        $data['effective_end_at'] = $end->toDateTimeString();
        $acting = app(OfficerWorkAllocationService::class)->createActingAllocation(
            $data,
            $this->departmentManagerActor(),
            '127.0.0.1'
        );
        $authority = app(OfficerActingAuthorityResolver::class);
        $role = Role::query()->findOrFail(4);
        $arguments = [
            (int) $acting->id,
            User::query()->findOrFail(3),
            $role,
            (int) $primary->id,
            (int) $responsibility->id,
            1,
            1,
        ];

        $this->assertFalse($authority->isEffectiveActingAllocation(...$arguments));
        Carbon::setTestNow($start->copy()->addMinute());
        $this->assertTrue($authority->isEffectiveActingAllocation(...$arguments));

        app(OfficerWorkAllocationService::class)->revokeActingAllocation(
            $acting,
            'Test revocation',
            $this->departmentManagerActor(),
            '127.0.0.1'
        );
        $this->assertFalse($authority->isEffectiveActingAllocation(...$arguments));
        Carbon::setTestNow();
    }

    public function test_revoking_an_allocation_revokes_its_linked_acting_authority(): void
    {
        $responsibility = $this->responsibility();
        $primary = $this->allocation($responsibility, 2, 'PRIMARY', 1);
        $backup = $this->allocation($responsibility, 3, 'BACKUP', 1);
        $acting = app(OfficerWorkAllocationService::class)->createActingAllocation(
            $this->actingData($primary, $backup, $primary->scopes()->firstOrFail()->id),
            $this->departmentManagerActor(),
            '127.0.0.1'
        );

        app(OfficerWorkAllocationService::class)->revokeAllocation(
            $primary,
            'Primary allocation revoked',
            $this->departmentManagerActor(),
            '127.0.0.1'
        );

        $this->assertNotNull($acting->fresh()->revoked_at);
        $this->assertSame(
            'Primary allocation revoked',
            $acting->fresh()->revocation_reason
        );
    }

    public function test_system_administrator_cannot_register_even_when_also_assigned_hr_role(): void
    {
        DB::table('role_user')->insert([
            [
                'user_id' => $this->administrator->id,
                'role_id' => 4,
                'assigned_at' => now(),
            ],
            [
                'user_id' => $this->administrator->id,
                'role_id' => 6,
                'assigned_at' => now(),
            ],
        ]);
        DB::table('permissions')->insert([
            ['id' => 6, 'permission_name' => 'employee-registrations.create'],
            ['id' => 7, 'permission_name' => 'employee-registrations.review'],
        ]);
        DB::table('permission_role')->insert([
            ['role_id' => 4, 'permission_id' => 6],
            ['role_id' => 6, 'permission_id' => 7],
        ]);
        Schema::create('employee_registrations', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('employee_registration_hr_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('hr_officer_user_id');
            $table->string('status');
        });
        Schema::create('employee_registration_hr_assignment_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('current_assignment_id')->nullable();
        });
        DB::table('employee_registration_hr_assignments')->insert([
            'id' => 1,
            'hr_officer_user_id' => 2,
            'status' => 'ACTIVE',
        ]);
        DB::table('employee_registration_hr_assignment_state')->insert([
            'id' => 1,
            'current_assignment_id' => 1,
        ]);

        $authority = app(EmployeeRegistrationAuthority::class);
        $hrRole = Role::query()->findOrFail(4);
        $itRole = Role::query()->findOrFail(6);
        $designatedOfficer = User::query()->findOrFail(2);
        $this->actingAs($designatedOfficer)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 4]);
        $this->assertTrue($authority->canRegister($designatedOfficer, $hrRole));

        $this->actingAs($this->administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 4]);
        $this->assertFalse($authority->canRegister($this->administrator, $hrRole));

        $this->actingAs($this->administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 6]);
        $this->assertFalse($authority->canReview($this->administrator, $itRole));
    }

    public function test_workflow_steps_persist_compatible_hr_finance_and_it_responsibilities(): void
    {
        $workflow = Workflow::query()->create([
            'request_type_id' => 1,
            'status_id' => 7,
        ]);
        $version = WorkflowVersion::query()->create([
            'workflow_id' => $workflow->id,
            'version_number' => 1,
            'status_id' => 5,
            'created_by' => $this->administrator->id,
        ]);

        foreach ([
            [4, 'HR'],
            [5, 'FINANCE'],
            [6, 'IT'],
        ] as [$roleId, $code]) {
            $responsibility = $this->responsibility($roleId, $code, [1]);
            $step = app(WorkflowStepService::class)->createStep($version, [
                'step_name' => "{$code} review",
                'assignee_type' => 'ROLE',
                'assigned_role_id' => $roleId,
                'officer_responsibility_id' => $responsibility->id,
            ], $this->administrator, '127.0.0.1');

            $this->assertSame(
                (int) $responsibility->id,
                (int) $step->officer_responsibility_id
            );
        }

        $legacyStep = app(WorkflowStepService::class)->createStep($version, [
            'step_name' => 'Legacy HR review',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 4,
            'officer_responsibility_id' => 'LEGACY',
        ], $this->administrator, '127.0.0.1');
        $this->assertNull($legacyStep->officer_responsibility_id);

        $incompatibleRequestType = $this->responsibility(4, 'HR_OTHER_TYPE', [2]);
        try {
            app(WorkflowStepService::class)->createStep($version, [
                'step_name' => 'Invalid HR step',
                'assignee_type' => 'ROLE',
                'assigned_role_id' => 4,
                'officer_responsibility_id' => $incompatibleRequestType->id,
            ], $this->administrator, '127.0.0.1');
            $this->fail('A responsibility for another Request Type must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('officer_responsibility_id', $exception->errors());
        }

        try {
            app(WorkflowStepService::class)->createStep($version, [
                'step_name' => 'Wrong officer role',
                'assignee_type' => 'ROLE',
                'assigned_role_id' => 5,
                'officer_responsibility_id' => $this->responsibility(4, 'HR_WRONG_ROLE', [1])->id,
            ], $this->administrator, '127.0.0.1');
            $this->fail('A responsibility for another Officer Role must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('officer_responsibility_id', $exception->errors());
        }

        $version->update(['status_id' => 6]);
        try {
            app(WorkflowStepService::class)->createStep($version, [
                'step_name' => 'Published version change',
                'assignee_type' => 'ROLE',
                'assigned_role_id' => 4,
                'officer_responsibility_id' => $this->responsibility(4, 'HR_PUBLISHED', [1])->id,
            ], $this->administrator, '127.0.0.1');
            $this->fail('A published workflow version must remain locked.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow_step', $exception->errors());
        }
    }

    public function test_workflow_step_form_saves_and_restores_selected_officer_responsibility(): void
    {
        DB::table('permissions')->insert([
            'id' => 6,
            'permission_name' => 'workflows.update',
        ]);
        DB::table('permission_role')->insert([
            'role_id' => 1,
            'permission_id' => 6,
        ]);
        $workflow = Workflow::query()->create([
            'request_type_id' => 1,
            'status_id' => 7,
        ]);
        $version = WorkflowVersion::query()->create([
            'workflow_id' => $workflow->id,
            'version_number' => 1,
            'status_id' => 5,
            'created_by' => $this->administrator->id,
        ]);
        $responsibility = $this->responsibility(4, 'HR_HTTP', [1]);

        $this->get(route('workflows.versions.steps.create', [
            'workflow' => $workflow->id,
            'version' => $version->id,
        ]))
            ->assertOk()
            ->assertSee('officer_responsibility_id')
            ->assertSee('Retain legacy Officer assignment');

        $this->post(route('workflows.versions.steps.store', [
            'workflow' => $workflow->id,
            'version' => $version->id,
        ]), [
            'step_name' => 'HR leave review',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 4,
            'officer_responsibility_id' => $responsibility->id,
            'preview_department_id' => 1,
        ])->assertRedirect(route('workflows.versions.steps.index', [
            'workflow' => $workflow->id,
            'version' => $version->id,
        ]));

        $step = WorkflowStep::query()
            ->where('step_name', 'HR leave review')
            ->firstOrFail();
        $this->assertSame(
            (int) $responsibility->id,
            (int) $step->officer_responsibility_id
        );

        $response = $this->get(route('workflows.versions.steps.edit', [
            'workflow' => $workflow->id,
            'version' => $version->id,
            'step' => $step->id,
        ]))->assertOk();
        $this->assertMatchesRegularExpression(
            '/<option value="'.$responsibility->id.'"[^>]*selected>/s',
            $response->getContent()
        );
    }

    public function test_primary_allocations_reject_overlapping_exact_scopes(): void
    {
        $responsibility = $this->responsibility();
        $this->allocation($responsibility, 2, 'PRIMARY', 1);

        try {
            app(OfficerWorkAllocationService::class)->createAllocation([
                'responsibility_id' => $responsibility->id,
                'officer_user_id' => 6,
                'designation' => 'PRIMARY',
                'scopes' => [['department_id' => 1, 'request_type_id' => 1]],
                'effective_start_at' => now()->subHours(12)->toDateTimeString(),
                'effective_end_at' => now()->addDays(4)->toDateTimeString(),
                'reason' => 'Overlapping Primary',
            ], $this->departmentManagerActor(), '127.0.0.1');
            $this->fail('A second Primary cannot overlap the same exact scope.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('scope', $exception->errors());
        }

        $this->assertSame(1, OfficerWorkAllocation::query()
            ->where('designation', 'PRIMARY')
            ->count());

        $otherRequestTypePrimary = $this->allocation($responsibility, 6, 'PRIMARY', 2);
        $this->assertSame(2, OfficerWorkAllocation::query()
            ->where('designation', 'PRIMARY')
            ->count());
        $this->assertSame(
            2,
            (int) $otherRequestTypePrimary->scopes()->firstOrFail()->request_type_id
        );
    }

    public function test_dynamic_dbac_authorizes_only_exact_department_and_request_type_pairs(): void
    {
        DB::table('departments')->insert([
            'id' => 2,
            'department_name' => 'Finance',
            'is_active' => true,
            'officer_role_id' => 4,
        ]);
        $this->addManagerDepartmentScope(2);
        DB::table('permission_role')->insert(['role_id' => 4, 'permission_id' => 3]);
        $responsibility = $this->responsibility();
        $allocation = app(OfficerWorkAllocationService::class)->createAllocation([
            'responsibility_id' => $responsibility->id,
            'officer_user_id' => 2,
            'designation' => 'PRIMARY',
            'scopes' => [
                ['department_id' => 1, 'request_type_id' => 1],
                ['department_id' => 2, 'request_type_id' => 2],
            ],
            'effective_start_at' => now()->subDay()->toDateTimeString(),
            'effective_end_at' => now()->addDays(3)->toDateTimeString(),
            'reason' => 'Exact pair test',
        ], $this->departmentManagerActor(), '127.0.0.1');

        foreach ([
            [1, 1, 1],
            [2, 2, 2],
            [3, 1, 2],
            [4, 2, 1],
        ] as [$requestId, $departmentId, $requestTypeId]) {
            DB::table('requests')->insert([
                'id' => $requestId,
                'user_id' => 4,
                'department_id' => $departmentId,
                'request_type_id' => $requestTypeId,
            ]);
            DB::table('tasks')->insert([
                'id' => $requestId,
                'request_id' => $requestId,
                'workflow_step_id' => $requestId,
            ]);
            DB::table('workflow_steps')->insert([
                'id' => $requestId,
                'workflow_version_id' => 1,
                'step_order' => 1,
                'step_name' => 'HR review',
                'assignee_type' => 'ROLE',
                'assigned_role_id' => 4,
                'officer_responsibility_id' => $responsibility->id,
            ]);
        }

        $authorized = app(DataAccessScopeService::class)
            ->requests(User::query()->findOrFail(2), Role::query()->findOrFail(4))
            ->orderBy('requests.id')
            ->pluck('requests.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $this->assertSame([1, 2], $authorized);
        $this->assertSame(2, (int) $allocation->scopes()->count());
    }

    public function test_hr_leave_allocation_in_hr_department_resolves_and_scopes_cross_department_requests(): void
    {
        DB::table('permission_role')->insert([
            'role_id' => 4,
            'permission_id' => 3,
        ]);
        DB::table('departments')->where('id', 1)->update([
            'department_name' => 'Human Resources',
        ]);
        DB::table('departments')->insert([
            'id' => 2,
            'department_name' => 'Customer Service',
            'is_active' => true,
            'officer_role_id' => null,
        ]);
        DB::table('request_types')->where('id', 1)->update([
            'type_name' => 'Leave Request',
        ]);
        DB::table('users')->where('id', 4)->update(['department_id' => 2]);

        $responsibility = $this->responsibility(4, 'HR_LEAVE', [1]);
        $primary = $this->allocation($responsibility, 2, 'PRIMARY', 1, 1);
        $role = Role::query()->findOrFail(4);
        $requestType = RequestType::query()->findOrFail(1);
        $requester = User::query()->findOrFail(4);

        $resolved = app(OfficerActingAuthorityResolver::class)->resolve(
            Department::query()->findOrFail(2),
            $role,
            $requester,
            false,
            $responsibility,
            $requestType
        );
        $this->assertSame(2, (int) $resolved->id);

        $leaveTaskId = $this->createDynamicTask(
            $responsibility,
            $primary,
            2,
            null,
            'PRIMARY',
            2
        );
        $otherTypeTaskId = $this->createDynamicTask(
            $responsibility,
            $primary,
            2,
            null,
            'PRIMARY',
            2,
            2
        );
        $dataAccess = app(DataAccessScopeService::class);
        $authorizedRequests = $dataAccess
            ->requests(User::query()->findOrFail(2), $role)
            ->orderBy('requests.id')
            ->pluck('requests.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $authorizedTasks = $dataAccess
            ->tasks(User::query()->findOrFail(2), $role)
            ->pluck('tasks.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $this->assertSame([$leaveTaskId], $authorizedRequests);
        $this->assertSame([$leaveTaskId], $authorizedTasks);
        $this->assertNotContains($otherTypeTaskId, $authorizedTasks);
        $this->assertTaskAuthorized($leaveTaskId, 2);
        $this->assertTaskDenied($otherTypeTaskId, 2);

        try {
            app(OfficerActingAuthorityResolver::class)->resolve(
                Department::query()->findOrFail(1),
                $role,
                User::query()->findOrFail(2),
                false,
                $responsibility,
                $requestType
            );
            $this->fail('An HR Officer must not approve their own Leave Request.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
    }

    public function test_hr_leave_allocation_requires_assignment_by_hr_department_manager(): void
    {
        DB::table('departments')->where('id', 1)->update([
            'department_name' => 'Human Resources',
        ]);
        DB::table('request_types')->where('id', 1)->update([
            'type_name' => 'Leave Request',
        ]);
        $responsibility = $this->responsibility(4, 'HR_LEAVE', [1]);
        $primary = $this->allocation($responsibility, 2, 'PRIMARY', 1, 1);
        $primary->update(['assigned_by' => $this->administrator->id]);

        $this->assertNull(
            app(OfficerActingAuthorityResolver::class)->allocationScopeDepartmentIdForRequest(
                $primary->fresh(),
                Role::query()->findOrFail(4),
                (int) $responsibility->id,
                1,
                1
            )
        );
    }

    public function test_hr_leave_acting_backup_uses_hr_source_scope_and_expires_across_departments(): void
    {
        DB::table('permission_role')->insert([
            'role_id' => 4,
            'permission_id' => 3,
        ]);
        DB::table('departments')->where('id', 1)->update([
            'department_name' => 'Human Resources',
        ]);
        DB::table('departments')->insert([
            'id' => 2,
            'department_name' => 'Customer Service',
            'is_active' => true,
            'officer_role_id' => null,
        ]);
        DB::table('request_types')->where('id', 1)->update([
            'type_name' => 'Leave Request',
        ]);
        DB::table('users')->where('id', 4)->update(['department_id' => 2]);

        $responsibility = $this->responsibility(4, 'HR_LEAVE', [1]);
        $primary = $this->allocation($responsibility, 2, 'PRIMARY', 1, 1);
        $backup = $this->allocation($responsibility, 3, 'BACKUP', 1, 1);
        $actingData = $this->actingData(
            $primary,
            $backup,
            $primary->scopes()->firstOrFail()->id
        );
        $actingData['effective_start_at'] = now()->subMinute()->toDateTimeString();
        $actingData['effective_end_at'] = now()->addHour()->toDateTimeString();
        $acting = app(OfficerWorkAllocationService::class)->createActingAllocation(
            $actingData,
            $this->departmentManagerActor(),
            '127.0.0.1'
        );
        $role = Role::query()->findOrFail(4);
        $requestType = RequestType::query()->findOrFail(1);
        $authority = app(OfficerActingAuthorityResolver::class);
        $requester = User::query()->findOrFail(4);

        $this->assertSame(
            3,
            (int) $authority->resolve(
                Department::query()->findOrFail(2),
                $role,
                $requester,
                false,
                $responsibility,
                $requestType
            )->id
        );

        $taskId = $this->createDynamicTask(
            $responsibility,
            $primary,
            3,
            $acting,
            'ACTING',
            2
        );
        $this->assertSame(
            [$taskId],
            app(DataAccessScopeService::class)
                ->tasks(User::query()->findOrFail(3), $role)
                ->pluck('tasks.id')
                ->map(static fn ($id): int => (int) $id)
                ->all()
        );
        $this->assertTaskAuthorized($taskId, 3);

        try {
            $authority->resolve(
                Department::query()->findOrFail(1),
                $role,
                User::query()->findOrFail(3),
                false,
                $responsibility,
                $requestType
            );
            $this->fail('An Acting HR Officer must not approve their own Leave Request.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }

        Carbon::setTestNow(Carbon::parse($actingData['effective_end_at'])->addMinute());
        $this->assertTaskDenied($taskId, 3);
        $this->assertSame(
            2,
            (int) $authority->resolve(
                Department::query()->findOrFail(2),
                $role,
                $requester,
                false,
                $responsibility,
                $requestType
            )->id
        );
    }

    public function test_dynamic_task_scope_keeps_original_assignee_and_expires_acting_scope(): void
    {
        DB::table('permission_role')->insert(['role_id' => 4, 'permission_id' => 3]);
        $responsibility = $this->responsibility();
        $primary = $this->allocation($responsibility, 2, 'PRIMARY', 1);
        $taskId = $this->createDynamicTask(
            $responsibility,
            $primary,
            2,
            null,
            'PRIMARY'
        );
        app(OfficerWorkAllocationService::class)->revokeAllocation(
            $primary,
            'Replaced Primary',
            $this->departmentManagerActor(),
            '127.0.0.1'
        );
        $this->allocation($responsibility, 6, 'PRIMARY', 1);
        $dataAccess = app(DataAccessScopeService::class);
        $role = Role::query()->findOrFail(4);

        $this->assertSame(
            [$taskId],
            $dataAccess->tasks(User::query()->findOrFail(2), $role)
                ->pluck('tasks.id')
                ->map(static fn ($id): int => (int) $id)
                ->all()
        );
        $this->assertSame(
            [],
            $dataAccess->tasks(User::query()->findOrFail(6), $role)
                ->pluck('tasks.id')
                ->all()
        );
        $this->assertSame(
            [],
            $dataAccess->tasks(User::query()->findOrFail(3), $role)
                ->pluck('tasks.id')
                ->all()
        );
        $this->assertTaskAuthorized($taskId, 2);
        $this->assertTaskDenied($taskId, 6);
        $this->assertTaskDenied($taskId, 3);

        $this->selectAdministratorRole();
        DB::table('departments')->insert([
            'id' => 2,
            'department_name' => 'Secondary',
            'is_active' => true,
            'officer_role_id' => 4,
        ]);
        $this->addManagerDepartmentScope(2);
        $actingPrimary = $this->allocation($responsibility, 2, 'PRIMARY', 1, 2);
        $backup = $this->allocation($responsibility, 3, 'BACKUP', 1, 2);
        $actingStart = now()->subMinute();
        $actingEnd = now()->addHour();
        $actingData = $this->actingData(
            $actingPrimary,
            $backup,
            $actingPrimary->scopes()->firstOrFail()->id
        );
        $actingData['effective_start_at'] = $actingStart->toDateTimeString();
        $actingData['effective_end_at'] = $actingEnd->toDateTimeString();
        $acting = app(OfficerWorkAllocationService::class)->createActingAllocation(
            $actingData,
            $this->departmentManagerActor(),
            '127.0.0.1'
        );
        $actingTaskId = $this->createDynamicTask(
            $responsibility,
            $actingPrimary,
            3,
            $acting,
            'ACTING',
            2
        );

        $this->assertSame(
            [$actingTaskId],
            $dataAccess->tasks(User::query()->findOrFail(3), $role)
                ->pluck('tasks.id')
                ->map(static fn ($id): int => (int) $id)
                ->all()
        );
        $this->assertTaskAuthorized($actingTaskId, 3);

        Carbon::setTestNow($actingEnd->copy()->addMinute());
        $this->assertSame(
            [],
            $dataAccess->tasks(User::query()->findOrFail(3), $role)
                ->pluck('tasks.id')
                ->all()
        );
        $this->assertTaskDenied($actingTaskId, 3);
        Carbon::setTestNow();
    }

    public function test_pending_dynamic_task_is_preserved_until_explicit_audited_reassignment(): void
    {
        $responsibility = $this->responsibility();
        $oldPrimary = $this->allocation($responsibility, 2, 'PRIMARY', 1);
        $taskId = $this->createDynamicTask(
            $responsibility,
            $oldPrimary,
            2,
            null,
            'PRIMARY'
        );

        app(OfficerWorkAllocationService::class)->revokeAllocation(
            $oldPrimary,
            'Primary replaced',
            $this->departmentManagerActor(),
            '127.0.0.1'
        );
        $newPrimary = $this->allocation($responsibility, 6, 'PRIMARY', 1);

        $this->assertSame(2, (int) Task::query()->findOrFail($taskId)->assigned_to);
        $notifications = \Mockery::mock(NotificationServiceInterface::class);
        $notifications->shouldReceive('createForUserWithSystemMessage')->once();
        $this->app->instance(NotificationServiceInterface::class, $notifications);

        $this->administratorActor();
        app(WorkflowExecutionService::class)->reassignPendingOfficerTask(
            $taskId,
            'Explicitly transfer after Primary replacement.',
            $this->administrator,
            request()
        );

        $task = Task::query()->findOrFail($taskId);
        $history = DB::table('task_assignment_histories')
            ->where('task_id', $taskId)
            ->orderByDesc('id')
            ->first();

        $this->assertSame(6, (int) $task->assigned_to);
        $this->assertSame(2, (int) $history->previous_assigned_to);
        $this->assertSame(6, (int) $history->new_assigned_to);
        $this->assertSame((int) $newPrimary->id, (int) $history->officer_work_assignment_id);
        $this->assertSame('PRIMARY', $history->assignment_basis);
        $this->assertSame(
            'Explicitly transfer after Primary replacement.',
            $history->reason
        );
        $this->assertSame(
            1,
            DB::table('audit_logs')
                ->where('action', 'DYNAMIC_OFFICER_TASK_REASSIGNED')
                ->where('target_id', $taskId)
                ->count()
        );

        $this->assertTaskAuthorized($taskId, 6);
        $this->assertTaskDenied($taskId, 2);
    }

    public function test_selected_administrator_can_open_pending_officer_task_management(): void
    {
        $this->get(route('officer-work-allocations.tasks'))
            ->assertOk()
            ->assertSee('Pending Officer Tasks');
    }

    public function test_selected_administrator_can_open_allocation_management_screens(): void
    {
        foreach ([
            ['officer-work-allocations.allocations', 'Officer Work Allocation'],
            ['officer-work-allocations.responsibilities', 'HR Responsibilities'],
            ['officer-work-allocations.acting', 'Officer Acting Assignments'],
            ['officer-work-allocations.tasks', 'Pending Officer Tasks'],
        ] as [$routeName, $heading]) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertSee($heading);
        }

        $this->get(route('officer-work-allocations.allocations'))
            ->assertOk()
            ->assertDontSee('Officer Allocation Overview')
            ->assertDontSee('Manage Responsibilities')
            ->assertSee('Department Manager Assignments')
            ->assertSee('Responsibility Configuration')
            ->assertDontSee('HR Responsibilities')
            ->assertSee('Responsibility Configuration')
            ->assertDontSee('Employee Registration Owner');

        $this->get(route('officer-work-allocations.responsibilities', [
            'focus' => 'request-types',
        ]))
            ->assertOk()
            ->assertDontSee('system-message-locale')
            ->assertDontSee('HR Responsibilities');

        $this->get('/officer-work-allocations/registration-readiness')
            ->assertNotFound();
        $this->get('/officer-work-allocations/registration-owner')
            ->assertNotFound();
    }

    public function test_employee_registration_responsibilities_cannot_be_configured_as_request_allocations(): void
    {
        try {
            app(OfficerWorkAllocationService::class)->saveResponsibility([
                'code' => 'EMPLOYEE_REGISTRATION',
                'name' => 'Employee Registration',
                'officer_role_id' => 4,
                'request_type_ids' => [1],
                'is_active' => true,
            ], $this->administrator, '127.0.0.1');
            $this->fail('Registration authority must remain independent from request allocations.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('code', $exception->errors());
        }

        $this->assertSame(0, DB::table('officer_responsibility_definitions')
            ->where('code', 'EMPLOYEE_REGISTRATION')
            ->count());
    }

    public function test_request_type_management_creates_active_type_and_can_reactivate_it(): void
    {
        DB::table('permissions')->insert([
            ['id' => 6, 'permission_name' => 'request-types.create'],
            ['id' => 7, 'permission_name' => 'request-types.deactivate'],
            ['id' => 8, 'permission_name' => 'request-types.reactivate'],
        ]);
        DB::table('permission_role')->insert([
            ['role_id' => 1, 'permission_id' => 6],
            ['role_id' => 1, 'permission_id' => 7],
            ['role_id' => 1, 'permission_id' => 8],
        ]);

        $this->get(route('request-types.create'))
            ->assertOk()
            ->assertSee('Request Type Name');
        $this->post(route('request-types.store'), [
            'type_name' => 'Employee Registration',
            'description' => 'Register an employee for IT review.',
        ])->assertRedirect(route('request-types.index'));

        $requestType = DB::table('request_types')
            ->where('type_name', 'Employee Registration')
            ->first();
        $this->assertNotNull($requestType);
        $this->assertSame(1, (int) $requestType->is_active);

        $this->post(route('request-types.deactivate', $requestType->id))
            ->assertRedirect(route('request-types.index'));
        $this->post(route('request-types.reactivate', $requestType->id))
            ->assertRedirect(route('request-types.index'));
        $this->assertDatabaseHas('request_types', [
            'id' => $requestType->id,
            'is_active' => true,
        ]);
    }

    public function test_department_manager_manages_hr_allocations_and_acting_only_in_authorized_departments(): void
    {
        $responsibility = $this->responsibility();
        $manager = $this->departmentManagerActor();

        $this->get(route('department-hr-work-allocations.primary'))
            ->assertOk()
            ->assertSee('Primary Officer Assignments')
            ->assertSee('Officer Responsibility')
            ->assertSee('My Department');

        $allocationData = [
            'department_id' => 1,
            'responsibility_id' => $responsibility->id,
            'officer_user_id' => 2,
            'designation' => 'PRIMARY',
            'request_type_ids' => [1],
            'effective_start_at' => now()->subMinute()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'reason' => 'Department Manager HR Primary.',
        ];
        $this->post(route('department-hr-work-allocations.save'), $allocationData)
            ->assertRedirect(route('department-hr-work-allocations.primary'));
        $primary = OfficerWorkAllocation::query()->where('designation', 'PRIMARY')->firstOrFail();
        $this->assertSame((int) $manager->id, (int) $primary->assigned_by);
        $this->assertDatabaseHas('officer_work_allocation_histories', [
            'allocation_id' => $primary->id,
            'event_type' => 'ACTIVATED',
            'performed_by' => $manager->id,
        ]);
        $this->get(route('department-hr-work-allocations.primary', ['edit' => $primary->id]))
            ->assertOk()
            ->assertSee('Replace Allocation');
        $replacementData = $allocationData;
        $replacementData['allocation_id'] = $primary->id;
        $replacementData['officer_user_id'] = 6;
        $replacementData['reason'] = 'Replace the Primary HR Officer.';
        $this->post(route('department-hr-work-allocations.save'), $replacementData)
            ->assertRedirect(route('department-hr-work-allocations.primary'));
        $this->assertNotNull($primary->fresh()->revoked_at);
        $primary = OfficerWorkAllocation::query()
            ->where('designation', 'PRIMARY')
            ->where('officer_user_id', 6)
            ->firstOrFail();

        $backupData = $allocationData;
        $backupData['officer_user_id'] = 3;
        $backupData['designation'] = 'BACKUP';
        $this->post(route('department-hr-work-allocations.save'), $backupData)
            ->assertRedirect(route('department-hr-work-allocations.backups'));
        $backup = OfficerWorkAllocation::query()->where('designation', 'BACKUP')->firstOrFail();

        $actingData = [
            'primary_allocation_id' => $primary->id,
            'backup_allocation_id' => $backup->id,
            'acting_scope_id' => $primary->scopes()->firstOrFail()->id,
            'effective_start_at' => now()->addMinute()->format('Y-m-d\TH:i'),
            'effective_end_at' => now()->addHours(3)->format('Y-m-d\TH:i'),
            'reason' => 'Scheduled HR coverage.',
        ];
        $this->post(route('department-hr-work-allocations.acting.save'), $actingData)
            ->assertRedirect(route('department-hr-work-allocations.acting'));
        $acting = OfficerActingWorkAllocation::query()->firstOrFail();
        $this->assertSame((int) $manager->id, (int) $acting->assigned_by);
        $this->get(route('department-hr-work-allocations.history'))
            ->assertOk()
            ->assertSee('Department Manager')
            ->assertSee('CREATED')
            ->assertSee('Officer Assignment History');
        $this->post(route('department-hr-work-allocations.acting.revoke', $acting), [
            'reason' => 'Acting period no longer required.',
        ])->assertRedirect(route('department-hr-work-allocations.acting'));
        $this->assertNotNull($acting->fresh()->revoked_at);

        DB::table('departments')->insert([
            'id' => 2,
            'department_name' => 'Unassigned Department',
            'is_active' => true,
        ]);
        $this->get(route('department-hr-work-allocations.primary', ['department_id' => 2]))
            ->assertForbidden();

        $this->actingAs($this->administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('officer-work-allocations.allocations.save'), [
                'responsibility_id' => $responsibility->id,
                'officer_user_id' => 2,
                'designation' => 'PRIMARY',
                'scopes' => [['department_id' => 1, 'request_type_id' => 1]],
                'effective_start_at' => now()->toDateTimeString(),
                'reason' => 'Administrator must not mutate HR allocations.',
            ])
            ->assertForbidden();

        $this->actingAs($this->administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->get(route('officer-work-allocations.allocations'))
            ->assertOk()
            ->assertSee('Primary Officer')
            ->assertSee('Department Manager managed');

        DB::table('permission_role')
            ->where('role_id', 2)
            ->where('permission_id', 5)
            ->delete();
        $this->actingAs($manager)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->get(route('department-hr-work-allocations.primary'))
            ->assertForbidden();
    }

    public function test_migration_grants_officer_allocation_permission_to_department_managers(): void
    {
        DB::table('permission_role')
            ->where('role_id', 2)
            ->where('permission_id', 5)
            ->delete();
        DB::table('permissions')
            ->where('permission_name', 'officer-acting-assignments.manage')
            ->delete();

        $migration = require database_path(
            'migrations/2026_12_23_020000_grant_officer_assignment_management_to_department_managers.php'
        );
        $migration->up();

        $this->departmentManagerActor();

        $this->assertTrue(
            $this->departmentManager->hasPermission('officer-acting-assignments.manage')
        );
        $this->get(route('department-hr-work-allocations.primary'))->assertOk();
    }

    public function test_department_manager_can_assign_officers_only_for_each_authorized_department_role(): void
    {
        $this->departmentManagerActor();
        DB::table('departments')->where('id', 1)->update(['officer_role_id' => 6]);
        DB::table('departments')->insert([
            'id' => 2,
            'department_name' => 'Finance',
            'is_active' => true,
            'officer_role_id' => 5,
        ]);
        $this->addManagerDepartmentScope(2);

        foreach ([
            6 => ['IT_TEST', 8, 9, 1],
            5 => ['FINANCE_TEST', 10, 11, 2],
        ] as $roleId => [$code, $primaryUserId, $backupUserId, $departmentId]) {
            $this->addOfficerUser($primaryUserId, "Officer {$primaryUserId}", $roleId, $departmentId);
            $this->addOfficerUser($backupUserId, "Officer {$backupUserId}", $roleId, $departmentId);
        }

        $itResponsibility = $this->responsibility(6, 'IT_TEST', [1]);
        $financeResponsibility = $this->responsibility(5, 'FINANCE_TEST', [1]);
        $this->get(route('department-hr-work-allocations.primary'))
            ->assertOk()
            ->assertSee('IT Officer')
            ->assertSee('Finance Officer')
            ->assertSee('IT_TEST Responsibility')
            ->assertSee('FINANCE_TEST Responsibility')
            ->assertDontSee('HR Responsibility');

        foreach ([
            [$itResponsibility, 8, 'PRIMARY', 1],
            [$itResponsibility, 9, 'BACKUP', 1],
            [$financeResponsibility, 10, 'PRIMARY', 2],
            [$financeResponsibility, 11, 'BACKUP', 2],
        ] as [$responsibility, $officerId, $designation, $departmentId]) {
            $this->post(route('department-hr-work-allocations.save'), [
                'department_id' => $departmentId,
                'responsibility_id' => $responsibility->id,
                'officer_user_id' => $officerId,
                'designation' => $designation,
                'request_type_ids' => [1],
                'effective_start_at' => now()->subMinute()->format('Y-m-d\TH:i'),
                'reason' => 'Department-specific officer assignment.',
            ])->assertRedirect(route(
                $designation === 'BACKUP'
                    ? 'department-hr-work-allocations.backups'
                    : 'department-hr-work-allocations.primary'
            ));
        }

        $hrResponsibility = $this->responsibility(4, 'HR_DENIED', [1]);
        $this->from(route('department-hr-work-allocations.primary'))
            ->post(route('department-hr-work-allocations.save'), [
                'department_id' => 1,
                'responsibility_id' => $hrResponsibility->id,
                'officer_user_id' => 2,
                'designation' => 'PRIMARY',
                'request_type_ids' => [1],
                'effective_start_at' => now()->subMinute()->format('Y-m-d\TH:i'),
                'reason' => 'Wrong department role.',
            ])
            ->assertSessionHasErrors('responsibility_id');

        $this->assertSame(4, OfficerWorkAllocation::query()->count());
    }

    public function test_primary_hr_allocation_can_be_created_without_an_effective_end_date(): void
    {
        $responsibility = $this->responsibility();
        $this->departmentManagerActor();

        $this->post(route('department-hr-work-allocations.save'), [
            'department_id' => 1,
            'responsibility_id' => $responsibility->id,
            'officer_user_id' => 2,
            'designation' => 'PRIMARY',
            'request_type_ids' => [1],
            'effective_start_at' => now()->subMinute()->format('Y-m-d\TH:i'),
            'reason' => 'Open-ended Primary HR assignment.',
        ])->assertRedirect(route('department-hr-work-allocations.primary'));

        $allocation = OfficerWorkAllocation::query()
            ->where('designation', 'PRIMARY')
            ->firstOrFail();

        $this->assertNull($allocation->effective_end_at);
    }

    public function test_system_administrator_can_create_replace_revoke_and_review_allocations(): void
    {
        $responsibility = $this->responsibility(5, 'FINANCE_UI', [1, 2]);
        $this->post(route('officer-work-allocations.responsibilities.save'), [
            'code' => 'HR_MANAGEMENT_UI',
            'name' => 'HR Management UI',
            'officer_role_id' => 4,
            'request_type_ids' => [1],
            'is_active' => 1,
        ])->assertRedirect(route('officer-work-allocations.responsibilities'));

        $savedResponsibility = OfficerResponsibilityDefinition::query()
            ->where('code', 'HR_MANAGEMENT_UI')
            ->firstOrFail();
        DB::table('request_types')->insert([
            'id' => 3,
            'type_name' => 'Inactive Request Type',
            'is_active' => false,
        ]);
        DB::table('request_types')->insert([
            'id' => 4,
            'type_name' => 'Newly Managed Request Type',
            'is_active' => true,
        ]);
        $response = $this->get(route('officer-work-allocations.responsibilities', [
            'edit' => $savedResponsibility->id,
        ]))
            ->assertOk()
            ->assertSee('Responsibility History')
            ->assertSee('OFFICER_RESPONSIBILITY_SAVED')
            ->assertSee('Manage Request Types')
            ->assertSee('Leave')
            ->assertSee('Salary Advance')
            ->assertSee('Newly Managed Request Type')
            ->assertDontSee('Inactive Request Type')
            ->assertSee('1 selected');
        $this->assertMatchesRegularExpression(
            '/<input id="request_type_1"[^>]*name="request_type_ids\[\]"[^>]*value="1"[^>]*checked/s',
            $response->getContent()
        );

        $allocationData = [
            'responsibility_id' => $responsibility->id,
            'officer_user_id' => 5,
            'designation' => 'PRIMARY',
            'scopes' => [['department_id' => 1, 'request_type_id' => 1]],
            'effective_start_at' => now()->subDay()->toDateTimeString(),
            'effective_end_at' => now()->addDays(3)->toDateTimeString(),
            'reason' => 'Created from allocation management UI.',
        ];
        $this->post(route('officer-work-allocations.allocations.save'), $allocationData)
            ->assertRedirect(route('officer-work-allocations.allocations'));
        $primary = OfficerWorkAllocation::query()->latest('id')->firstOrFail();
        $this->assertDatabaseHas('officer_work_allocation_histories', [
            'allocation_id' => $primary->id,
            'event_type' => 'ACTIVATED',
        ]);

        $overlappingPrimaryData = $allocationData;
        $overlappingPrimaryData['officer_user_id'] = 6;
        $this->post(route('officer-work-allocations.allocations.save'), $overlappingPrimaryData)
            ->assertSessionHasErrors('scope');
        $this->assertSame(
            1,
            OfficerWorkAllocation::query()->where('designation', 'PRIMARY')->count()
        );

        $backupData = $allocationData;
        $backupData['officer_user_id'] = 3;
        $backupData['designation'] = 'BACKUP';
        $this->post(route('officer-work-allocations.allocations.save'), $backupData)
            ->assertRedirect(route('officer-work-allocations.allocations'));
        $backup = OfficerWorkAllocation::query()
            ->where('designation', 'BACKUP')
            ->firstOrFail();

        $replacementData = $allocationData;
        $replacementData['allocation_id'] = $primary->id;
        $replacementData['officer_user_id'] = 6;
        $replacementData['reason'] = 'Replace the Primary from the management UI.';
        $this->post(route('officer-work-allocations.allocations.save'), $replacementData)
            ->assertRedirect(route('officer-work-allocations.allocations'));
        $replacement = OfficerWorkAllocation::query()
            ->where('designation', 'PRIMARY')
            ->where('officer_user_id', 6)
            ->firstOrFail();

        $this->assertNotNull($primary->fresh()->revoked_at);
        $this->assertSame(
            'REPLACED',
            DB::table('officer_work_allocation_histories')
                ->where('allocation_id', $primary->id)
                ->orderByDesc('id')
                ->value('event_type')
        );
        $this->assertSame(
            1,
            OfficerWorkAllocation::query()
                ->where('designation', 'PRIMARY')
                ->where('status_id', $replacement->status_id)
                ->whereNull('revoked_at')
                ->count()
        );

        $this->get(route('officer-work-allocations.allocations', ['edit' => $primary->id]))
            ->assertOk()
            ->assertSee('Allocation History')
            ->assertSee('REPLACED');
        $this->post(route('officer-work-allocations.allocations.revoke', $backup), [
            'reason' => 'Revoke Backup from management UI.',
        ])->assertRedirect(route('officer-work-allocations.allocations'));
        $this->assertDatabaseHas('officer_work_allocation_histories', [
            'allocation_id' => $backup->id,
            'event_type' => 'REVOKED',
            'reason' => 'Revoke Backup from management UI.',
        ]);

        $this->post(route('officer-work-allocations.allocations.revoke', $replacement), [
            'reason' => 'Revoke Primary from management UI.',
        ])->assertRedirect(route('officer-work-allocations.allocations'));
        $this->get(route('officer-work-allocations.allocations', ['edit' => $replacement->id]))
            ->assertOk()
            ->assertSee('REVOKED')
            ->assertSee('Revoke Primary from management UI.');
    }

    public function test_system_administrator_can_activate_and_revoke_acting_through_management_ui(): void
    {
        $responsibility = $this->responsibility(5, 'FINANCE_ACTING', [1]);
        $primary = $this->allocation($responsibility, 5, 'PRIMARY', 1);
        $backup = $this->allocation($responsibility, 3, 'BACKUP', 1);
        $actingData = $this->actingData(
            $primary,
            $backup,
            (int) $primary->scopes()->firstOrFail()->id
        );
        $actingData['effective_start_at'] = now()->subMinute()->toDateTimeString();
        $actingData['effective_end_at'] = now()->addHour()->toDateTimeString();

        $this->post(route('officer-work-allocations.acting.save'), $actingData)
            ->assertRedirect(route('officer-work-allocations.acting'));
        $acting = OfficerActingWorkAllocation::query()->firstOrFail();
        $this->assertSame((int) $primary->id, (int) $acting->primary_allocation_id);
        $this->assertSame((int) $backup->id, (int) $acting->backup_allocation_id);
        $this->assertNotNull($acting->activated_at);

        $this->get(route('officer-work-allocations.acting'))
            ->assertOk()
            ->assertSee('Acting Assignment History')
            ->assertSee('OFFICER_ACTING_WORK_ALLOCATION_CREATED');
        $this->post(route('officer-work-allocations.acting.revoke', $acting), [
            'reason' => 'Revoke Acting from management UI.',
        ])->assertRedirect(route('officer-work-allocations.acting'));
        $this->assertNotNull($acting->fresh()->revoked_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'OFFICER_ACTING_WORK_ALLOCATION_REVOKED',
            'target_id' => $acting->id,
        ]);
    }

    public function test_department_manager_cannot_manage_registration_hr_assignment(): void
    {
        $this->departmentManagerActor();

        $this->get(route('employee-registration-settings.index'))
            ->assertForbidden();
        $this->post(route('employee-registration-settings.assign'), [
            'hr_officer_user_id' => 2,
        ])->assertForbidden();
        $this->post(route('employee-registration-settings.revoke'), [
            'reason' => 'Manager must not revoke Registration HR assignment.',
        ])->assertForbidden();
        $this->get('/department-hr-work-allocations/employee-registration')
            ->assertNotFound();
    }

    public function test_management_routes_require_selected_administrator_role_and_permission(): void
    {
        DB::table('permission_role')->insert([
            'role_id' => 4,
            'permission_id' => 1,
        ]);
        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 4])
            ->get(route('officer-work-allocations.allocations'))
            ->assertForbidden();
        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 4])
            ->get(route('employee-registration-settings.index'))
            ->assertForbidden();

        DB::table('permission_role')
            ->where('role_id', 1)
            ->where('permission_id', 1)
            ->delete();
        $this->actingAs($this->administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->get(route('officer-work-allocations.allocations'))
            ->assertForbidden();
        $this->actingAs($this->administrator)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->get(route('employee-registration-settings.index'))
            ->assertForbidden();
    }

    private function responsibility(
        int $roleId = 4,
        string $code = 'HR_TEST',
        array $requestTypeIds = [1, 2]
    ): OfficerResponsibilityDefinition {
        $responsibility = OfficerResponsibilityDefinition::query()->create([
            'code' => $code,
            'name' => "{$code} Responsibility",
            'officer_role_id' => $roleId,
            'is_active' => true,
            'created_by' => $this->administrator->id,
            'updated_by' => $this->administrator->id,
        ]);
        $responsibility->requestTypes()->sync($requestTypeIds);

        return $responsibility;
    }

    private function allocation(
        OfficerResponsibilityDefinition $responsibility,
        int $userId,
        string $designation,
        int $requestTypeId,
        int $departmentId = 1
    ): OfficerWorkAllocation {
        $actor = $responsibility->officerRole?->role_name === 'HR Officer'
            ? $this->departmentManagerActor()
            : $this->administratorActor();

        return app(OfficerWorkAllocationService::class)->createAllocation([
            'responsibility_id' => $responsibility->id,
            'officer_user_id' => $userId,
            'designation' => $designation,
            'scopes' => [[
                'department_id' => $departmentId,
                'request_type_id' => $requestTypeId,
            ]],
            'effective_start_at' => now()->subDay()->toDateTimeString(),
            'effective_end_at' => now()->addDays(3)->toDateTimeString(),
            'reason' => 'Test allocation',
        ], $actor, '127.0.0.1');
    }

    private function createDynamicTask(
        OfficerResponsibilityDefinition $responsibility,
        OfficerWorkAllocation $allocation,
        int $assignedUserId,
        ?OfficerActingWorkAllocation $acting,
        string $basis,
        int $departmentId = 1,
        int $requestTypeId = 1
    ): int {
        $requestId = DB::table('requests')->insertGetId([
            'user_id' => 4,
            'department_id' => $departmentId,
            'request_type_id' => $requestTypeId,
        ]);
        $stepId = DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => 1,
            'step_order' => 1,
            'step_name' => 'HR review',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 4,
            'officer_responsibility_id' => $responsibility->id,
        ]);
        $instanceId = DB::table('workflow_instances')->insertGetId([
            'request_id' => $requestId,
            'workflow_version_id' => 1,
            'current_step_id' => $stepId,
            'status_id' => 4,
        ]);
        $taskId = DB::table('tasks')->insertGetId([
            'request_id' => $requestId,
            'workflow_step_id' => $stepId,
            'assigned_to' => $assignedUserId,
            'workflow_instance_id' => $instanceId,
            'workflow_version_id' => 1,
            'status_id' => 8,
        ]);
        DB::table('task_assignment_histories')->insert([
            'task_id' => $taskId,
            'new_assigned_to' => $assignedUserId,
            'reassigned_by' => $this->administrator->id,
            'assigned_at' => now(),
            'officer_work_assignment_id' => $allocation->id,
            'officer_responsibility_id' => $responsibility->id,
            'officer_acting_work_assignment_id' => $acting?->id,
            'request_department_id' => $departmentId,
            'request_type_id' => $requestTypeId,
            'assignment_basis' => $basis,
            'assignment_snapshot' => json_encode([
                'assigned_user_id' => $assignedUserId,
                'assignment_basis' => $basis,
                'officer_work_assignment_id' => $allocation->id,
                'officer_responsibility_id' => $responsibility->id,
                'officer_acting_work_assignment_id' => $acting?->id,
                'department_id' => $departmentId,
                'request_type_id' => $requestTypeId,
                'workflow_instance_id' => $instanceId,
                'workflow_version_id' => 1,
                'workflow_step_id' => $stepId,
            ], JSON_THROW_ON_ERROR),
        ]);

        return (int) $taskId;
    }

    private function assertTaskAuthorized(int $taskId, int $actorId): void
    {
        $this->authorizeDynamicTask($taskId, $actorId);
    }

    private function assertTaskDenied(int $taskId, int $actorId): void
    {
        $denied = false;
        try {
            $this->authorizeDynamicTask($taskId, $actorId);
        } catch (AuthorizationException) {
            $denied = true;
        }
        $this->assertTrue($denied, "User {$actorId} must not act on task {$taskId}.");
    }

    private function authorizeDynamicTask(int $taskId, int $actorId): void
    {
        $actor = User::query()->findOrFail($actorId);
        $this->actingAs($actor);
        $this->app['request']->setLaravelSession($this->app['session']->driver());
        session()->put(User::SELECTED_ROLE_SESSION_KEY, 4);

        $task = Task::query()
            ->with(['workflowInstance.status', 'request.user', 'workflowStep.assignedRole'])
            ->findOrFail($taskId);
        $method = new \ReflectionMethod(WorkflowExecutionService::class, 'authorizeTask');
        $method->setAccessible(true);
        $method->invoke(
            app(WorkflowExecutionService::class),
            $task,
            $actor,
            Role::query()->findOrFail(4),
            'approvals.approve'
        );
    }

    private function actingData(
        OfficerWorkAllocation $primary,
        OfficerWorkAllocation $backup,
        int $scopeId
    ): array {
        return [
            'primary_allocation_id' => $primary->id,
            'backup_allocation_id' => $backup->id,
            'acting_scope_id' => $scopeId,
            'effective_start_at' => now()->addMinute()->toDateTimeString(),
            'effective_end_at' => now()->addHours(2)->toDateTimeString(),
            'reason' => 'Test Acting assignment',
        ];
    }

    private function statusId(string $code): int
    {
        return (int) DB::table('lookup_values')->where('value_code', $code)->value('id');
    }

    private function createBaseSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedInteger('account_status_id')->nullable();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name')->unique();
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->timestamp('assigned_at')->nullable();
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
        });
        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('category_code');
            $table->string('category_name')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->string('value_name')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('merged_into_department_id')->nullable();
            $table->unsignedInteger('officer_role_id')->nullable();
        });
        Schema::create('department_manager_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->string('assignment_type');
            $table->unsignedInteger('status_id');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->dateTime('effective_start_at')->nullable();
            $table->dateTime('effective_end_at')->nullable();
            $table->timestamps();
        });
        Schema::create('request_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_version_id');
            $table->unsignedInteger('step_order');
            $table->unsignedBigInteger('approval_route_id')->nullable();
            $table->unsignedInteger('route_step_order')->nullable();
            $table->string('step_name');
            $table->string('assignee_type');
            $table->unsignedInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->unsignedInteger('eligibility_role_id')->nullable();
            $table->unsignedBigInteger('eligibility_department_id')->nullable();
            $table->timestamps();
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('workflow_step_id');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->unsignedBigInteger('workflow_instance_id')->nullable();
            $table->unsignedBigInteger('workflow_version_id')->nullable();
            $table->unsignedInteger('status_id')->nullable();
        });
        Schema::create('requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedInteger('request_type_id');
        });
        Schema::create('officer_responsibilities', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('department_id');
            $table->unsignedInteger('officer_role_id');
            $table->unsignedBigInteger('primary_officer_id');
        });
        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('workflow_version_id');
            $table->unsignedBigInteger('current_step_id');
            $table->unsignedInteger('status_id');
            $table->unsignedBigInteger('approval_route_id')->nullable();
        });
        Schema::create('workflows', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('request_type_id');
            $table->unsignedInteger('status_id');
            $table->timestamps();
        });
        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_id');
            $table->unsignedInteger('version_number');
            $table->unsignedInteger('status_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('task_assignment_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('previous_assigned_to')->nullable();
            $table->unsignedBigInteger('new_assigned_to');
            $table->unsignedBigInteger('reassigned_by');
            $table->text('reason')->nullable();
            $table->dateTime('assigned_at');
            $table->string('assignment_basis', 32)->nullable();
            $table->json('assignment_snapshot')->nullable();
        });
        Schema::create('hr_registration_owner_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by');
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->string('status', 20);
            $table->dateTime('effective_from');
            $table->dateTime('effective_until')->nullable();
            $table->text('reason')->nullable();
            $table->text('ended_reason')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('action');
            $table->string('module');
            $table->text('description');
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('system_messages', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('message_code')->unique();
        });
    }

    private function createEmployeeRegistrationWorkflowTables(): void
    {
        Schema::create('workflow_rule_sets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('request_type_id');
            $table->unsignedBigInteger('default_workflow_version_id')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('workflow_rules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_rule_set_id');
            $table->unsignedBigInteger('workflow_version_id')->nullable();
            $table->string('rule_name');
            $table->unsignedInteger('priority')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('target_workflow_version_id')->nullable();
            $table->unsignedBigInteger('target_approval_route_id')->nullable();
        });
        Schema::create('workflow_publications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('request_type_id');
            $table->unsignedBigInteger('workflow_id');
            $table->unsignedBigInteger('workflow_version_id');
            $table->unsignedBigInteger('published_by');
            $table->dateTime('published_at');
            $table->dateTime('superseded_at')->nullable();
            $table->unsignedInteger('active_request_type_id')->nullable();
        });
        Schema::create('approval_routes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_version_id');
            $table->string('route_key');
            $table->string('route_name');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    private function createBaseRecords(): void
    {
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'ACCOUNT_STATUS', 'category_name' => 'Account Status', 'is_active' => true],
            ['id' => 2, 'category_code' => 'MANAGER_ASSIGNMENT_STATUS', 'category_name' => 'Assignment Status', 'is_active' => true],
            ['id' => 3, 'category_code' => 'WORKFLOW_INSTANCE_STATUS', 'category_name' => 'Workflow Instance Status', 'is_active' => true],
            ['id' => 4, 'category_code' => 'WORKFLOW_VERSION_STATUS', 'category_name' => 'Workflow Version Status', 'is_active' => true],
            ['id' => 5, 'category_code' => 'WORKFLOW_STATUS', 'category_name' => 'Workflow Status', 'is_active' => true],
            ['id' => 6, 'category_code' => 'TASK_STATUS', 'category_name' => 'Task Status', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'ACTIVE', 'value_name' => 'Active', 'is_active' => true],
            ['id' => 2, 'category_id' => 2, 'value_code' => 'ACTIVE', 'value_name' => 'Active', 'is_active' => true],
            ['id' => 3, 'category_id' => 2, 'value_code' => 'INACTIVE', 'value_name' => 'Inactive', 'is_active' => true],
            ['id' => 4, 'category_id' => 3, 'value_code' => 'IN_PROGRESS', 'value_name' => 'In Progress', 'is_active' => true],
            ['id' => 5, 'category_id' => 4, 'value_code' => 'DRAFT', 'value_name' => 'Draft', 'is_active' => true],
            ['id' => 6, 'category_id' => 4, 'value_code' => 'PUBLISHED', 'value_name' => 'Published', 'is_active' => true],
            ['id' => 7, 'category_id' => 5, 'value_code' => 'ACTIVE', 'value_name' => 'Active', 'is_active' => true],
            ['id' => 8, 'category_id' => 6, 'value_code' => 'PENDING', 'value_name' => 'Pending', 'is_active' => true],
            ['id' => 9, 'category_id' => 6, 'value_code' => 'IN_PROGRESS', 'value_name' => 'In Progress', 'is_active' => true],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'System Administrator', 'is_active' => true],
            ['id' => 2, 'role_name' => 'Department Manager', 'is_active' => true],
            ['id' => 4, 'role_name' => 'HR Officer', 'is_active' => true],
            ['id' => 5, 'role_name' => 'Finance Officer', 'is_active' => true],
            ['id' => 6, 'role_name' => 'IT Officer', 'is_active' => true],
        ]);
        DB::table('permissions')->insert([
            ['id' => 1, 'permission_name' => 'officer-work-allocations.manage-non-hr'],
            ['id' => 2, 'permission_name' => 'users.register'],
            ['id' => 3, 'permission_name' => 'approvals.view'],
            ['id' => 4, 'permission_name' => 'approvals.approve'],
            ['id' => 5, 'permission_name' => 'officer-acting-assignments.manage'],
        ]);
        DB::table('permission_role')->insert(['role_id' => 1, 'permission_id' => 1]);
        DB::table('permission_role')->insert(['role_id' => 4, 'permission_id' => 2]);
        DB::table('permission_role')->insert(['role_id' => 4, 'permission_id' => 4]);
        DB::table('permission_role')->insert(['role_id' => 2, 'permission_id' => 5]);
        DB::table('departments')->insert([
            'id' => 1,
            'department_name' => 'Operations',
            'is_active' => true,
            'officer_role_id' => 4,
        ]);
        DB::table('request_types')->insert([
            ['id' => 1, 'type_name' => 'Leave', 'is_active' => true],
            ['id' => 2, 'type_name' => 'Salary Advance', 'is_active' => true],
        ]);

        foreach ([
            [1, 'Administrator', [1]],
            [2, 'Primary Officer', [4]],
            [3, 'Backup Officer', [4, 5]],
            [4, 'Other Backup', [4]],
            [5, 'Finance User', [5]],
            [6, 'New Primary', [4, 5]],
            [7, 'Department Manager', [2]],
        ] as [$id, $name, $roles]) {
            DB::table('users')->insert([
                'id' => $id,
                'name' => $name,
                'email' => "user{$id}@example.test",
                'password' => 'password',
                'department_id' => 1,
                'account_status_id' => 1,
            ]);
            foreach ($roles as $roleId) {
                DB::table('role_user')->insert([
                    'user_id' => $id,
                    'role_id' => $roleId,
                    'assigned_at' => now(),
                ]);
            }
        }

        DB::table('department_manager_assignments')->insert([
            'department_id' => 1,
            'user_id' => 7,
            'assigned_by' => 1,
            'assignment_type' => 'PRIMARY',
            'status_id' => 2,
            'effective_start_at' => now()->subDay(),
            'effective_end_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function selectAdministratorRole(): void
    {
        $this->actingAs($this->administrator);
        $this->app['request']->setLaravelSession($this->app['session']->driver());
        session()->put(User::SELECTED_ROLE_SESSION_KEY, 1);
    }

    private function administratorActor(): User
    {
        $this->selectAdministratorRole();

        return $this->administrator;
    }

    private function departmentManagerActor(): User
    {
        $this->actingAs($this->departmentManager);
        $this->app['request']->setLaravelSession($this->app['session']->driver());
        session()->put(User::SELECTED_ROLE_SESSION_KEY, 2);

        return $this->departmentManager;
    }

    private function addManagerDepartmentScope(int $departmentId): void
    {
        DB::table('department_manager_assignments')->insert([
            'department_id' => $departmentId,
            'user_id' => $this->departmentManager->id,
            'assigned_by' => $this->administrator->id,
            'assignment_type' => 'PRIMARY',
            'status_id' => 2,
            'effective_start_at' => now()->subDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function addOfficerUser(int $id, string $name, int $roleId, int $departmentId): void
    {
        DB::table('users')->insert([
            'id' => $id,
            'name' => $name,
            'email' => "user{$id}@example.test",
            'password' => 'password',
            'department_id' => $departmentId,
            'account_status_id' => 1,
        ]);
        DB::table('role_user')->insert([
            'user_id' => $id,
            'role_id' => $roleId,
            'assigned_at' => now(),
        ]);
    }
}
