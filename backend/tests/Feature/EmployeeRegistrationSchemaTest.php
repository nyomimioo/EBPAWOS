<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class EmployeeRegistrationSchemaTest extends TestCase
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

        foreach (['users', 'departments', 'positions'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->increments('id');
            });
        }
    }

    #[Test]
    public function migration_is_additive_repeatable_and_forward_only(): void
    {
        DB::table('users')->insert(['id' => 1]);
        $migration = $this->migration();

        $migration->up();
        $migration->up();

        $this->assertSame(1, DB::table('users')->count());
        $this->assertSame([
            'employee_user_id',
            'registered_by',
            'department_id',
            'position_id',
            'status',
            'registration_notes',
            'reviewed_by',
            'reviewed_at',
            'review_comments',
            'submitted_at',
        ], array_slice(Schema::getColumnListing('employee_registrations'), 1, 10));
        $this->assertTrue(Schema::hasTable('employee_registration_hr_assignments'));
        $this->assertTrue(Schema::hasTable('employee_registration_hr_assignment_state'));
        $this->assertSame(1, DB::table('employee_registration_hr_assignment_state')
            ->where('id', 1)
            ->count());
        $this->assertTrue(collect(Schema::getIndexes('employee_registration_hr_assignment_state'))
            ->contains(fn (array $index): bool => $index['unique']
                && $index['columns'] === ['current_assignment_id']));
        $this->assertFalse(Schema::hasTable('requests'));
        $this->assertFalse(Schema::hasTable('request_types'));

        try {
            $migration->down();
            $this->fail('The additive migration must not destroy employee registration data.');
        } catch (RuntimeException) {
            $this->assertTrue(Schema::hasTable('employee_registrations'));
        }
    }

    #[Test]
    public function missing_prerequisite_table_stops_before_creating_the_feature_table(): void
    {
        Schema::drop('positions');

        try {
            $this->migration()->up();
            $this->fail('A missing prerequisite should stop the migration.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('positions', $exception->getMessage());
        }

        $this->assertFalse(Schema::hasTable('employee_registrations'));
    }

    #[Test]
    public function incomplete_existing_feature_table_is_rejected_without_repairing_it(): void
    {
        Schema::create('employee_registrations', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('status');
        });

        try {
            $this->migration()->up();
            $this->fail('An incompatible existing feature table must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('employee_user_id', $exception->getMessage());
        }

        $this->assertSame(['id', 'status'], Schema::getColumnListing('employee_registrations'));
    }

    private function migration()
    {
        return require database_path(
            'migrations/2026_12_21_220000_create_employee_registrations_table.php'
        );
    }
}
