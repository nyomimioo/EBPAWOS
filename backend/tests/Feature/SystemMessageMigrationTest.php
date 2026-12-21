<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SystemMessageMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'app.fallback_locale' => 'en',
        ]);
        DB::purge('sqlite');

        Schema::create('system_messages', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('message_code', 100)->unique();
            $table->string('title')->nullable();
            $table->text('message_template')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->increments('id');
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name')->unique();
            $table->string('description')->nullable();
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
            $table->unique(['role_id', 'permission_id']);
        });

        DB::table('system_messages')->insert([
            'message_code' => 'LEGACY_MESSAGE',
            'title' => 'Legacy title',
            'message_template' => 'Legacy message body.',
            'description' => 'Preserved legacy record.',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('roles')->insert(['role_name' => 'System Administrator']);
    }

    public function test_additive_migration_preserves_legacy_messages_and_adds_translation_and_permissions(): void
    {
        $migration = require base_path(
            'database/migrations/2026_12_21_070000_add_multilingual_system_messages.php'
        );
        $migration->up();

        $this->assertTrue(Schema::hasColumn('system_messages', 'message_type'));
        $this->assertTrue(Schema::hasColumn('system_messages', 'category'));
        $this->assertTrue(Schema::hasColumn('notifications', 'message_parameters'));
        $this->assertTrue(Schema::hasTable('system_message_translations'));
        $this->assertDatabaseHas('system_messages', [
            'message_code' => 'LEGACY_MESSAGE',
            'message_template' => 'Legacy message body.',
        ]);
        $this->assertDatabaseHas('system_message_translations', [
            'system_message_id' => 1,
            'locale' => 'en',
            'title' => 'Legacy title',
            'message' => 'Legacy message body.',
        ]);
        $this->assertDatabaseHas('system_messages', [
            'message_code' => 'DEPARTMENT_CREATED',
            'message_type' => 'SUCCESS',
            'category' => 'departments',
        ]);
        $this->assertDatabaseHas('permissions', [
            'permission_name' => 'system-messages.view',
        ]);
        $this->assertDatabaseHas('permission_role', [
            'role_id' => 1,
        ]);
        $this->assertDatabaseMissing('permissions', [
            'permission_name' => 'approvals.approve',
        ]);
    }
}
