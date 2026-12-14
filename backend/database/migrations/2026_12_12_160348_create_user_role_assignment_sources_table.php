<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_role_assignment_sources', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');

            $table->string('source_type', 50);
            $table->unsignedBigInteger('source_id');

            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->dateTime('assigned_at')->useCurrent();

            $table->timestamps();

            $table->unique(
                ['user_id', 'role_id', 'source_type', 'source_id'],
                'user_role_sources_unique'
            );

            $table->index(['role_id', 'source_type', 'source_id']);

            $table->foreign('user_id', 'user_role_sources_user_fk')
                ->references('id')->on('users')
                ->restrictOnDelete();

            $table->foreign('role_id', 'user_role_sources_role_fk')
                ->references('id')->on('roles')
                ->restrictOnDelete();

            $table->foreign('assigned_by', 'user_role_sources_assigned_by_fk')
                ->references('id')->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_role_assignment_sources');
    }
};