<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annual_leave_policies', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('effective_year');
            $table->date('effective_date');
            $table->unsignedSmallInteger('entitlement_days');
            $table->boolean('is_active')->default(true);
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique('effective_year');
            $table->index(['effective_year', 'is_active']);
            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annual_leave_policies');
    }
};
