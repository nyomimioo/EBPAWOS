<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ROLE_NAMES = [
        'Department Manager',
        'HR Officer',
        'Finance Officer',
        'IT Officer',
    ];

    private const PERMISSIONS = [
        'requests.view',
        'requests.submit',
    ];

    public function up(): void
    {
        $this->assertPermissionSchemaExists();

        foreach (self::PERMISSIONS as $permissionName) {
            DB::table('permissions')->insertOrIgnore([
                'permission_name' => $permissionName,
            ]);
        }

        $roleIds = DB::table('roles')
            ->whereIn('role_name', self::ROLE_NAMES)
            ->pluck('id');
        $permissionIds = DB::table('permissions')
            ->whereIn('permission_name', self::PERMISSIONS)
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }

    public function down(): void
    {
        $this->assertPermissionSchemaExists();

        $roleIds = DB::table('roles')
            ->whereIn('role_name', self::ROLE_NAMES)
            ->pluck('id');
        $permissionIds = DB::table('permissions')
            ->whereIn('permission_name', self::PERMISSIONS)
            ->pluck('id');

        DB::table('permission_role')
            ->whereIn('role_id', $roleIds)
            ->whereIn('permission_id', $permissionIds)
            ->delete();
    }

    private function assertPermissionSchemaExists(): void
    {
        if (
            ! Schema::hasTable('roles')
            || ! Schema::hasTable('permissions')
            || ! Schema::hasTable('permission_role')
        ) {
            throw new \RuntimeException(
                'Request submission permissions require the roles and permission_role tables.'
            );
        }
    }
};
