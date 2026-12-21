<?php

namespace Tests\Feature;

use App\Filters\AuditLogFilter;
use App\Filters\DepartmentFilter;
use App\Filters\EmployeeFilter;
use App\Filters\FilterInput;
use App\Filters\NotificationFilter;
use App\Filters\RequestFilter;
use App\Filters\TaskFilter;
use App\Filters\WorkflowFilter;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Notification;
use App\Models\Request as EmployeeRequest;
use App\Models\Task;
use App\Models\User;
use App\Models\Workflow;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReusableFilterArchitectureTest extends TestCase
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
    }

    public function test_employee_search_and_date_filters_narrow_the_scoped_employee_query(): void
    {
        $this->insertUser(1, 'Alice Manager', 10, 'alice@company.test', 'private@personal.test', '2026-03-01 09:00:00');
        $this->insertUser(2, 'Alice Outside', 20, 'outside@company.test', 'outside@personal.test', '2026-03-01 12:00:00');

        $filter = new EmployeeFilter;
        $scopedQuery = User::query()->where('users.department_id', 10);
        $result = $filter->paginate($scopedQuery, [
            'search' => 'alice',
            'date_from' => '2026-03-01',
            'date_to' => '2026-03-01',
            'per_page' => 10,
        ]);

        $this->assertSame([1], $result->getCollection()->modelKeys());
        $this->assertSame(1, $result->total());

        $personalEmailSearch = $filter->paginate(
            User::query()->where('users.department_id', 10),
            ['search' => 'private@personal.test']
        );
        $this->assertSame(0, $personalEmailSearch->total());

        $narrowedOutsideDepartment = $filter->paginate(
            User::query()->where('users.department_id', 10),
            ['department_id' => 20]
        );
        $this->assertSame(0, $narrowedOutsideDepartment->total());
    }

    public function test_request_filter_preserves_authorized_scope_and_inclusive_date_bounds(): void
    {
        $this->insertUser(1, 'Requester One', 10, 'one@company.test', null, '2026-01-01 00:00:00');
        $this->insertUser(2, 'Requester Two', 20, 'two@company.test', null, '2026-01-01 00:00:00');
        $this->insertRequest(1, 1, 10, 'REQ-001', '2026-03-01 00:00:00');
        $this->insertRequest(2, 1, 10, 'REQ-002', '2026-03-01 23:59:59');
        $this->insertRequest(3, 2, 20, 'REQ-003', '2026-03-01 12:00:00');

        $filter = new RequestFilter;
        $result = $filter->paginate(
            EmployeeRequest::query()->where('requests.department_id', 10),
            [
                'date_from' => '2026-03-01',
                'date_to' => '2026-03-01',
                'per_page' => 10,
            ]
        );

        $this->assertSame([2, 1], $result->getCollection()->modelKeys());
        $this->assertSame(2, $result->total());

        $outsideDepartment = $filter->paginate(
            EmployeeRequest::query()->where('requests.department_id', 10),
            ['department_id' => 20]
        );
        $this->assertSame(0, $outsideDepartment->total());
    }

    public function test_workflow_version_and_publication_filters_must_match_the_same_version(): void
    {
        DB::table('workflows')->insert([
            ['id' => 1, 'workflow_name' => 'Mixed versions', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'],
            ['id' => 2, 'workflow_name' => 'Published version one', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'],
        ]);
        DB::table('workflow_versions')->insert([
            ['id' => 1, 'workflow_id' => 1, 'version_number' => 1, 'status_id' => 10],
            ['id' => 2, 'workflow_id' => 1, 'version_number' => 2, 'status_id' => 11],
            ['id' => 3, 'workflow_id' => 2, 'version_number' => 1, 'status_id' => 11],
        ]);

        $result = (new WorkflowFilter)->paginate(Workflow::query(), [
            'version_number' => 1,
            'publication_status_id' => 11,
        ]);

        $this->assertSame([2], $result->getCollection()->modelKeys());
    }

    public function test_department_status_filters_only_narrow_the_authorized_department_query(): void
    {
        DB::table('departments')->insert([
            ['id' => 1, 'department_name' => 'Active Unit', 'description' => '', 'is_active' => true, 'merged_into_department_id' => null, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'],
            ['id' => 2, 'department_name' => 'Inactive Unit', 'description' => '', 'is_active' => false, 'merged_into_department_id' => null, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'],
            ['id' => 3, 'department_name' => 'Merged Unit', 'description' => '', 'is_active' => false, 'merged_into_department_id' => 1, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'],
        ]);

        $filter = new DepartmentFilter;
        $authorized = Department::query()->whereIn('departments.id', [1, 2]);
        $active = $filter->paginate($authorized, ['status' => 'active']);
        $merged = $filter->paginate($authorized, ['status' => 'merged']);

        $this->assertSame([1], $active->getCollection()->modelKeys());
        $this->assertSame(0, $merged->total());
    }

    public function test_task_filters_and_pagination_remain_inside_the_scoped_task_query(): void
    {
        DB::table('workflow_steps')->insert([
            ['id' => 1, 'step_name' => 'Manager review', 'assigned_role_id' => 5, 'eligibility_role_id' => null],
            ['id' => 2, 'step_name' => 'Finance review', 'assigned_role_id' => 6, 'eligibility_role_id' => null],
        ]);
        for ($id = 1; $id <= 11; $id++) {
            DB::table('tasks')->insert([
                'id' => $id,
                'workflow_step_id' => 1,
                'assigned_to' => 100,
                'task_title' => 'Task '.$id,
                'description' => '',
                'status_id' => 20,
                'created_at' => '2026-03-01 00:00:00',
                'updated_at' => '2026-03-01 00:00:00',
            ]);
        }
        DB::table('tasks')->insert([
            ['id' => 12, 'workflow_step_id' => 1, 'assigned_to' => 200, 'task_title' => 'Outside assignee', 'description' => '', 'status_id' => 20, 'created_at' => '2026-03-01 00:00:00', 'updated_at' => '2026-03-01 00:00:00'],
            ['id' => 13, 'workflow_step_id' => 2, 'assigned_to' => 100, 'task_title' => 'Other role', 'description' => '', 'status_id' => 20, 'created_at' => '2026-03-01 00:00:00', 'updated_at' => '2026-03-01 00:00:00'],
        ]);

        $filter = new TaskFilter;
        $result = $filter->paginate(
            Task::query()->where('tasks.assigned_to', 100),
            ['assigned_role_id' => 5, 'per_page' => 10]
        );
        app('request')->query->replace([
            'assigned_role_id' => 5,
            'per_page' => 10,
            'page' => 2,
            'unknown_filter' => 'not-retained',
        ]);
        $secondPage = $filter->paginate(
            Task::query()->where('tasks.assigned_to', 100),
            ['assigned_role_id' => 5, 'per_page' => 10]
        );
        $wideningAttempt = $filter->paginate(
            Task::query()->where('tasks.assigned_to', 100),
            ['assigned_role_id' => 5, 'assignee_id' => 200]
        );

        $this->assertCount(10, $result->getCollection());
        $this->assertSame(11, $result->total());
        $this->assertSame(2, $secondPage->currentPage());
        $this->assertSame([1], $secondPage->getCollection()->modelKeys());
        $this->assertStringContainsString('assigned_role_id=5', $secondPage->url(1));
        $this->assertStringContainsString('per_page=10', $secondPage->url(1));
        $this->assertStringNotContainsString('unknown_filter', $secondPage->url(1));
        $this->assertSame(0, $wideningAttempt->total());
    }

    public function test_notification_filters_keep_recipient_scope_and_date_bounds(): void
    {
        DB::table('notifications')->insert([
            ['id' => 1, 'user_id' => 10, 'title' => 'Unread notice', 'message' => 'Current', 'notification_type_id' => 1, 'read_at' => null, 'created_at' => '2026-03-01 23:59:59', 'updated_at' => '2026-03-01 23:59:59'],
            ['id' => 2, 'user_id' => 10, 'title' => 'Read notice', 'message' => 'Old', 'notification_type_id' => 1, 'read_at' => '2026-03-01 23:00:00', 'created_at' => '2026-03-01 00:00:00', 'updated_at' => '2026-03-01 23:00:00'],
            ['id' => 3, 'user_id' => 20, 'title' => 'Other user', 'message' => 'Private', 'notification_type_id' => 1, 'read_at' => null, 'created_at' => '2026-03-01 12:00:00', 'updated_at' => '2026-03-01 12:00:00'],
        ]);

        $result = (new NotificationFilter)->paginate(
            Notification::query()->where('notifications.user_id', 10),
            ['status' => 'unread', 'date_from' => '2026-03-01', 'date_to' => '2026-03-01']
        );

        $this->assertSame([1], $result->getCollection()->modelKeys());
        $this->assertSame(1, $result->total());
    }

    public function test_audit_filters_support_actor_and_date_restrictions(): void
    {
        DB::table('audit_logs')->insert([
            ['id' => 1, 'user_id' => 10, 'action' => 'UPDATED', 'module' => 'users', 'description' => 'Inside date', 'target_type' => 'User', 'ip_address' => '127.0.0.1', 'created_at' => '2026-03-01 23:59:59', 'updated_at' => '2026-03-01 23:59:59'],
            ['id' => 2, 'user_id' => 20, 'action' => 'UPDATED', 'module' => 'users', 'description' => 'Other actor', 'target_type' => 'User', 'ip_address' => '127.0.0.1', 'created_at' => '2026-03-01 12:00:00', 'updated_at' => '2026-03-01 12:00:00'],
            ['id' => 3, 'user_id' => 10, 'action' => 'UPDATED', 'module' => 'users', 'description' => 'Outside date', 'target_type' => 'User', 'ip_address' => '127.0.0.1', 'created_at' => '2026-03-02 00:00:00', 'updated_at' => '2026-03-02 00:00:00'],
        ]);

        $result = (new AuditLogFilter)->paginate(AuditLog::query(), [
            'actor_id' => 10,
            'date_from' => '2026-03-01',
            'date_to' => '2026-03-01',
        ]);

        $this->assertSame([1], $result->getCollection()->modelKeys());
    }

    public function test_invalid_sort_and_reversed_date_ranges_are_rejected(): void
    {
        $filter = new EmployeeFilter;

        try {
            FilterInput::validateQuery(
                Request::create('/?sort_by=name%3Bdrop%20table%20users', 'GET'),
                $filter
            );
            $this->fail('An unlisted sort key must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        try {
            FilterInput::validateQuery(
                Request::create('/?date_from=2026-03-02&date_to=2026-03-01', 'GET'),
                $filter
            );
            $this->fail('A reversed date range must be rejected.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('employee_number')->nullable();
            $table->string('company_email')->nullable();
            $table->string('personal_email')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('position_id')->nullable();
            $table->unsignedBigInteger('account_status_id')->nullable();
            $table->unsignedBigInteger('onboarding_status_id')->nullable();
            $table->timestamps();
        });
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('merged_into_department_id')->nullable();
            $table->timestamps();
        });
        Schema::create('request_types', function (Blueprint $table): void {
            $table->id();
            $table->string('type_name');
            $table->timestamps();
        });
        Schema::create('requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_number')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('request_type_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('status_id')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->id();
            $table->string('step_name')->nullable();
            $table->unsignedBigInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('eligibility_role_id')->nullable();
            $table->timestamps();
        });
        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_id')->nullable();
            $table->unsignedInteger('version_number')->nullable();
            $table->unsignedBigInteger('status_id')->nullable();
            $table->timestamps();
        });
        Schema::create('workflows', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_type_id')->nullable();
            $table->string('workflow_name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('status_id')->nullable();
            $table->timestamps();
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_step_id')->nullable();
            $table->unsignedBigInteger('workflow_version_id')->nullable();
            $table->unsignedBigInteger('request_id')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->string('task_title')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('status_id')->nullable();
            $table->timestamp('due_date')->nullable();
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('notification_type_id')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action')->nullable();
            $table->string('module')->nullable();
            $table->text('description')->nullable();
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
    }

    private function insertUser(
        int $id,
        string $name,
        int $departmentId,
        string $companyEmail,
        ?string $personalEmail,
        string $createdAt
    ): void {
        DB::table('users')->insert([
            'id' => $id,
            'name' => $name,
            'employee_number' => 'EMP-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT),
            'company_email' => $companyEmail,
            'personal_email' => $personalEmail,
            'department_id' => $departmentId,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function insertRequest(
        int $id,
        int $userId,
        int $departmentId,
        string $reference,
        string $submittedAt
    ): void {
        DB::table('requests')->insert([
            'id' => $id,
            'user_id' => $userId,
            'department_id' => $departmentId,
            'reference_number' => $reference,
            'title' => 'Request '.$reference,
            'status_id' => 1,
            'submitted_at' => $submittedAt,
            'created_at' => $submittedAt,
            'updated_at' => $submittedAt,
        ]);
    }
}
