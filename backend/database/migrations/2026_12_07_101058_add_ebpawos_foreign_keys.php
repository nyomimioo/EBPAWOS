<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Users
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('department_id')
                ->references('id')
                ->on('departments')
                ->nullOnDelete();

            $table->foreign('account_status_id')
                ->references('id')
                ->on('lookup_values')
                ->nullOnDelete();

            $table->foreign('onboarding_status_id')
                ->references('id')
                ->on('lookup_values');

            $table->foreign('registered_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('company_email_recorded_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // Department Manager Assignments
        Schema::table('department_manager_assignments', function (Blueprint $table) {
            $table->foreign('department_id')
                ->references('id')
                ->on('departments');

            $table->foreign('user_id')
                ->references('id')
                ->on('users');

            $table->foreign('assigned_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('status_id')
                ->references('id')
                ->on('lookup_values');

            $table->foreign(
                'active_primary_department_id',
                'dmaa_active_primary_department_fk'
            )
                ->references('id')
                ->on('departments');
        });

        // Role User
        Schema::table('role_user', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign('role_id')
                ->references('id')
                ->on('roles')
                ->cascadeOnDelete();
        });

        // Permission Role
        Schema::table('permission_role', function (Blueprint $table) {
            $table->foreign('permission_id')
                ->references('id')
                ->on('permissions')
                ->cascadeOnDelete();

            $table->foreign('role_id')
                ->references('id')
                ->on('roles')
                ->cascadeOnDelete();
        });

        // Employee Invitations
        Schema::table('employee_invitations', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users');

            $table->foreign('sent_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('invitation_status_id')
                ->references('id')
                ->on('lookup_values');
        });

        // Address Hierarchy
        Schema::table('regions', function (Blueprint $table) {
            $table->foreign('country_id')
                ->references('id')
                ->on('countries');
        });

        Schema::table('cities', function (Blueprint $table) {
            $table->foreign('region_id')
                ->references('id')
                ->on('regions');
        });

        Schema::table('townships', function (Blueprint $table) {
            $table->foreign('city_id')
                ->references('id')
                ->on('cities');
        });

        Schema::table('wards', function (Blueprint $table) {
            $table->foreign('township_id')
                ->references('id')
                ->on('townships');
        });

        Schema::table('streets', function (Blueprint $table) {
            $table->foreign('ward_id')
                ->references('id')
                ->on('wards');
        });

        Schema::table('building_numbers', function (Blueprint $table) {
            $table->foreign('street_id')
                ->references('id')
                ->on('streets');
        });

        // Addresses
        Schema::table('addresses', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign('building_number_id')
                ->references('id')
                ->on('building_numbers');
        });

        // Requests
        Schema::table('requests', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users');

            $table->foreign('request_type_id')
                ->references('id')
                ->on('request_types');

            $table->foreign('department_id')
                ->references('id')
                ->on('departments');

            $table->foreign('status_id')
                ->references('id')
                ->on('lookup_values');
        });

        // Request Attachments
        Schema::table('request_attachments', function (Blueprint $table) {
            $table->foreign('request_id')
                ->references('id')
                ->on('requests')
                ->cascadeOnDelete();

            $table->foreign('uploaded_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // Request Status Histories
        Schema::table('request_status_histories', function (Blueprint $table) {
            $table->foreign('request_id')
                ->references('id')
                ->on('requests')
                ->cascadeOnDelete();

            $table->foreign('old_status_id')
                ->references('id')
                ->on('lookup_values')
                ->nullOnDelete();

            $table->foreign('new_status_id')
                ->references('id')
                ->on('lookup_values')
                ->nullOnDelete();

            $table->foreign('changed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });


        // Workflow Rule Sets
        Schema::table('workflow_rule_sets', function (Blueprint $table) {
            $table->foreign('request_type_id')
                ->references('id')
                ->on('request_types');

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('default_workflow_version_id')
                ->references('id')
                ->on('workflow_versions')
                ->nullOnDelete();
        });

        // Workflow Rules
        Schema::table('workflow_rules', function (Blueprint $table) {
            $table->foreign('workflow_rule_set_id')
                ->references('id')
                ->on('workflow_rule_sets')
                ->cascadeOnDelete();

            $table->foreign('workflow_version_id')
                ->references('id')
                ->on('workflow_versions');

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // Workflow Rule Conditions
        Schema::table('workflow_rule_conditions', function (Blueprint $table) {
            $table->foreign('workflow_rule_id')
                ->references('id')
                ->on('workflow_rules')
                ->cascadeOnDelete();
        });

        // Workflows
        Schema::table('workflows', function (Blueprint $table) {
            $table->foreign('request_type_id')
                ->references('id')
                ->on('request_types');

            $table->foreign('status_id')
                ->references('id')
                ->on('lookup_values');
        });

        // Workflow Versions
        Schema::table('workflow_versions', function (Blueprint $table) {
            $table->foreign('workflow_id')
                ->references('id')
                ->on('workflows')
                ->cascadeOnDelete();

            $table->foreign('status_id')
                ->references('id')
                ->on('lookup_values');

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // Workflow Steps
        Schema::table('workflow_steps', function (Blueprint $table) {
            $table->foreign('workflow_version_id')
                ->references('id')
                ->on('workflow_versions')
                ->cascadeOnDelete();

            $table->foreign('assigned_role_id')
                ->references('id')
                ->on('roles')
                ->nullOnDelete();

            $table->foreign('assigned_user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // Workflow Instances
        Schema::table('workflow_instances', function (Blueprint $table) {
            $table->foreign('request_id')
                ->references('id')
                ->on('requests');

            $table->foreign('workflow_version_id')
                ->references('id')
                ->on('workflow_versions');

            $table->foreign('status_id')
                ->references('id')
                ->on('lookup_values');

            $table->foreign(
                ['current_step_id', 'workflow_version_id'],
                'workflow_instances_current_step_version_fk'
            )
                ->references(['id', 'workflow_version_id'])
                ->on('workflow_steps');
        });

        // Workflow Instance Histories
        Schema::table('workflow_instance_histories', function (Blueprint $table) {
            $table->foreign(
                ['workflow_instance_id', 'workflow_version_id'],
                'workflow_histories_instance_version_fk'
            )
                ->references(['id', 'workflow_version_id'])
                ->on('workflow_instances')
                ->cascadeOnDelete();

            $table->foreign(
                ['from_step_id', 'workflow_version_id'],
                'workflow_histories_from_step_version_fk'
            )
                ->references(['id', 'workflow_version_id'])
                ->on('workflow_steps');

            $table->foreign(
                ['to_step_id', 'workflow_version_id'],
                'workflow_histories_to_step_version_fk'
            )
                ->references(['id', 'workflow_version_id'])
                ->on('workflow_steps');

            $table->foreign('performed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // Approval Actions
        Schema::table('approval_actions', function (Blueprint $table) {
            $table->foreign(
                ['workflow_instance_id', 'workflow_version_id'],
                'approval_actions_instance_version_fk'
            )
                ->references(['id', 'workflow_version_id'])
                ->on('workflow_instances')
                ->cascadeOnDelete();

            $table->foreign(
                ['workflow_step_id', 'workflow_version_id'],
                'approval_actions_step_version_fk'
            )
                ->references(['id', 'workflow_version_id'])
                ->on('workflow_steps');

            $table->foreign('acted_by')
                ->references('id')
                ->on('users');

            $table->foreign('action_id')
                ->references('id')
                ->on('lookup_values');
        });

        // Tasks
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreign('request_id')
                ->references('id')
                ->on('requests');

            $table->foreign('assigned_to')
                ->references('id')
                ->on('users');

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign(
                ['workflow_instance_id', 'workflow_version_id'],
                'tasks_instance_version_fk'
            )
                ->references(['id', 'workflow_version_id'])
                ->on('workflow_instances');

            $table->foreign(
                ['workflow_step_id', 'workflow_version_id'],
                'tasks_step_version_fk'
            )
                ->references(['id', 'workflow_version_id'])
                ->on('workflow_steps');

            $table->foreign('status_id')
                ->references('id')
                ->on('lookup_values');

            $table->foreign('priority_id')
                ->references('id')
                ->on('lookup_values');
        });

        // Task Status Histories
        Schema::table('task_status_histories', function (Blueprint $table) {
            $table->foreign('task_id')
                ->references('id')
                ->on('tasks')
                ->cascadeOnDelete();

            $table->foreign('old_status_id')
                ->references('id')
                ->on('lookup_values')
                ->nullOnDelete();

            $table->foreign('new_status_id')
                ->references('id')
                ->on('lookup_values')
                ->nullOnDelete();

            $table->foreign('changed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // Task Assignment Histories
        Schema::table('task_assignment_histories', function (Blueprint $table) {
            $table->foreign('task_id')
                ->references('id')
                ->on('tasks')
                ->cascadeOnDelete();

            $table->foreign('previous_assigned_to')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('new_assigned_to')
                ->references('id')
                ->on('users');

            $table->foreign('reassigned_by')
                ->references('id')
                ->on('users');
        });

        // Notifications
        Schema::table('notifications', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign('notification_type_id')
                ->references('id')
                ->on('lookup_values');

            $table->foreign('system_message_id')
                ->references('id')
                ->on('system_messages')
                ->nullOnDelete();
        });

        // Audit Logs
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */

    public function down(): void
    {
        // Audit Logs
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        // Notifications
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['notification_type_id']);
            $table->dropForeign(['system_message_id']);
        });

        // Task Assignment Histories
        Schema::table('task_assignment_histories', function (Blueprint $table) {
            $table->dropForeign(['task_id']);
            $table->dropForeign(['previous_assigned_to']);
            $table->dropForeign(['new_assigned_to']);
            $table->dropForeign(['reassigned_by']);
        });

        // Task Status Histories
        Schema::table('task_status_histories', function (Blueprint $table) {
            $table->dropForeign(['task_id']);
            $table->dropForeign(['old_status_id']);
            $table->dropForeign(['new_status_id']);
            $table->dropForeign(['changed_by']);
        });

        // Tasks
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign('tasks_instance_version_fk');
            $table->dropForeign('tasks_step_version_fk');
            $table->dropForeign(['request_id']);
            $table->dropForeign(['assigned_to']);
            $table->dropForeign(['created_by']);
            $table->dropForeign(['status_id']);
            $table->dropForeign(['priority_id']);
        });

        // Approval Actions
        Schema::table('approval_actions', function (Blueprint $table) {
            $table->dropForeign('approval_actions_instance_version_fk');
            $table->dropForeign('approval_actions_step_version_fk');
            $table->dropForeign(['acted_by']);
            $table->dropForeign(['action_id']);
        });

        // Workflow Instance Histories
        Schema::table('workflow_instance_histories', function (Blueprint $table) {
            $table->dropForeign('workflow_histories_instance_version_fk');
            $table->dropForeign('workflow_histories_from_step_version_fk');
            $table->dropForeign('workflow_histories_to_step_version_fk');
            $table->dropForeign(['performed_by']);
        });

        // Workflow Instances
        Schema::table('workflow_instances', function (Blueprint $table) {
            $table->dropForeign('workflow_instances_current_step_version_fk');
            $table->dropForeign(['request_id']);
            $table->dropForeign(['workflow_version_id']);
            $table->dropForeign(['status_id']);
        });

        // Workflow Steps
        Schema::table('workflow_steps', function (Blueprint $table) {
            $table->dropForeign(['workflow_version_id']);
            $table->dropForeign(['assigned_role_id']);
            $table->dropForeign(['assigned_user_id']);
        });

        // Workflow Versions
        Schema::table('workflow_versions', function (Blueprint $table) {
            $table->dropForeign(['workflow_id']);
            $table->dropForeign(['status_id']);
            $table->dropForeign(['created_by']);
        });

        // Workflows
        Schema::table('workflows', function (Blueprint $table) {
            $table->dropForeign(['request_type_id']);
            $table->dropForeign(['status_id']);
        });

        // Workflow Rule Conditions
        Schema::table('workflow_rule_conditions', function (Blueprint $table) {
            $table->dropForeign(['workflow_rule_id']);
        });

        // Workflow Rules
        Schema::table('workflow_rules', function (Blueprint $table) {
            $table->dropForeign(['workflow_rule_set_id']);
            $table->dropForeign(['workflow_version_id']);
            $table->dropForeign(['created_by']);
        });

        // Workflow Rule Sets
        Schema::table('workflow_rule_sets', function (Blueprint $table) {
            $table->dropForeign(['request_type_id']);
            $table->dropForeign(['created_by']);
            $table->dropForeign(['default_workflow_version_id']);
        });

        // Request Status Histories
        Schema::table('request_status_histories', function (Blueprint $table) {
            $table->dropForeign(['request_id']);
            $table->dropForeign(['old_status_id']);
            $table->dropForeign(['new_status_id']);
            $table->dropForeign(['changed_by']);
        });

        // Request Attachments
        Schema::table('request_attachments', function (Blueprint $table) {
            $table->dropForeign(['request_id']);
            $table->dropForeign(['uploaded_by']);
        });

        // Requests
        Schema::table('requests', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['request_type_id']);
            $table->dropForeign(['department_id']);
            $table->dropForeign(['status_id']);
        });

        // Addresses
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['building_number_id']);
        });

        // Address Hierarchy
        Schema::table('building_numbers', function (Blueprint $table) {
            $table->dropForeign(['street_id']);
        });

        Schema::table('streets', function (Blueprint $table) {
            $table->dropForeign(['ward_id']);
        });

        Schema::table('wards', function (Blueprint $table) {
            $table->dropForeign(['township_id']);
        });

        Schema::table('townships', function (Blueprint $table) {
            $table->dropForeign(['city_id']);
        });

        Schema::table('cities', function (Blueprint $table) {
            $table->dropForeign(['region_id']);
        });

        Schema::table('regions', function (Blueprint $table) {
            $table->dropForeign(['country_id']);
        });

        // Employee Invitations
        Schema::table('employee_invitations', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['sent_by']);
            $table->dropForeign(['invitation_status_id']);
        });

        // Permission Role
        Schema::table('permission_role', function (Blueprint $table) {
            $table->dropForeign(['permission_id']);
            $table->dropForeign(['role_id']);
        });

        // Role User
        Schema::table('role_user', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['role_id']);
        });

        // Department Manager Assignments
        Schema::table('department_manager_assignments', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropForeign(['user_id']);
            $table->dropForeign(['assigned_by']);
            $table->dropForeign(['status_id']);
            $table->dropForeign('dmaa_active_primary_department_fk');
        });

        // Users
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropForeign(['account_status_id']);
            $table->dropForeign(['onboarding_status_id']);
            $table->dropForeign(['registered_by']);
            $table->dropForeign(['company_email_recorded_by']);
        });
    }
};
