<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'departments', 'positions'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                throw new RuntimeException(
                    "Employee Registration requires the existing {$tableName} table."
                );
            }
        }

        if (! Schema::hasTable('employee_registrations')) {
            Schema::create('employee_registrations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('employee_user_id');
                $table->unsignedBigInteger('registered_by');
                $table->unsignedBigInteger('department_id');
                $table->unsignedBigInteger('position_id');
                $table->string('status', 32);
                $table->text('registration_notes')->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->dateTime('reviewed_at')->nullable();
                $table->text('review_comments')->nullable();
                $table->dateTime('submitted_at');
                $table->timestamps();

                $table->index(['department_id', 'status', 'submitted_at'], 'employee_reg_scope_status_idx');
                $table->index(['employee_user_id', 'submitted_at'], 'employee_reg_employee_submitted_idx');
                $table->index(['registered_by', 'submitted_at'], 'employee_reg_actor_submitted_idx');

                $table->foreign('employee_user_id', 'employee_reg_employee_fk')
                    ->references('id')->on('users')->restrictOnDelete();
                $table->foreign('registered_by', 'employee_reg_registered_by_fk')
                    ->references('id')->on('users')->restrictOnDelete();
                $table->foreign('department_id', 'employee_reg_department_fk')
                    ->references('id')->on('departments')->restrictOnDelete();
                $table->foreign('position_id', 'employee_reg_position_fk')
                    ->references('id')->on('positions')->restrictOnDelete();
                $table->foreign('reviewed_by', 'employee_reg_reviewed_by_fk')
                    ->references('id')->on('users')->restrictOnDelete();
            });
        } else {
            foreach ([
                'id',
                'employee_user_id',
                'registered_by',
                'department_id',
                'position_id',
                'status',
                'registration_notes',
                'reviewed_by',
                'reviewed_at',
                'review_comments',
                'submitted_at',
                'created_at',
                'updated_at',
            ] as $column) {
                if (! Schema::hasColumn('employee_registrations', $column)) {
                    throw new RuntimeException(
                        "Existing employee_registrations table is missing {$column}."
                    );
                }
            }
        }

        if (! Schema::hasTable('employee_registration_hr_assignments')) {
            Schema::create('employee_registration_hr_assignments', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('hr_officer_user_id');
                $table->unsignedBigInteger('assigned_by');
                $table->dateTime('assigned_at');
                $table->string('status', 32)->default('ACTIVE');
                $table->unsignedBigInteger('ended_by')->nullable();
                $table->dateTime('ended_at')->nullable();
                $table->text('end_reason')->nullable();
                $table->unsignedBigInteger('replaced_by')->nullable();
                $table->timestamps();

                $table->index(['status', 'assigned_at'], 'employee_reg_hr_status_assigned_idx');
                $table->index(['hr_officer_user_id', 'status'], 'employee_reg_hr_officer_status_idx');

                $table->foreign('hr_officer_user_id', 'employee_reg_hr_officer_fk')
                    ->references('id')->on('users')->restrictOnDelete();
                $table->foreign('assigned_by', 'employee_reg_hr_assigned_by_fk')
                    ->references('id')->on('users')->restrictOnDelete();
                $table->foreign('ended_by', 'employee_reg_hr_ended_by_fk')
                    ->references('id')->on('users')->restrictOnDelete();
                $table->foreign('replaced_by', 'employee_reg_hr_replaced_by_fk')
                    ->references('id')->on('employee_registration_hr_assignments')->restrictOnDelete();
            });
        } else {
            foreach ([
                'id',
                'hr_officer_user_id',
                'assigned_by',
                'assigned_at',
                'status',
                'ended_by',
                'ended_at',
                'end_reason',
                'replaced_by',
                'created_at',
                'updated_at',
            ] as $column) {
                if (! Schema::hasColumn('employee_registration_hr_assignments', $column)) {
                    throw new RuntimeException(
                        "Existing employee_registration_hr_assignments table is missing {$column}."
                    );
                }
            }
        }

        if (! Schema::hasTable('employee_registration_hr_assignment_state')) {
            Schema::create('employee_registration_hr_assignment_state', function (Blueprint $table): void {
                $table->unsignedTinyInteger('id')->primary();
                $table->unsignedBigInteger('current_assignment_id')->nullable();
                $table->timestamps();

                $table->foreign('current_assignment_id', 'employee_reg_hr_state_current_fk')
                    ->references('id')->on('employee_registration_hr_assignments')->restrictOnDelete();
            });
        } else {
            foreach (['id', 'current_assignment_id', 'created_at', 'updated_at'] as $column) {
                if (! Schema::hasColumn('employee_registration_hr_assignment_state', $column)) {
                    throw new RuntimeException(
                        "Existing employee_registration_hr_assignment_state table is missing {$column}."
                    );
                }
            }
        }

        $hasUniqueCurrentAssignmentIndex = collect(
            Schema::getIndexes('employee_registration_hr_assignment_state')
        )->contains(
            fn (array $index): bool => $index['unique']
                && $index['columns'] === ['current_assignment_id']
        );

        if (! $hasUniqueCurrentAssignmentIndex) {
            Schema::table('employee_registration_hr_assignment_state', function (Blueprint $table): void {
                $table->unique('current_assignment_id', 'employee_reg_hr_current_assignment_uq');
            });
        }

        DB::table('employee_registration_hr_assignment_state')->insertOrIgnore([
            'id' => 1,
            'current_assignment_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Employee Registration data is retained; this additive migration cannot be rolled back destructively.'
        );
    }
};
