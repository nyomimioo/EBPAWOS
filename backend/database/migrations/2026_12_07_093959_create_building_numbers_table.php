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
        Schema::create('building_numbers', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('street_id');
            $table->string('building_number', 50);
            $table->timestamps();

            $table->unique(['street_id', 'building_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('building_numbers');
    }
};
