<?php

namespace Tests\Feature;

use App\Contracts\DepartmentRepositoryInterface;
use App\Models\Department;
use App\Models\DepartmentManagerAssignment;
use App\Models\User;
use App\Services\DepartmentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class DepartmentMergeAndSeparationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.foreign_key_constraints' => false,
        ]);
        DB::purge('sqlite');

        $this->createSchema();
    }

    public function test_merge_creates_a_new_department_and_separation_restores_original_employees_and_managers(): void
    {
        $this->seedLookupValues();

        $first = Department::query()->create([
            'department_name' => 'Finance',
            'description' => 'Finance description',
            'is_active' => true,
        ]);
        $second = Department::query()->create([
            'department_name' => 'Operations',
            'description' => 'Operations description',
            'is_active' => true,
        ]);

        $firstManager = $this->createManager('First Manager', $first);
        $secondManager = $this->createManager('Second Manager', $second);
        $firstEmployee = User::query()->create([
            'name' => 'First Employee',
            'department_id' => $first->id,
            'account_status_id' => 5,
        ]);
        $secondEmployee = User::query()->create([
            'name' => 'Second Employee',
            'department_id' => $second->id,
            'account_status_id' => 5,
        ]);
        $actor = User::query()->create([
            'name' => 'Administrator',
            'department_id' => null,
            'account_status_id' => 5,
        ]);
        $this->createPrimaryAssignment($first, $firstManager, $actor);
        $this->createPrimaryAssignment($second, $secondManager, $actor);

        $service = new DepartmentService(Mockery::mock(DepartmentRepositoryInterface::class));
        $merged = $service->mergeDepartments([
            'department_ids' => [$first->id, $second->id],
            'department_name' => 'Corporate Services',
            'description' => 'Combined services team',
            'officer_role_id' => 2,
            'primary_manager_id' => $firstManager->id,
            'backup_manager_id' => $secondManager->id,
            'reason' => 'Organizational consolidation',
        ], $actor, '127.0.0.1');

        $this->assertSame('Corporate Services', $merged->department_name);
        $this->assertSame(2, $merged->officer_role_id);
        $this->assertSame($merged->id, $first->fresh()->merged_into_department_id);
        $this->assertSame($merged->id, $second->fresh()->merged_into_department_id);
        $this->assertSame($merged->id, $firstEmployee->fresh()->department_id);
        $this->assertSame($merged->id, $secondEmployee->fresh()->department_id);
        $this->assertSame(
            2,
            DepartmentManagerAssignment::query()
                ->where('department_id', $merged->id)
                ->where('status_id', 1)
                ->count()
        );
        $this->assertSame(
            $firstManager->id,
            DepartmentManagerAssignment::query()
                ->where('department_id', $merged->id)
                ->where('assignment_type', 'PRIMARY')
                ->value('user_id')
        );
        $this->assertSame(
            $secondManager->id,
            DepartmentManagerAssignment::query()
                ->where('department_id', $merged->id)
                ->where('assignment_type', 'BACKUP')
                ->value('user_id')
        );

        $service->separateDepartment($merged, 'Restore prior structure', $actor, '127.0.0.1');

        $this->assertTrue($first->fresh()->is_active);
        $this->assertTrue($second->fresh()->is_active);
        $this->assertNull($first->fresh()->merged_into_department_id);
        $this->assertNull($second->fresh()->merged_into_department_id);
        $this->assertSame($first->id, $firstEmployee->fresh()->department_id);
        $this->assertSame($second->id, $secondEmployee->fresh()->department_id);
        $this->assertSame($first->id, DepartmentManagerAssignment::query()
            ->where('user_id', $firstManager->id)
            ->where('status_id', 1)
            ->where('assignment_type', 'PRIMARY')
            ->value('active_primary_department_id'));
        $this->assertSame($second->id, DepartmentManagerAssignment::query()
            ->where('user_id', $secondManager->id)
            ->where('status_id', 1)
            ->where('assignment_type', 'PRIMARY')
            ->value('active_primary_department_id'));
        $this->assertFalse($merged->fresh()->is_active);
    }

    public function test_separation_refuses_to_orphan_employees_added_after_the_merge(): void
    {
        $this->seedLookupValues();
        $first = Department::query()->create([
            'department_name' => 'Finance',
            'is_active' => true,
        ]);
        $second = Department::query()->create([
            'department_name' => 'Operations',
            'is_active' => true,
        ]);
        $actor = User::query()->create([
            'name' => 'Administrator',
            'department_id' => null,
            'account_status_id' => 5,
        ]);
        $service = new DepartmentService(Mockery::mock(DepartmentRepositoryInterface::class));
        $merged = $service->mergeDepartments([
            'department_ids' => [$first->id, $second->id],
            'department_name' => 'Corporate Services',
            'reason' => 'Organizational consolidation',
        ], $actor, '127.0.0.1');
        User::query()->create([
            'name' => 'New Employee',
            'department_id' => $merged->id,
            'account_status_id' => 5,
        ]);

        $this->expectException(ValidationException::class);
        $service->separateDepartment($merged, 'Restore prior structure', $actor, '127.0.0.1');
    }

    private function createManager(string $name, Department $department): User
    {
        $manager = User::query()->create([
            'name' => $name,
            'department_id' => $department->id,
            'account_status_id' => 5,
        ]);
        DB::table('role_user')->insert([
            'user_id' => $manager->id,
            'role_id' => 1,
        ]);

        return $manager;
    }

    private function createPrimaryAssignment(
        Department $department,
        User $manager,
        User $actor
    ): void {
        DepartmentManagerAssignment::query()->create([
            'department_id' => $department->id,
            'user_id' => $manager->id,
            'assigned_by' => $actor->id,
            'assignment_type' => 'PRIMARY',
            'status_id' => 1,
            'start_date' => now()->toDateString(),
            'active_primary_department_id' => $department->id,
        ]);
    }

    private function seedLookupValues(): void
    {
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'MANAGER_ASSIGNMENT_STATUS', 'is_active' => true],
            ['id' => 2, 'category_code' => 'TASK_STATUS', 'is_active' => true],
            ['id' => 3, 'category_code' => 'ACCOUNT_STATUS', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'ACTIVE', 'label' => 'Active', 'is_active' => true],
            ['id' => 2, 'category_id' => 1, 'value_code' => 'INACTIVE', 'label' => 'Inactive', 'is_active' => true],
            ['id' => 3, 'category_id' => 2, 'value_code' => 'PENDING', 'label' => 'Pending', 'is_active' => true],
            ['id' => 4, 'category_id' => 2, 'value_code' => 'IN_PROGRESS', 'label' => 'In Progress', 'is_active' => true],
            ['id' => 5, 'category_id' => 3, 'value_code' => 'ACTIVE', 'label' => 'Active', 'is_active' => true],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'Department Manager', 'is_active' => true],
            ['id' => 2, 'role_name' => 'IT Officer', 'is_active' => true],
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('lookup_categories', function (Blueprint $table) {
            $table->increments('id');
            $table->string('category_code');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('lookup_values', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->string('label');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('department_name')->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('officer_role_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('deactivated_at')->nullable();
            $table->text('deactivation_reason')->nullable();
            $table->unsignedBigInteger('merged_into_department_id')->nullable();
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedInteger('account_status_id');
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('role_user', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');
        });
        Schema::create('tasks', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('assigned_to');
            $table->unsignedInteger('status_id');
        });
        Schema::create('department_manager_assignments', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->string('assignment_type');
            $table->unsignedInteger('status_id');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('active_primary_department_id')->nullable()->unique();
            $table->dateTime('effective_start_at')->nullable();
            $table->dateTime('effective_end_at')->nullable();
            $table->unsignedBigInteger('previous_primary_user_id')->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('module');
            $table->text('description')->nullable();
            $table->string('target_type')->nullable();
            $table->unsignedInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        $migration = require database_path(
            'migrations/2026_12_23_000000_create_department_merge_snapshots_table.php'
        );
        $migration->up();
    }
}
