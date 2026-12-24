<?php

namespace Tests\Feature;

use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SystemAdministratorNotificationPermissionTest extends TestCase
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

        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name', 100)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });
    }

    public function test_role_permission_seeder_grants_notification_access_to_system_administrators(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $administratorRoleId = DB::table('roles')
            ->where('role_name', 'System Administrator')
            ->value('id');
        foreach (['notifications.view', 'notifications.mark-read'] as $permissionName) {
            $permissionId = DB::table('permissions')
                ->where('permission_name', $permissionName)
                ->value('id');

            $this->assertDatabaseHas('permission_role', [
                'role_id' => $administratorRoleId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function test_existing_system_administrator_mappings_are_granted_by_migration(): void
    {
        DB::table('roles')->insert([
            'role_name' => 'System Administrator',
            'description' => 'System administrator',
            'is_active' => true,
        ]);

        $migration = require database_path(
            'migrations/2026_12_23_070000_grant_notification_permissions_to_system_administrator.php'
        );
        $migration->up();

        $this->assertSame(2, DB::table('permissions')->count());
        $this->assertSame(2, DB::table('permission_role')->count());
        $migration->down();
        $this->assertSame(0, DB::table('permission_role')->count());
    }
}
