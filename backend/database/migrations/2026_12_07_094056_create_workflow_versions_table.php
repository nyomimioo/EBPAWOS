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
        Schema::create('workflow_versions', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('workflow_id');
            $table->integer('version_number');
            $table->unsignedInteger('status_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['workflow_id', 'version_number'],
                'workflow_versions_workflow_version_unique'
            );

            $table->unique(['id', 'workflow_id']);
            $table->index(['workflow_id', 'status_id']);
            $table->index('created_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflow_versions');
    }
};
