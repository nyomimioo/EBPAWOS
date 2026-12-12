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
        Schema::create('requests', function (Blueprint $table) {
            $table->increments('id');
            $table->string('reference_number', 100)->unique();
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('request_type_id');
            $table->unsignedBigInteger('department_id');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->json('request_data')->nullable();
            $table->unsignedInteger('status_id');
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index('department_id');
            $table->index('request_type_id');
            $table->index('submitted_at');
            $table->index('status_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('requests');
    }
};
