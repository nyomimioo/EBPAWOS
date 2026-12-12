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
        Schema::create('approval_actions', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('workflow_instance_id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('workflow_step_id');
            $table->unsignedBigInteger('acted_by');
            $table->unsignedInteger('action_id');
            $table->text('comments')->nullable();
            $table->dateTime('acted_at')->nullable();

            $table->index(
                ['workflow_instance_id', 'workflow_step_id'],
                'approval_actions_instance_step_index'
            );

            $table->index('acted_by');
            $table->index('acted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approval_actions');
    }
};
