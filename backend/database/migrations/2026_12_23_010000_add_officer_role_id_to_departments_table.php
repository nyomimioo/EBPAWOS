<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table): void {
            $table->unsignedInteger('officer_role_id')
                ->nullable()
                ->after('description');
            $table->foreign('officer_role_id')
                ->references('id')
                ->on('roles')
                ->nullOnDelete();
        });

        foreach ([
            'Human Resources' => 'HR Officer',
            'Information Technology' => 'IT Officer',
            'Finance & Accounting' => 'Finance Officer',
        ] as $departmentName => $roleName) {
            $roleId = DB::table('roles')
                ->where('role_name', $roleName)
                ->value('id');

            if ($roleId) {
                DB::table('departments')
                    ->where('department_name', $departmentName)
                    ->update(['officer_role_id' => $roleId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table): void {
            $table->dropForeign(['officer_role_id']);
            $table->dropColumn('officer_role_id');
        });
    }
};
