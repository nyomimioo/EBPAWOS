<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_responsibility_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedTinyInteger('singleton_slot')->virtualAs('1');
            $table->unsignedBigInteger('central_hr_department_id');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->unique('singleton_slot', 'hr_resp_settings_singleton_unique');
            $table->foreign(
                'central_hr_department_id',
                'hr_resp_settings_department_fk'
            )->references('id')->on('departments')->restrictOnDelete();

            $table->foreign('updated_by', 'hr_resp_settings_updated_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('hr_registration_owner_assignments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by');
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->enum('status', ['ACTIVE', 'INACTIVE']);
            $table->dateTime('effective_from');
            $table->dateTime('effective_until')->nullable();
            $table->text('reason')->nullable();
            $table->text('ended_reason')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'effective_until'], 'hr_owner_status_period_idx');

            $table->foreign('user_id', 'hr_owner_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('assigned_by', 'hr_owner_assigned_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('ended_by', 'hr_owner_ended_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('hr_responsibility_team_assignments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->enum('team_code', ['TEAM_A', 'TEAM_B', 'TEAM_C']);
            $table->enum('member_type', ['PRIMARY', 'BACKUP']);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by');
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->enum('status', ['ACTIVE', 'INACTIVE']);
            $table->dateTime('effective_from');
            $table->dateTime('effective_until')->nullable();
            $table->text('reason')->nullable();
            $table->text('ended_reason')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->string('active_member_slot', 20)
                ->nullable()
                ->virtualAs("CASE WHEN status = 'ACTIVE' THEN member_type ELSE NULL END");
            $table->unsignedBigInteger('active_user_id')
                ->nullable()
                ->virtualAs("CASE WHEN status = 'ACTIVE' THEN user_id ELSE NULL END");
            $table->timestamps();

            $table->unique(
                ['team_code', 'active_member_slot'],
                'hr_team_active_slot_unique'
            );
            $table->unique('active_user_id', 'hr_team_active_user_unique');
            $table->index(['team_code', 'status'], 'hr_team_status_idx');
            $table->index(['user_id', 'status'], 'hr_team_user_status_idx');

            $table->foreign('user_id', 'hr_team_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('assigned_by', 'hr_team_assigned_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('ended_by', 'hr_team_ended_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('workflow_step_hr_responsibilities', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('workflow_step_id');
            $table->unsignedInteger('workflow_version_id');
            $table->enum('responsibility_code', ['TEAM_A', 'TEAM_B', 'TEAM_C']);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->unique('workflow_step_id', 'hr_step_resp_step_unique');
            $table->unique(
                ['workflow_version_id', 'responsibility_code'],
                'hr_step_resp_version_code_unique'
            );

            $table->foreign(
                ['workflow_step_id', 'workflow_version_id'],
                'hr_step_resp_step_version_fk'
            )->references(['id', 'workflow_version_id'])
                ->on('workflow_steps')
                ->restrictOnDelete();

            $table->foreign('created_by', 'hr_step_resp_created_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('hr_backup_activations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('workflow_step_hr_responsibility_id');
            $table->unsignedBigInteger('primary_user_id');
            $table->unsignedBigInteger('backup_user_id');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('activated_by')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->enum('status', ['UPCOMING', 'ACTIVE', 'EXPIRED', 'REVOKED']);
            $table->text('reason');
            $table->dateTime('effective_start_at');
            $table->dateTime('effective_end_at');
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();

            $table->index(
                ['workflow_step_hr_responsibility_id', 'status'],
                'hr_backup_activation_scope_status_idx'
            );
            $table->index(
                ['effective_start_at', 'effective_end_at'],
                'hr_backup_activation_period_idx'
            );

            $table->foreign(
                'workflow_step_hr_responsibility_id',
                'hr_backup_activation_responsibility_fk'
            )->references('id')
                ->on('workflow_step_hr_responsibilities')
                ->restrictOnDelete();

            $table->foreign('primary_user_id', 'hr_backup_primary_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('backup_user_id', 'hr_backup_backup_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('requested_by', 'hr_backup_activation_requested_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('activated_by', 'hr_backup_activation_activated_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('revoked_by', 'hr_backup_activation_revoked_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('task_assignment_histories', function (Blueprint $table) {
            $table->unsignedBigInteger('hr_responsibility_id')->nullable();
            $table->unsignedBigInteger('backup_activation_id')->nullable();
            $table->string('assignment_basis', 32)->nullable();
            $table->json('assignment_snapshot')->nullable();

            $table->index('hr_responsibility_id', 'task_history_hr_responsibility_idx');
            $table->index('backup_activation_id', 'task_history_backup_activation_idx');

            $table->foreign('hr_responsibility_id', 'task_history_hr_responsibility_fk')
                ->references('id')
                ->on('workflow_step_hr_responsibilities')
                ->restrictOnDelete();
            $table->foreign('backup_activation_id', 'task_history_backup_activation_fk')
                ->references('id')
                ->on('hr_backup_activations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('task_assignment_histories', function (Blueprint $table) {
            $table->dropForeign('task_history_hr_responsibility_fk');
            $table->dropForeign('task_history_backup_activation_fk');
            $table->dropIndex('task_history_hr_responsibility_idx');
            $table->dropIndex('task_history_backup_activation_idx');
            $table->dropColumn([
                'hr_responsibility_id',
                'backup_activation_id',
                'assignment_basis',
                'assignment_snapshot',
            ]);
        });

        Schema::dropIfExists('hr_backup_activations');
        Schema::dropIfExists('workflow_step_hr_responsibilities');
        Schema::dropIfExists('hr_responsibility_team_assignments');
        Schema::dropIfExists('hr_registration_owner_assignments');
        Schema::dropIfExists('hr_responsibility_settings');
    }
};
