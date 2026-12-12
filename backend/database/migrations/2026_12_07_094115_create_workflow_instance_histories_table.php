
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_instance_histories', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('workflow_instance_id');
            $table->unsignedInteger('workflow_version_id');
            $table->string('event_type', 100);
            $table->unsignedInteger('from_step_id')->nullable();
            $table->unsignedInteger('to_step_id')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->text('description')->nullable();
            $table->dateTime('created_at')->nullable();

            $table->index(
                ['workflow_instance_id', 'created_at'],
                'wih_instance_created_index'
            );

            $table->index('workflow_version_id', 'wih_version_index');
            $table->index('from_step_id', 'wih_from_step_index');
            $table->index('to_step_id', 'wih_to_step_index');
            $table->index('performed_by', 'wih_performed_by_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_instance_histories');
    }
};
