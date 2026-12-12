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
        Schema::create('tasks', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('request_id');
            $table->unsignedBigInteger('assigned_to');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedInteger('workflow_instance_id')->nullable();
            $table->unsignedInteger('workflow_version_id')->nullable();
            $table->unsignedInteger('workflow_step_id')->nullable();
            $table->string('task_title', 255);
            $table->text('description')->nullable();
            $table->unsignedInteger('status_id');
            $table->unsignedInteger('priority_id');
            $table->dateTime('due_date')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();

            $table->index(['assigned_to', 'status_id']);
            $table->index('request_id');
            $table->index('due_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
