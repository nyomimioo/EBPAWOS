<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_manager_assignments', function (Blueprint $table) {
            $table->increments('id');

            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by')->nullable();

            $table->string('assignment_type', 30);
            $table->unsignedInteger('status_id');

            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('reason')->nullable();

            $table->unsignedBigInteger('active_primary_department_id')
                ->nullable();

            $table->unique(
                'active_primary_department_id',
                'dmaa_active_primary_unique'
            );

            $table->timestamps();

            $table->index(
                ['department_id', 'status_id'],
                'department_manager_department_status_index'
            );

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_manager_assignments');
    }
};
