<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authorized_approver_assignments', function (Blueprint $table) {
            $table->increments('id');

            $table->unsignedBigInteger('final_approver_user_id');
            $table->unsignedBigInteger('authorized_approver_user_id');
            $table->unsignedInteger('request_type_id');

            $table->boolean('is_active')->default(true);
            $table->dateTime('effective_start_at');
            $table->dateTime('effective_end_at')->nullable();

            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->text('reason')->nullable();

            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->text('revocation_reason')->nullable();

            $table->timestamps();

            $table->index(
                'final_approver_user_id',
                'aaa_final_approver_index'
            );
            $table->index(
                'authorized_approver_user_id',
                'aaa_authorized_approver_index'
            );
            $table->index(
                'request_type_id',
                'aaa_request_type_index'
            );
            $table->index(
                'is_active',
                'aaa_is_active_index'
            );
            $table->index(
                [
                    'final_approver_user_id',
                    'request_type_id',
                    'is_active',
                    'effective_start_at',
                    'effective_end_at',
                ],
                'aaa_effective_assignment_index'
            );

            $table->foreign(
                'final_approver_user_id',
                'aaa_final_approver_fk'
            )
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign(
                'authorized_approver_user_id',
                'aaa_authorized_approver_fk'
            )
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign(
                'request_type_id',
                'aaa_request_type_fk'
            )
                ->references('id')
                ->on('request_types')
                ->restrictOnDelete();

            $table->foreign(
                'assigned_by',
                'aaa_assigned_by_fk'
            )
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign(
                'revoked_by',
                'aaa_revoked_by_fk'
            )
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authorized_approver_assignments');
    }
};
