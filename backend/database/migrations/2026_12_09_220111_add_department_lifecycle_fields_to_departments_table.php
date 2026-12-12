<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('description');
            $table->timestamp('deactivated_at')->nullable()->after('is_active');
            $table->string('deactivation_reason', 1000)->nullable()->after('deactivated_at');

            $table->foreignId('merged_into_department_id')
                ->nullable()
                ->after('deactivation_reason')
                ->constrained('departments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropForeign(['merged_into_department_id']);
            $table->dropColumn([
                'is_active',
                'deactivated_at',
                'deactivation_reason',
                'merged_into_department_id',
            ]);
        });
    }
};