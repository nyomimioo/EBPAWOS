<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('roles')
            || ! Schema::hasTable('permissions')
            || ! Schema::hasTable('permission_role')
        ) {
            throw new \RuntimeException(
                'Officer assignment permissions require the roles and permission_role tables.'
            );
        }

        DB::table('permissions')->insertOrIgnore([
            'permission_name' => 'officer-acting-assignments.manage',
        ]);

        $roleId = DB::table('roles')
            ->where('role_name', 'Department Manager')
            ->value('id');
        $permissionId = DB::table('permissions')
            ->where('permission_name', 'officer-acting-assignments.manage')
            ->value('id');

        if ($roleId && $permissionId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function down(): void
    {
        if (
            ! Schema::hasTable('roles')
            || ! Schema::hasTable('permissions')
            || ! Schema::hasTable('permission_role')
        ) {
            throw new \RuntimeException(
                'Officer assignment permission rollback requires the roles and permission_role tables.'
            );
        }

        $roleId = DB::table('roles')
            ->where('role_name', 'Department Manager')
            ->value('id');
        $permissionId = DB::table('permissions')
            ->where('permission_name', 'officer-acting-assignments.manage')
            ->value('id');

        if ($roleId && $permissionId) {
            DB::table('permission_role')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->delete();
        }
    }
};
