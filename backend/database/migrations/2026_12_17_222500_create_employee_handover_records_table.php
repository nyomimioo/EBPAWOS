<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_handover_records', function (Blueprint $table) {
            $table->increments('id');

            $table->unsignedInteger('leave_request_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('substitute_employee_id');
            $table->unsignedBigInteger('department_id');
            $table->text('responsibilities');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedBigInteger('assigned_by');
            $table->unsignedInteger('status_id');

            $table->timestamps();

            $table->unique(
                'leave_request_id',
                'ehr_leave_request_unique'
            );
            $table->index(
                ['department_id', 'start_date', 'end_date'],
                'ehr_department_period_index'
            );
            $table->index(
                ['employee_id', 'start_date', 'end_date'],
                'ehr_employee_period_index'
            );
            $table->index('substitute_employee_id', 'ehr_substitute_index');
            $table->index('assigned_by', 'ehr_assigned_by_index');
            $table->index('status_id', 'ehr_status_index');

            $table->foreign('leave_request_id', 'ehr_leave_request_fk')
                ->references('id')
                ->on('requests')
                ->restrictOnDelete();

            $table->foreign('employee_id', 'ehr_employee_fk')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign('substitute_employee_id', 'ehr_substitute_fk')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign('department_id', 'ehr_department_fk')
                ->references('id')
                ->on('departments')
                ->restrictOnDelete();

            $table->foreign('assigned_by', 'ehr_assigned_by_fk')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign('status_id', 'ehr_status_fk')
                ->references('id')
                ->on('lookup_values')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_handover_records');
    }
};
