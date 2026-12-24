<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSIONS = [
        'notifications.view',
        'notifications.mark-read',
    ];

    public function up(): void
    {
        $this->assertPermissionSchemaExists();

        foreach (self::PERMISSIONS as $permissionName) {
            DB::table('permissions')->insertOrIgnore([
                'permission_name' => $permissionName,
            ]);
        }

        $roleId = DB::table('roles')
            ->where('role_name', 'System Administrator')
            ->value('id');
        if (! $roleId) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('permission_name', self::PERMISSIONS)
            ->pluck('id');

        foreach ($permissionIds as $permissionId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function down(): void
    {
        $this->assertPermissionSchemaExists();

        $roleId = DB::table('roles')
            ->where('role_name', 'System Administrator')
            ->value('id');
        $permissionIds = DB::table('permissions')
            ->whereIn('permission_name', self::PERMISSIONS)
            ->pluck('id');

        if ($roleId) {
            DB::table('permission_role')
                ->where('role_id', $roleId)
                ->whereIn('permission_id', $permissionIds)
                ->delete();
        }
    }

    private function assertPermissionSchemaExists(): void
    {
        if (
            ! Schema::hasTable('roles')
            || ! Schema::hasTable('permissions')
            || ! Schema::hasTable('permission_role')
        ) {
            throw new RuntimeException(
                'Notification permissions require the roles and permission_role tables.'
            );
        }
    }
};
