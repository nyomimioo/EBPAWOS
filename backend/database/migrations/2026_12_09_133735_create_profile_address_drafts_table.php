
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_address_drafts', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id')->unique();

            $table->unsignedInteger('country_id')->nullable();
            $table->unsignedInteger('region_id')->nullable();
            $table->unsignedInteger('city_id')->nullable();
            $table->unsignedInteger('township_id')->nullable();
            $table->unsignedInteger('ward_id')->nullable();
            $table->unsignedInteger('street_id')->nullable();

            $table->string('building_number', 50)->nullable();

            $table->timestamps();

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign('country_id')
                ->references('id')
                ->on('countries')
                ->nullOnDelete();

            $table->foreign('region_id')
                ->references('id')
                ->on('regions')
                ->nullOnDelete();

            $table->foreign('city_id')
                ->references('id')
                ->on('cities')
                ->nullOnDelete();

            $table->foreign('township_id')
                ->references('id')
                ->on('townships')
                ->nullOnDelete();

            $table->foreign('ward_id')
                ->references('id')
                ->on('wards')
                ->nullOnDelete();

            $table->foreign('street_id')
                ->references('id')
                ->on('streets')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_address_drafts');
    }
};
