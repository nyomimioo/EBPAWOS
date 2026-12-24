<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annual_leave_policies', function (Blueprint $table): void {
            $table->unsignedSmallInteger('waiting_period_months')
                ->default(12)
                ->after('entitlement_days');
        });
    }

    public function down(): void
    {
        Schema::table('annual_leave_policies', function (Blueprint $table): void {
            $table->dropColumn('waiting_period_months');
        });
    }
};
