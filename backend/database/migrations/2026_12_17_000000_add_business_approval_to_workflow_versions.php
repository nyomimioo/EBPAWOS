<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_versions', function (Blueprint $table) {
            $table->unsignedBigInteger('business_approved_by')->nullable();
            $table->timestamp('business_approved_at')->nullable();
            $table->char('business_approval_hash', 64)->nullable();

            $table->foreign(
                'business_approved_by',
                'workflow_versions_business_approved_by_foreign'
            )
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('workflow_versions', function (Blueprint $table) {
            $table->dropForeign('workflow_versions_business_approved_by_foreign');
            $table->dropColumn([
                'business_approved_by',
                'business_approved_at',
                'business_approval_hash',
            ]);
        });
    }
};
