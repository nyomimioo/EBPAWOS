<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OfficerResponsibilitySchemaTest extends TestCase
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
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('role_name');
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        DB::table('departments')->insert(['id' => 17, 'department_name' => 'Existing Department']);
    }

    public function test_additive_responsibility_migration_preserves_existing_rows_and_is_repeatable(): void
    {
        $migration = require database_path(
            'migrations/2026_12_19_070000_create_officer_responsibilities_table.php'
        );

        $queries = DB::connection()->pretend(fn () => $migration->up());
        $sql = implode("\n", array_column($queries, 'query'));

        $this->assertStringContainsString('officer_responsibilities', $sql);
        $this->assertStringContainsString('officer_responsibility_backups', $sql);
        $this->assertFalse(Schema::hasTable('officer_responsibilities'));
        $this->assertFalse(Schema::hasTable('officer_responsibility_backups'));

        $migration->up();
        $migration->up();

        $this->assertSame('Existing Department', DB::table('departments')->where('id', 17)->value('department_name'));
        $this->assertTrue(Schema::hasTable('officer_responsibilities'));
        $this->assertTrue(Schema::hasTable('officer_responsibility_backups'));
        $this->assertTrue(Schema::hasColumn('officer_responsibilities', 'primary_officer_id'));
        $this->assertTrue(Schema::hasColumn('officer_responsibility_backups', 'is_active'));
    }

    public function test_missing_required_table_fails_outside_pretend(): void
    {
        Schema::drop('roles');
        $migration = require database_path(
            'migrations/2026_12_19_070000_create_officer_responsibilities_table.php'
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'Officer responsibilities require the existing roles table.'
        );

        $migration->up();
    }

    public function test_down_is_forward_only_and_preserves_responsibility_data(): void
    {
        $migration = require database_path(
            'migrations/2026_12_19_070000_create_officer_responsibilities_table.php'
        );
        $migration->up();
        DB::table('officer_responsibilities')->insert([
            'department_id' => 17,
            'officer_role_id' => 4,
            'primary_officer_id' => 10,
            'assigned_by' => 11,
        ]);

        try {
            $migration->down();
            $this->fail('The forward-only migration must refuse rollback.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('forward-only', $exception->getMessage());
        }

        $this->assertSame(1, DB::table('officer_responsibilities')->count());
        $this->assertTrue(Schema::hasTable('officer_responsibility_backups'));
    }
}
