<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DepartmentManagerActingAssignmentSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');

        $this->createSchema();
    }

    public function test_adds_lifecycle_metadata_and_history_without_changing_existing_rows(): void
    {
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Primary'],
            ['id' => 2, 'name' => 'Acting'],
        ]);
        DB::table('departments')->insert([
            'id' => 1,
            'department_name' => 'Finance',
        ]);
        DB::table('lookup_values')->insert([
            'id' => 1,
            'value_code' => 'ACTIVE',
        ]);
        DB::table('department_manager_assignments')->insert([
            'id' => 1,
            'department_id' => 1,
            'user_id' => 1,
            'assigned_by' => 1,
            'assignment_type' => 'PRIMARY',
            'status_id' => 1,
            'reason' => 'Existing primary',
            'effective_start_at' => null,
            'effective_end_at' => null,
        ]);

        $migration = require database_path(
            'migrations/2026_12_19_050000_add_department_manager_acting_assignment_lifecycle.php'
        );
        $migration->up();

        foreach ([
            'previous_primary_user_id',
            'activated_at',
            'revoked_at',
            'revoked_by',
            'revocation_reason',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('department_manager_assignments', $column)
            );
        }

        $this->assertTrue(
            Schema::hasTable('department_manager_assignment_histories')
        );
        $this->assertTrue(
            Schema::hasIndex(
                'department_manager_assignments',
                'dmaa_prev_primary_idx'
            )
        );
        $this->assertTrue(
            Schema::hasIndex(
                'department_manager_assignments',
                'dmaa_revoked_by_idx'
            )
        );

        $assignment = DB::table('department_manager_assignments')->where('id', 1)->first();
        $this->assertSame('PRIMARY', $assignment->assignment_type);
        $this->assertSame('Existing primary', $assignment->reason);
        $this->assertNull($assignment->previous_primary_user_id);
        $this->assertNull($assignment->revoked_at);

        $historyColumns = collect(
            DB::select('PRAGMA table_xinfo("department_manager_assignment_histories")')
        )->keyBy('name');
        $this->assertTrue($historyColumns->has('department_manager_assignment_id'));
        $this->assertTrue($historyColumns->has('event_type'));
        $this->assertTrue($historyColumns->has('acting_user_id'));
        $this->assertTrue($historyColumns->has('previous_primary_user_id'));
        $this->assertTrue($historyColumns->has('performed_by'));
        $this->assertTrue($historyColumns->has('effective_start_at'));
        $this->assertTrue($historyColumns->has('effective_end_at'));

        $foreignKeys = collect(
            Schema::getForeignKeys('department_manager_assignment_histories')
        );
        $this->assertNotNull(
            $foreignKeys->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['department_manager_assignment_id'])
        );
        $this->assertNotNull(
            $foreignKeys->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['acting_user_id'])
        );
    }

    public function test_down_is_forward_only_and_preserves_history(): void
    {
        $migration = require database_path(
            'migrations/2026_12_19_050000_add_department_manager_acting_assignment_lifecycle.php'
        );
        $migration->up();

        try {
            $migration->down();
            $this->fail('The forward-only migration unexpectedly rolled back.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(
                'rollback must not delete history records',
                $exception->getMessage()
            );
        }

        $this->assertTrue(
            Schema::hasTable('department_manager_assignment_histories')
        );

        foreach ([
            'previous_primary_user_id',
            'activated_at',
            'revoked_at',
            'revoked_by',
            'revocation_reason',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('department_manager_assignments', $column)
            );
        }

        $this->assertTrue(
            Schema::hasColumn('department_manager_assignments', 'assignment_type')
        );
    }

    public function test_existing_history_table_missing_indexes_and_foreign_keys_is_repaired(): void
    {
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Primary'],
            ['id' => 2, 'name' => 'Acting'],
        ]);
        DB::table('departments')->insert([
            'id' => 1,
            'department_name' => 'Finance',
        ]);
        DB::table('lookup_values')->insert([
            'id' => 1,
            'value_code' => 'ACTIVE',
        ]);
        DB::table('department_manager_assignments')->insert([
            'id' => 1,
            'department_id' => 1,
            'user_id' => 1,
            'assigned_by' => 1,
            'assignment_type' => 'PRIMARY',
            'status_id' => 1,
        ]);

        Schema::create('department_manager_assignment_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('department_manager_assignment_id');
            $table->string('event_type', 50);
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('acting_user_id');
            $table->unsignedBigInteger('previous_primary_user_id')->nullable();
            $table->unsignedBigInteger('performed_by');
            $table->string('assignment_type', 30);
            $table->unsignedInteger('status_id');
            $table->dateTime('effective_start_at');
            $table->dateTime('effective_end_at');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::table('department_manager_assignment_histories')->insert([
            'department_manager_assignment_id' => 1,
            'event_type' => 'CREATED',
            'department_id' => 1,
            'acting_user_id' => 2,
            'previous_primary_user_id' => 1,
            'performed_by' => 1,
            'assignment_type' => 'ACTING',
            'status_id' => 1,
            'effective_start_at' => '2026-12-18 00:00:00',
            'effective_end_at' => '2026-12-19 00:00:00',
            'reason' => 'Existing history',
        ]);

        $migration = require database_path(
            'migrations/2026_12_19_050000_add_department_manager_acting_assignment_lifecycle.php'
        );
        $migration->up();

        $this->assertSame(
            'Existing history',
            DB::table('department_manager_assignment_histories')->value('reason')
        );
        $this->assertTrue(
            Schema::hasIndex(
                'department_manager_assignment_histories',
                'dmh_dept_idx'
            )
        );
        $this->assertTrue(
            Schema::hasIndex(
                'department_manager_assignment_histories',
                'dmh_status_idx'
            )
        );

        $foreignKeys = collect(
            Schema::getForeignKeys('department_manager_assignment_histories')
        );
        $this->assertSame(
            6,
            $foreignKeys->count()
        );
    }

    public function test_existing_lifecycle_columns_are_preserved(): void
    {
        Schema::table('department_manager_assignments', function (Blueprint $table): void {
            $table->unsignedBigInteger('previous_primary_user_id')->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->text('revocation_reason')->nullable();
        });

        DB::table('department_manager_assignments')->insert([
            'id' => 1,
            'department_id' => 1,
            'user_id' => 1,
            'assigned_by' => 1,
            'assignment_type' => 'PRIMARY',
            'status_id' => 1,
            'previous_primary_user_id' => null,
            'activated_at' => '2026-12-18 00:00:00',
            'revoked_at' => null,
            'revoked_by' => null,
            'revocation_reason' => null,
        ]);

        $migration = require database_path(
            'migrations/2026_12_19_050000_add_department_manager_acting_assignment_lifecycle.php'
        );
        $migration->up();

        $assignment = DB::table('department_manager_assignments')->where('id', 1)->first();
        $this->assertSame('2026-12-18 00:00:00', $assignment->activated_at);
        $this->assertSame('PRIMARY', $assignment->assignment_type);
    }

    public function test_incompatible_lifecycle_column_definition_is_rejected(): void
    {
        Schema::table('department_manager_assignments', function (Blueprint $table): void {
            $table->string('previous_primary_user_id')->nullable();
        });

        $migration = require database_path(
            'migrations/2026_12_19_050000_add_department_manager_acting_assignment_lifecycle.php'
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('incompatible definition');
        $migration->up();
    }

    public function test_existing_seventeen_assignments_are_preserved(): void
    {
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Primary'],
            ['id' => 2, 'name' => 'Acting'],
        ]);
        DB::table('departments')->insert([
            'id' => 1,
            'department_name' => 'Finance',
        ]);
        DB::table('lookup_values')->insert([
            'id' => 1,
            'value_code' => 'ACTIVE',
        ]);

        $rows = [];
        for ($id = 1; $id <= 17; $id++) {
            $rows[] = [
                'id' => $id,
                'department_id' => 1,
                'user_id' => $id <= 2 ? $id : 1,
                'assigned_by' => 1,
                'assignment_type' => $id === 17
                    ? 'ACTING'
                    : ($id <= 9 ? 'PRIMARY' : 'BACKUP'),
                'status_id' => 1,
                'reason' => 'Existing assignment '.$id,
            ];
        }
        DB::table('department_manager_assignments')->insert($rows);

        $migration = require database_path(
            'migrations/2026_12_19_050000_add_department_manager_acting_assignment_lifecycle.php'
        );
        $migration->up();

        $this->assertSame(
            17,
            DB::table('department_manager_assignments')->count()
        );
        $this->assertSame(
            9,
            DB::table('department_manager_assignments')
                ->where('assignment_type', 'PRIMARY')
                ->count()
        );
        $this->assertSame(
            7,
            DB::table('department_manager_assignments')
                ->where('assignment_type', 'BACKUP')
                ->count()
        );
        $this->assertSame(
            1,
            DB::table('department_manager_assignments')
                ->where('assignment_type', 'ACTING')
                ->count()
        );
    }

    public function test_existing_history_invalid_foreign_key_data_is_reported(): void
    {
        Schema::create('department_manager_assignment_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('department_manager_assignment_id');
            $table->string('event_type', 50);
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('acting_user_id');
            $table->unsignedBigInteger('previous_primary_user_id')->nullable();
            $table->unsignedBigInteger('performed_by');
            $table->string('assignment_type', 30);
            $table->unsignedInteger('status_id');
            $table->dateTime('effective_start_at');
            $table->dateTime('effective_end_at');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::table('department_manager_assignment_histories')->insert([
            'department_manager_assignment_id' => 999,
            'event_type' => 'CREATED',
            'department_id' => 1,
            'acting_user_id' => 2,
            'previous_primary_user_id' => 1,
            'performed_by' => 1,
            'assignment_type' => 'ACTING',
            'status_id' => 1,
            'effective_start_at' => '2026-12-18 00:00:00',
            'effective_end_at' => '2026-12-19 00:00:00',
        ]);

        $migration = require database_path(
            'migrations/2026_12_19_050000_add_department_manager_acting_assignment_lifecycle.php'
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('orphaned rows exist');
        $migration->up();
    }

    public function test_running_migration_twice_is_idempotent(): void
    {
        $migration = require database_path(
            'migrations/2026_12_19_050000_add_department_manager_acting_assignment_lifecycle.php'
        );

        $migration->up();
        $migration->up();

        $this->assertTrue(
            Schema::hasColumn('department_manager_assignments', 'previous_primary_user_id')
        );
        $this->assertTrue(
            Schema::hasTable('department_manager_assignment_histories')
        );
        $this->assertSame(
            7,
            collect(Schema::getIndexes('department_manager_assignment_histories'))
                ->where('unique', false)
                ->count()
        );
    }

    public function test_every_identifier_is_mysql_compatible(): void
    {
        $migration = file_get_contents(database_path(
            'migrations/2026_12_19_050000_add_department_manager_acting_assignment_lifecycle.php'
        ));

        preg_match_all(
            "/['\"]([a-z0-9_]+)['\"]/",
            $migration,
            $matches
        );

        $identifiers = array_values(array_filter(
            $matches[1],
            fn (string $identifier): bool =>
                str_starts_with($identifier, 'dmh_')
                || str_starts_with($identifier, 'dmaa_')
        ));

        $this->assertNotEmpty($identifiers);

        foreach ($identifiers as $identifier) {
            $this->assertLessThanOrEqual(64, strlen($identifier));
        }
    }

    public function test_equivalent_existing_index_and_foreign_key_are_preserved(): void
    {
        Schema::create('department_manager_assignment_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('department_manager_assignment_id');
            $table->string('event_type', 50);
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('acting_user_id');
            $table->unsignedBigInteger('previous_primary_user_id')->nullable();
            $table->unsignedBigInteger('performed_by');
            $table->string('assignment_type', 30);
            $table->unsignedInteger('status_id');
            $table->dateTime('effective_start_at');
            $table->dateTime('effective_end_at');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('department_id', 'existing_department_index');
            $table->foreign(
                'department_manager_assignment_id',
                'existing_assignment_fk'
            )->references('id')
                ->on('department_manager_assignments')
                ->restrictOnDelete();
        });

        $migration = require database_path(
            'migrations/2026_12_19_050000_add_department_manager_acting_assignment_lifecycle.php'
        );
        $migration->up();

        $this->assertTrue(
            Schema::hasIndex(
                'department_manager_assignment_histories',
                'existing_department_index'
            )
        );
        $this->assertFalse(
            Schema::hasIndex(
                'department_manager_assignment_histories',
                'dmh_dept_idx'
            )
        );

        $foreignKeys = collect(
            Schema::getForeignKeys('department_manager_assignment_histories')
        );
        $this->assertNotNull(
            $foreignKeys->first(fn (array $foreignKey): bool =>
                $foreignKey['columns'] === ['department_manager_assignment_id']
                && $foreignKey['foreign_table'] === 'department_manager_assignments'
            )
        );
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('department_name');
        });

        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('value_code');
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
            $table->dateTime('effective_start_at')->nullable();
            $table->dateTime('effective_end_at')->nullable();
        });
    }
}
