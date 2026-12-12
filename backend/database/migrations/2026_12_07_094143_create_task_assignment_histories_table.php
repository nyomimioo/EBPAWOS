<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('task_assignment_histories', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('task_id');
            $table->unsignedBigInteger('previous_assigned_to')->nullable();
            $table->unsignedBigInteger('new_assigned_to');
            $table->unsignedBigInteger('reassigned_by');
            $table->text('reason')->nullable();
            $table->dateTime('assigned_at');

            $table->index('task_id');
            $table->index('previous_assigned_to');
            $table->index('new_assigned_to');
            $table->index('reassigned_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('task_assignment_histories');
    }
};
