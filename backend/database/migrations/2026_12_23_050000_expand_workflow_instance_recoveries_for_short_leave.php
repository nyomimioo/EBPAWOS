<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('workflow_instance_recoveries')) {
            throw new RuntimeException('Apply the workflow recovery migration before expanding recovery records.');
        }

        Schema::table('workflow_instance_recoveries', function (Blueprint $table): void {
            if (! Schema::hasColumn('workflow_instance_recoveries', 'recovery_approval_route_id')) {
                $table->unsignedBigInteger('recovery_approval_route_id')->nullable();
            }
            if (! Schema::hasColumn('workflow_instance_recoveries', 'completion_stage')) {
                $table->string('completion_stage', 20)->nullable();
            }
        });

        Schema::table('workflow_instance_recoveries', function (Blueprint $table): void {
            foreach ([
                'hr_step_id',
                'hr_assignee_id',
                'hr_allocation_id',
                'hr_source_department_id',
            ] as $column) {
                if (Schema::hasColumn('workflow_instance_recoveries', $column)) {
                    $table->unsignedBigInteger($column)->nullable()->change();
                }
            }
        });

        DB::table('workflow_instance_recoveries')
            ->whereNull('recovery_approval_route_id')
            ->update(['recovery_approval_route_id' => DB::raw('original_approval_route_id')]);
        DB::table('workflow_instance_recoveries')
            ->whereNull('completion_stage')
            ->update(['completion_stage' => 'FINAL']);
    }

    public function down(): void
    {
        if (
            Schema::hasTable('workflow_instance_recoveries')
            && DB::table('workflow_instance_recoveries')
                ->where('completion_stage', 'MANAGER')
                ->exists()
        ) {
            throw new RuntimeException(
                'Manager-only recovery history exists; this migration cannot be rolled back safely.'
            );
        }

        Schema::table('workflow_instance_recoveries', function (Blueprint $table): void {
            foreach ([
                'hr_step_id',
                'hr_assignee_id',
                'hr_allocation_id',
                'hr_source_department_id',
            ] as $column) {
                if (Schema::hasColumn('workflow_instance_recoveries', $column)) {
                    $table->unsignedBigInteger($column)->nullable(false)->change();
                }
            }
            $table->dropColumn(['recovery_approval_route_id', 'completion_stage']);
        });
    }
};
