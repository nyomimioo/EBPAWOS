<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class OfficerActingAssignmentSchemaTest extends TestCase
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
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
        });
        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('value_code');
        });
        DB::table('departments')->insert([
            'id' => 17,
            'department_name' => 'Existing Department',
        ]);
    }

    public function test_migration_pretend_inspects_real_schema_without_creating_tables(): void
    {
        $migration = $this->migration();
        $tableExistsDuringRawPretend = null;
        DB::connection()->pretend(function () use (&$tableExistsDuringRawPretend): void {
            $tableExistsDuringRawPretend = Schema::hasTable('departments');
        });

        $this->assertTrue(Schema::hasTable('departments'));
        $this->assertFalse($tableExistsDuringRawPretend);

        $queries = DB::connection()->pretend(fn () => $migration->up());
        $sql = implode("\n", array_column($queries, 'query'));

        $this->assertStringContainsString('officer_acting_assignments', $sql);
        $this->assertStringContainsString('officer_acting_assignment_histories', $sql);
        $this->assertFalse(Schema::hasTable('officer_acting_assignments'));
        $this->assertFalse(Schema::hasTable('officer_acting_assignment_histories'));
        $this->assertSame('Existing Department', DB::table('departments')->where('id', 17)->value('department_name'));
    }

    public function test_migration_is_repeatable_and_preserves_existing_assignment_rows(): void
    {
        $migration = $this->migration();
        $migration->up();

        $assignmentId = DB::table('officer_acting_assignments')->insertGetId([
            'department_id' => 17,
            'officer_role_id' => 4,
            'original_officer_id' => 10,
            'acting_officer_id' => 11,
            'assigned_by' => 12,
            'status_id' => 1,
            'effective_start_at' => now(),
            'effective_end_at' => now()->addDay(),
            'reason' => 'Preservation test.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('officer_acting_assignment_histories')->insert([
            'officer_acting_assignment_id' => $assignmentId,
            'event_type' => 'CREATED',
            'department_id' => 17,
            'officer_role_id' => 4,
            'original_officer_id' => 10,
            'acting_officer_id' => 11,
            'performed_by' => 12,
            'status_id' => 1,
            'effective_start_at' => now(),
            'effective_end_at' => now()->addDay(),
            'created_at' => now(),
        ]);

        $migration->up();

        $this->assertSame(1, DB::table('officer_acting_assignments')->count());
        $this->assertSame(1, DB::table('officer_acting_assignment_histories')->count());
    }

    public function test_missing_required_table_fails_outside_pretend(): void
    {
        Schema::drop('roles');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Officer Acting Assignment requires the existing roles table.'
        );

        $this->migration()->up();
    }

    public function test_down_is_forward_only_and_does_not_remove_history_or_assignments(): void
    {
        $migration = $this->migration();
        $migration->up();
        DB::table('officer_acting_assignment_histories')->insert([
            'officer_acting_assignment_id' => 1,
            'event_type' => 'CREATED',
            'department_id' => 17,
            'officer_role_id' => 4,
            'original_officer_id' => 10,
            'acting_officer_id' => 11,
            'performed_by' => 12,
            'status_id' => 1,
            'effective_start_at' => now(),
            'effective_end_at' => now()->addDay(),
            'created_at' => now(),
        ]);

        try {
            $migration->down();
            $this->fail('The forward-only migration must refuse rollback.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('forward-only', $exception->getMessage());
        }

        $this->assertSame(1, DB::table('officer_acting_assignment_histories')->count());
        $this->assertTrue(Schema::hasTable('officer_acting_assignments'));
    }

    private function migration(): object
    {
        return require database_path(
            'migrations/2026_12_19_060000_create_officer_acting_assignments_table.php'
        );
    }
}
