<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_merge_snapshots', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('merged_department_id');
            $table->json('employee_ids');
            $table->json('manager_assignments');
            $table->timestamp('separated_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['department_id', 'merged_department_id'],
                'department_merge_snapshot_source_target_uq'
            );
            $table->index(
                ['merged_department_id', 'separated_at'],
                'department_merge_snapshot_target_idx'
            );

            $table->foreign('department_id', 'department_merge_snapshot_source_fk')
                ->references('id')
                ->on('departments');
            $table->foreign('merged_department_id', 'department_merge_snapshot_target_fk')
                ->references('id')
                ->on('departments');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_merge_snapshots');
    }
};
