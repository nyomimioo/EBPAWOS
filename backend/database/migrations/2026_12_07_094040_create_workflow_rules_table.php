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
        Schema::create('workflow_rules', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('workflow_rule_set_id');
            $table->unsignedInteger('workflow_version_id');
            $table->string('rule_name', 150);
            $table->integer('priority');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(
                ['workflow_rule_set_id', 'priority'],
                'workflow_rules_rule_set_priority_unique'
            );

            $table->index('workflow_version_id');
            $table->index('created_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflow_rules');
    }
};
