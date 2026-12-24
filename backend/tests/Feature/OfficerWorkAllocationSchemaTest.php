<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class OfficerWorkAllocationSchemaTest extends TestCase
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

        foreach ([
            'users',
            'roles',
            'departments',
            'request_types',
            'workflow_steps',
            'task_assignment_histories',
            'lookup_values',
            'hr_registration_owner_assignments',
        ] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->increments('id');

                if ($name === 'task_assignment_histories') {
                    $table->unsignedInteger('task_id');
                    $table->unsignedBigInteger('previous_assigned_to')->nullable();
                    $table->unsignedBigInteger('new_assigned_to');
                    $table->unsignedBigInteger('reassigned_by');
                    $table->text('reason')->nullable();
                    $table->dateTime('assigned_at');
                    $table->string('assignment_basis', 32)->nullable();
                    $table->json('assignment_snapshot')->nullable();
                }
            });
        }
    }

    public function test_migration_is_additive_and_repeatable(): void
    {
        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasTable('officer_responsibility_definitions'));
        $this->assertTrue(Schema::hasTable('officer_responsibility_request_types'));
        $this->assertTrue(Schema::hasTable('officer_work_allocations'));
        $this->assertTrue(Schema::hasTable('officer_work_allocation_scopes'));
        $this->assertTrue(Schema::hasTable('officer_work_allocation_histories'));
        $this->assertTrue(Schema::hasTable('officer_acting_work_allocations'));
        $this->assertTrue(Schema::hasTable('hr_registration_owner_assignment_histories'));
        $this->assertTrue(Schema::hasColumn('workflow_steps', 'officer_responsibility_id'));
        $this->assertTrue(Schema::hasColumn('task_assignment_histories', 'officer_work_assignment_id'));
        $this->assertTrue(Schema::hasColumn('task_assignment_histories', 'request_department_id'));
        $this->assertTrue(Schema::hasColumn('task_assignment_histories', 'request_type_id'));
        $this->assertTrue(Schema::hasIndex(
            'officer_work_allocation_scopes',
            ['allocation_id', 'department_id', 'request_type_id'],
            'unique'
        ));
        $this->assertTrue(collect(Schema::getForeignKeys('hr_registration_owner_assignment_histories'))
            ->contains(fn (array $foreignKey): bool => $foreignKey['foreign_table'] === 'hr_registration_owner_assignments'));
    }

    public function test_partial_schema_is_rejected_without_creating_more_objects(): void
    {
        Schema::create('officer_work_allocations', function (Blueprint $table): void {
            $table->id();
        });

        try {
            $this->migration()->up();
            $this->fail('A partial dynamic allocation schema must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('partially present', $exception->getMessage());
        }

        $this->assertFalse(Schema::hasTable('officer_responsibility_definitions'));
        $this->assertFalse(Schema::hasTable('officer_acting_work_allocations'));
    }

    public function test_down_is_forward_only(): void
    {
        $migration = $this->migration();
        $migration->up();

        try {
            $migration->down();
            $this->fail('The forward-only migration must refuse rollback.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('forward-only', $exception->getMessage());
        }
    }

    private function migration(): object
    {
        return require database_path(
            'migrations/2026_12_21_160000_add_dynamic_officer_work_allocations.php'
        );
    }
}
