<?php

namespace Tests\Feature;

use App\Contracts\WorkflowVersionRepositoryInterface;
use App\Models\Request as EmployeeRequest;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\RequestSubmissionService;
use App\Services\WorkflowVersionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RequestSubmissionWorkflowPinningTest extends TestCase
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
        $this->seedBaseRecords();
    }

    public function test_submission_creates_instance_and_first_task_pinned_to_published_v1(): void
    {
        [$workflow, $version] = $this->createPublishedWorkflow();

        $response = $this->actingAs($this->employee())
            ->post(route('requests.store'), $this->submissionData());

        $request = EmployeeRequest::query()->firstOrFail();
        $instance = $request->workflowInstance()->firstOrFail();
        $task = $request->tasks()->firstOrFail();

        $response->assertRedirect(route('requests.show', $request));
        $this->assertSame($version->id, $instance->workflow_version_id);
        $this->assertSame($version->id, $task->workflow_version_id);
        $this->assertSame($instance->id, $task->workflow_instance_id);
        $this->assertSame(1, $task->workflow_step_id);
        $this->assertSame(2, $task->assigned_to);
        $this->assertSame($request->id, $task->request_id);
        $this->assertSame(0, DB::table('workflow_instance_histories')->count());
        $this->assertSame(1, DB::table('request_status_histories')->count());
    }

    public function test_leave_duration_above_maximum_creates_no_submission_artifacts(): void
    {
        $this->createPublishedWorkflow();
        $data = $this->submissionData();
        $data['request_data']['start_date'] = '2026-12-20';
        $data['request_data']['end_date'] = '2027-01-09';

        $this->actingAs($this->employee())
            ->post(route('requests.store'), $data)
            ->assertSessionHasErrors('request_data.end_date');

        $this->assertSame(0, EmployeeRequest::query()->count());
        $this->assertSame(0, DB::table('workflow_instances')->count());
        $this->assertSame(0, DB::table('tasks')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_leave_duration_setting_change_immediately_allows_larger_request(): void
    {
        $this->createPublishedWorkflow();
        DB::table('system_settings')
            ->where('setting_key', 'leave.maximum_duration_days')
            ->update(['value' => '30']);
        $data = $this->submissionData();
        $data['request_data']['start_date'] = '2026-12-20';
        $data['request_data']['end_date'] = '2027-01-18';

        $this->actingAs($this->employee())
            ->post(route('requests.store'), $data)
            ->assertSessionHasNoErrors();

        $this->assertSame(1, EmployeeRequest::query()->count());
        $this->assertSame(1, DB::table('notifications')->count());
        $this->assertSame(
            'TASK_ASSIGNED',
            DB::table('lookup_values')
                ->where('id', DB::table('notifications')->value('notification_type_id'))
                ->value('value_code')
        );
    }

    public function test_submissions_after_v2_publication_use_v2_without_moving_existing_v1_instances(): void
    {
        [$workflow, $version1, $ruleSetId] = $this->createPublishedWorkflow();
        $firstResponse = $this->actingAs($this->employee())
            ->post(route('requests.store'), $this->submissionData());
        $firstResponse->assertSessionHasNoErrors();
        $firstRequestId = EmployeeRequest::query()->value('id');
        $version2 = $this->createVersion($workflow->id, 2, 'DRAFT');

        $this->versionService()->publishVersion($version2, $this->employee());

        $secondResponse = $this->actingAs($this->employee())
            ->post(route('requests.store'), $this->submissionData('Second request'));
        $secondResponse->assertSessionHasNoErrors();

        $this->assertSame(
            $version1->id,
            DB::table('workflow_instances')
                ->where('request_id', $firstRequestId)
                ->value('workflow_version_id')
        );
        $this->assertSame(
            'SUPERSEDED',
            $version1->fresh()->status->value_code
        );
        $this->assertSame('PUBLISHED', $version2->fresh()->status->value_code);
        $this->assertSame(
            $version2->id,
            DB::table('workflow_rule_sets')
                ->where('id', $ruleSetId)
                ->value('default_workflow_version_id')
        );
        $this->assertSame(
            [$version1->id, $version2->id],
            DB::table('workflow_instances')
                ->orderBy('request_id')
                ->pluck('workflow_version_id')
                ->all()
        );
        $this->assertSame(
            [$version1->id, $version2->id],
            DB::table('tasks')
                ->orderBy('request_id')
                ->pluck('workflow_version_id')
                ->all()
        );
    }

    public function test_draft_and_superseded_default_versions_are_rejected(): void
    {
        [$workflow, $version, $ruleSetId] = $this->createPublishedWorkflow();
        $draft = $this->createVersion($workflow->id, 2, 'DRAFT');
        DB::table('workflow_rule_sets')
            ->where('id', $ruleSetId)
            ->update(['default_workflow_version_id' => $draft->id]);

        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasErrors('request_type_id');
        $this->assertSame(0, EmployeeRequest::query()->count());

        $draft->update(['status_id' => $this->statusId('SUPERSEDED')]);
        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasErrors('request_type_id');
        $this->assertSame(0, EmployeeRequest::query()->count());
        $this->assertSame('PUBLISHED', $version->fresh()->status->value_code);
    }

    public function test_submission_without_a_valid_published_version_fails_without_persisting_records(): void
    {
        $this->createWorkflowWithoutPublishedVersion();

        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasErrors('request_type_id');

        $this->assertSame(0, EmployeeRequest::query()->count());
        $this->assertSame(0, DB::table('workflow_instances')->count());
        $this->assertSame(0, DB::table('tasks')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_user_cannot_submit_on_behalf_of_another_employee(): void
    {
        $this->createPublishedWorkflow();
        DB::table('users')->insert([
            'id' => 3,
            'name' => 'Other Employee',
            'department_id' => 1,
            'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
        ]);

        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), [
                ...$this->submissionData(),
                'user_id' => 3,
            ])
            ->assertSessionHasErrors('user_id');

        $this->assertSame(0, EmployeeRequest::query()->count());
    }

    public function test_initial_task_never_assigns_the_request_to_its_own_requester(): void
    {
        [, $version] = $this->createPublishedWorkflow('USER', 1);

        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasErrors('workflow');

        $this->assertSame('PUBLISHED', $version->fresh()->status->value_code);
        $this->assertSame(0, EmployeeRequest::query()->count());
        $this->assertSame(0, DB::table('workflow_instances')->count());
        $this->assertSame(0, DB::table('tasks')->count());
    }

    public function test_notification_failure_rolls_back_request_instance_task_and_history(): void
    {
        $this->createPublishedWorkflow();
        DB::table('lookup_values')
            ->where('value_code', 'TASK_ASSIGNED')
            ->delete();

        try {
            app(RequestSubmissionService::class)->submit(
                $this->submissionData(),
                $this->employee(),
                '127.0.0.1'
            );
            $this->fail('Missing notification configuration should abort submission.');
        } catch (ModelNotFoundException) {
            $this->assertSame(0, EmployeeRequest::query()->count());
            $this->assertSame(0, DB::table('workflow_instances')->count());
            $this->assertSame(0, DB::table('tasks')->count());
            $this->assertSame(0, DB::table('request_status_histories')->count());
            $this->assertSame(0, DB::table('notifications')->count());
        }
    }

    public function test_only_primary_or_acting_department_managers_are_resolved_as_approvers(): void
    {
        [$workflow] = $this->createWorkflowWithoutPublishedVersion();
        $version = $this->createVersion($workflow->id, 1, 'PUBLISHED');
        DB::table('workflow_rule_sets')->where('request_type_id', 1)->update([
            'default_workflow_version_id' => $version->id,
        ]);

        DB::table('users')->insert([
            'id' => 4,
            'name' => 'Backup Only',
            'department_id' => 1,
            'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
        ]);
        DB::table('role_user')->insert(['user_id' => 4, 'role_id' => 1]);
        DB::table('department_manager_assignments')->insert([
            'department_id' => 1,
            'user_id' => 4,
            'assignment_type' => 'BACKUP',
            'status_id' => $this->statusId('ACTIVE', 'MANAGER_ASSIGNMENT_STATUS'),
        ]);

        DB::table('users')->insert([
            'id' => 5,
            'name' => 'Acting Manager',
            'department_id' => 1,
            'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
        ]);
        DB::table('role_user')->insert(['user_id' => 5, 'role_id' => 1]);
        DB::table('department_manager_assignments')->insert([
            'department_id' => 1,
            'user_id' => 5,
            'assignment_type' => 'ACTING',
            'status_id' => $this->statusId('ACTIVE', 'MANAGER_ASSIGNMENT_STATUS'),
        ]);
        DB::table('department_manager_assignments')
            ->where('user_id', 2)
            ->update(['status_id' => $this->statusId('INACTIVE', 'MANAGER_ASSIGNMENT_STATUS')]);

        $response = $this->actingAs($this->employee())
            ->post(route('requests.store'), $this->submissionData());

        $response->assertSessionHasNoErrors();
        $this->assertSame(5, DB::table('tasks')->value('assigned_to'));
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
            $table->string('label')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('departments', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('department_name')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedInteger('account_status_id')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name');
        });

        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->dateTime('assigned_at')->nullable();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('request_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('setting_key', 100)->unique();
            $table->text('value');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('workflows', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id');
            $table->string('workflow_name');
            $table->text('description')->nullable();
            $table->unsignedInteger('status_id');
        });

        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_id');
            $table->integer('version_number');
            $table->unsignedInteger('status_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->unsignedInteger('source_workflow_version_id')->nullable();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamp('configuration_locked_at')->nullable();
            $table->timestamps();
            $table->unique(['workflow_id', 'version_number']);
        });

        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->integer('step_order');
            $table->string('step_name', 150);
            $table->string('assignee_type', 50);
            $table->unsignedInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->unsignedInteger('eligibility_role_id')->nullable();
            $table->unsignedBigInteger('eligibility_department_id')->nullable();
            $table->timestamps();
            $table->unique(['workflow_version_id', 'step_order']);
            $table->unique(['id', 'workflow_version_id']);
        });

        Schema::create('workflow_rule_sets', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id')->unique();
            $table->unsignedInteger('default_workflow_version_id')->nullable();
            $table->unsignedInteger('workflow_version_id')->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_rules', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_rule_set_id');
            $table->unsignedInteger('workflow_version_id');
            $table->string('rule_name', 150);
            $table->integer('priority');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedInteger('target_workflow_version_id')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_rule_conditions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_rule_id');
            $table->integer('condition_order');
            $table->string('field_key', 100);
            $table->string('operator', 30);
            $table->string('condition_value', 255);
            $table->string('condition_value_to', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('requests', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('reference_number', 100)->unique();
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('request_type_id');
            $table->unsignedBigInteger('department_id');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->json('request_data')->nullable();
            $table->unsignedInteger('status_id');
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('request_status_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_id');
            $table->unsignedInteger('old_status_id')->nullable();
            $table->unsignedInteger('new_status_id')->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->text('comment')->nullable();
            $table->dateTime('changed_at')->nullable();
        });

        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_id')->unique();
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('current_step_id')->nullable();
            $table->unsignedInteger('status_id');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['id', 'workflow_version_id']);
        });

        Schema::create('workflow_instance_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_instance_id');
            $table->unsignedInteger('workflow_version_id');
            $table->string('event_type');
            $table->unsignedInteger('from_step_id')->nullable();
            $table->unsignedInteger('to_step_id')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->text('description')->nullable();
            $table->dateTime('created_at')->nullable();
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_id');
            $table->unsignedBigInteger('assigned_to');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedInteger('workflow_instance_id')->nullable();
            $table->unsignedInteger('workflow_version_id')->nullable();
            $table->unsignedInteger('workflow_step_id')->nullable();
            $table->string('task_title');
            $table->text('description')->nullable();
            $table->unsignedInteger('status_id');
            $table->unsignedInteger('priority_id');
            $table->dateTime('due_date')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('department_manager_assignments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->string('assignment_type', 30);
            $table->unsignedInteger('status_id');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('active_primary_department_id')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('notification_type_id');
            $table->unsignedInteger('system_message_id')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('related_type', 100)->nullable();
            $table->unsignedInteger('related_id')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 100);
            $table->string('module', 100);
            $table->text('description')->nullable();
            $table->string('target_type', 100)->nullable();
            $table->unsignedInteger('target_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    private function seedBaseRecords(): void
    {
        $categoryIds = [];
        $statuses = [
            'ACCOUNT_STATUS' => ['ACTIVE'],
            'MANAGER_ASSIGNMENT_STATUS' => ['ACTIVE', 'INACTIVE'],
            'REQUEST_STATUS' => ['SUBMITTED'],
            'WORKFLOW_STATUS' => ['ACTIVE'],
            'WORKFLOW_VERSION_STATUS' => ['DRAFT', 'PUBLISHED', 'SUPERSEDED', 'ARCHIVED'],
            'WORKFLOW_INSTANCE_STATUS' => ['IN_PROGRESS'],
            'TASK_STATUS' => ['PENDING'],
            'TASK_PRIORITY' => ['NORMAL'],
            'NOTIFICATION_TYPE' => ['TASK_ASSIGNED'],
        ];

        foreach ($statuses as $categoryCode => $codes) {
            $categoryId = DB::table('lookup_categories')->insertGetId([
                'category_code' => $categoryCode,
                'is_active' => true,
            ]);
            $categoryIds[$categoryCode] = $categoryId;

            foreach ($codes as $code) {
                DB::table('lookup_values')->insert([
                    'category_id' => $categoryId,
                    'value_code' => $code,
                    'label' => $code,
                    'is_active' => true,
                ]);
            }
        }

        DB::table('departments')->insert([
            'id' => 1,
            'department_name' => 'Finance',
            'is_active' => true,
        ]);
        DB::table('users')->insert([
            [
                'id' => 1,
                'name' => 'Employee',
                'department_id' => 1,
                'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
            ],
            [
                'id' => 2,
                'name' => 'Department Manager',
                'department_id' => 1,
                'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
            ],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'Department Manager'],
            ['id' => 2, 'role_name' => 'Employee/Requester'],
        ]);
        DB::table('permissions')->insert([
            ['id' => 1, 'permission_name' => 'requests.submit'],
            ['id' => 2, 'permission_name' => 'requests.view'],
        ]);
        DB::table('role_user')->insert([
            ['user_id' => 1, 'role_id' => 2],
            ['user_id' => 2, 'role_id' => 1],
        ]);
        DB::table('permission_role')->insert([
            ['role_id' => 2, 'permission_id' => 1],
            ['role_id' => 2, 'permission_id' => 2],
        ]);
        DB::table('department_manager_assignments')->insert([
            'department_id' => 1,
            'user_id' => 2,
            'assignment_type' => 'PRIMARY',
            'status_id' => $this->statusId('ACTIVE', 'MANAGER_ASSIGNMENT_STATUS'),
        ]);
        DB::table('system_settings')->insert([
            'setting_key' => 'leave.maximum_duration_days',
            'value' => '20',
            'updated_by' => null,
        ]);
    }

    private function createPublishedWorkflow(
        string $assigneeType = 'ROLE',
        ?int $assignedUserId = null
    ): array {
        [$workflow, $ruleSetId] = $this->createWorkflowWithoutPublishedVersion();
        $version = $this->createVersion(
            $workflow->id,
            1,
            'DRAFT',
            $assigneeType,
            $assignedUserId
        );

        $this->versionService()->publishVersion($version, $this->employee());

        return [$workflow, $version, $ruleSetId];
    }

    private function createWorkflowWithoutPublishedVersion(): array
    {
        $requestTypeId = DB::table('request_types')->insertGetId([
            'type_name' => 'Leave Request',
            'is_active' => true,
        ]);
        $workflowId = DB::table('workflows')->insertGetId([
            'request_type_id' => $requestTypeId,
            'workflow_name' => 'Leave Workflow',
            'description' => 'Leave approvals',
            'status_id' => $this->statusId('ACTIVE', 'WORKFLOW_STATUS'),
        ]);
        $ruleSetId = DB::table('workflow_rule_sets')->insertGetId([
            'request_type_id' => $requestTypeId,
            'is_active' => true,
            'created_by' => 1,
        ]);

        return [Workflow::query()->findOrFail($workflowId), $ruleSetId];
    }

    private function createVersion(
        int $workflowId,
        int $number,
        string $status,
        string $assigneeType = 'ROLE',
        ?int $assignedUserId = null
    ): WorkflowVersion {
        $versionId = DB::table('workflow_versions')->insertGetId([
            'workflow_id' => $workflowId,
            'version_number' => $number,
            'status_id' => $this->statusId($status),
            'created_by' => 1,
        ]);

        DB::table('workflow_steps')->insert([
            'workflow_version_id' => $versionId,
            'step_order' => 1,
            'step_name' => 'Manager review',
            'assignee_type' => $assigneeType,
            'assigned_role_id' => $assigneeType === 'ROLE' ? 1 : null,
            'assigned_user_id' => $assignedUserId,
            'eligibility_role_id' => $assigneeType === 'USER' ? 2 : null,
            'eligibility_department_id' => $assigneeType === 'USER' ? 1 : null,
        ]);

        return WorkflowVersion::query()->findOrFail($versionId);
    }

    private function submissionData(string $title = 'Annual leave'): array
    {
        return [
            'request_type_id' => 1,
            'title' => $title,
            'description' => 'A request for annual leave.',
            'request_data' => [
                'leave_type' => 'Annual',
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-22',
                'reason' => 'Family leave',
            ],
        ];
    }

    private function versionService(): WorkflowVersionService
    {
        return new WorkflowVersionService(
            $this->createMock(WorkflowVersionRepositoryInterface::class)
        );
    }

    private function employee(): User
    {
        return User::query()->findOrFail(1);
    }

    private function statusId(string $valueCode, string $categoryCode = 'WORKFLOW_VERSION_STATUS'): int
    {
        return (int) DB::table('lookup_values')
            ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
            ->where('lookup_categories.category_code', $categoryCode)
            ->where('lookup_values.value_code', $valueCode)
            ->value('lookup_values.id');
    }
}
