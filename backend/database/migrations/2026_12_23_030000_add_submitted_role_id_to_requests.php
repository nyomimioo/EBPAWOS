<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('requests', 'submitted_role_id')) {
            return;
        }

        Schema::table('requests', function (Blueprint $table): void {
            $table->unsignedInteger('submitted_role_id')->nullable()->after('user_id');
            $table->foreign('submitted_role_id', 'requests_submitted_role_fk')
                ->references('id')
                ->on('roles')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Submission role history is immutable and this migration cannot be rolled back safely.'
        );
    }
};
