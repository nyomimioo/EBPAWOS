<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\PositionController;
use App\Models\Department;
use App\Models\Position;
use App\Models\Role;
use App\Repositories\PositionRepository;
use App\Services\PositionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PositionDirectoryPaginationTest extends TestCase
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

        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('merged_into_department_id')->nullable();
            $table->timestamps();
        });

        Schema::create('positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id');
            $table->string('position_name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('position_role', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('position_id');
            $table->foreignId('role_id');
            $table->timestamp('assigned_at')->nullable();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('position_id')->nullable();
        });
    }

    public function test_position_directory_paginates_filtered_results_and_preserves_query_string(): void
    {
        $department = Department::query()->create([
            'department_name' => 'Finance',
        ]);

        for ($index = 1; $index <= 21; $index++) {
            Position::query()->create([
                'department_id' => $department->id,
                'position_name' => sprintf('Analyst %02d', $index),
                'is_active' => true,
            ]);
        }

        for ($index = 1; $index <= 3; $index++) {
            Position::query()->create([
                'department_id' => $department->id,
                'position_name' => sprintf('Inactive Analyst %02d', $index),
                'is_active' => false,
            ]);
        }

        request()->query->add([
            'search' => 'Analyst',
            'department_id' => $department->id,
            'status' => 'active',
        ]);

        $paginator = (new PositionRepository(new Position))
            ->paginateSearch('Analyst', (int) $department->id, true, 10);

        $this->assertSame(21, $paginator->total());
        $this->assertCount(10, $paginator->items());
        $this->assertSame(3, $paginator->lastPage());
        $this->assertStringContainsString('search=Analyst', $paginator->url(2));
        $this->assertStringContainsString('department_id='.$department->id, $paginator->url(2));
        $this->assertStringContainsString('status=active', $paginator->url(2));
    }

    public function test_unpaginated_position_search_remains_available_for_existing_callers(): void
    {
        $department = Department::query()->create([
            'department_name' => 'Human Resources',
        ]);

        for ($index = 1; $index <= 12; $index++) {
            Position::query()->create([
                'department_id' => $department->id,
                'position_name' => sprintf('Officer %02d', $index),
                'is_active' => true,
            ]);
        }

        $positions = (new PositionRepository(new Position))
            ->search('', (int) $department->id, true);

        $this->assertCount(12, $positions);
    }

    public function test_registration_position_lookup_includes_all_assignable_roles_but_excludes_admin_only_positions(): void
    {
        $department = Department::query()->create([
            'department_name' => 'Operations',
        ]);
        $requester = Role::query()->create([
            'role_name' => 'Employee/Requester',
            'is_active' => true,
        ]);
        $manager = Role::query()->create([
            'role_name' => 'Department Manager',
            'is_active' => true,
        ]);
        $administrator = Role::query()->create([
            'role_name' => 'System Administrator',
            'is_active' => true,
        ]);
        $inactiveRole = Role::query()->create([
            'role_name' => 'Inactive Role',
            'is_active' => false,
        ]);
        $eligiblePosition = Position::query()->create([
            'department_id' => $department->id,
            'position_name' => 'Operations Manager',
            'is_active' => true,
        ]);
        $adminOnlyPosition = Position::query()->create([
            'department_id' => $department->id,
            'position_name' => 'Admin-only position',
            'is_active' => true,
        ]);
        $eligiblePosition->roles()->attach([
            $requester->id,
            $manager->id,
            $administrator->id,
            $inactiveRole->id,
        ]);
        $adminOnlyPosition->roles()->attach($administrator->id);

        $controller = new PositionController(
            new PositionService(new PositionRepository(new Position))
        );
        $positions = $controller->byDepartment((int) $department->id)->getData(true);

        $this->assertCount(1, $positions);
        $this->assertSame((int) $eligiblePosition->id, (int) $positions[0]['id']);
        $this->assertSame(
            ['Employee/Requester', 'Department Manager'],
            $positions[0]['roles']
        );
    }
}
