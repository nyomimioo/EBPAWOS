<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_number', 30)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->unsignedInteger('gender_id')->nullable();

            $table->foreign('gender_id')
                ->references('id')
                ->on('lookup_values')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['gender_id']);

            $table->dropColumn([
                'phone_number',
                'date_of_birth',
                'gender_id',
            ]);
        });
    }
};
