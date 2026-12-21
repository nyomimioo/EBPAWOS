<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_steps', function (Blueprint $table) {
            $table->unsignedBigInteger('assigned_department_id')->nullable();
            $table->foreign('assigned_department_id')
                ->references('id')
                ->on('departments')
                ->restrictOnDelete();
        });

        Schema::table('department_manager_assignments', function (Blueprint $table) {
            $table->dateTime('effective_start_at')->nullable();
            $table->dateTime('effective_end_at')->nullable();
            $table->index(
                ['department_id', 'assignment_type', 'status_id', 'effective_start_at', 'effective_end_at'],
                'dmaa_acting_effective_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('department_manager_assignments', function (Blueprint $table) {
            $table->dropIndex('dmaa_acting_effective_idx');
            $table->dropColumn(['effective_start_at', 'effective_end_at']);
        });

        Schema::table('workflow_steps', function (Blueprint $table) {
            $table->dropForeign(['assigned_department_id']);
            $table->dropColumn('assigned_department_id');
        });
    }
};
