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
        Schema::create('workflow_rule_conditions', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('workflow_rule_id');
            $table->integer('condition_order');
            $table->string('field_key', 100);
            $table->string('operator', 30);
            $table->string('condition_value', 255);
            $table->string('condition_value_to', 255)->nullable();
            $table->timestamps();

            $table->unique(
                ['workflow_rule_id', 'condition_order'],
                'workflow_rule_conditions_rule_order_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflow_rule_conditions');
    }
};
