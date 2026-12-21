<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('system_messages', 'message_type')) {
                $table->string('message_type', 20)->default('INFO');
            }

            if (! Schema::hasColumn('system_messages', 'category')) {
                $table->string('category', 100)->default('general');
            }
        });

        if (! Schema::hasIndex('system_messages', 'system_messages_category_type_idx')) {
            Schema::table('system_messages', function (Blueprint $table) {
                $table->index(['category', 'message_type'], 'system_messages_category_type_idx');
            });
        }

        if (! Schema::hasIndex('system_messages', 'system_messages_active_idx')) {
            Schema::table('system_messages', function (Blueprint $table) {
                $table->index('is_active', 'system_messages_active_idx');
            });
        }

        Schema::table('notifications', function (Blueprint $table) {
            if (! Schema::hasColumn('notifications', 'message_parameters')) {
                $table->json('message_parameters')->nullable();
            }
        });

        if (! Schema::hasTable('system_message_translations')) {
            Schema::create('system_message_translations', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('system_message_id');
                $table->string('locale', 20);
                $table->string('title')->nullable();
                $table->text('message');
                $table->timestamps();

                $table->foreign('system_message_id')
                    ->references('id')
                    ->on('system_messages')
                    ->cascadeOnDelete();
                $table->unique(
                    ['system_message_id', 'locale'],
                    'system_message_translations_message_locale_uq'
                );
                $table->index('locale', 'system_message_translations_locale_idx');
            });
        }

        $fallbackLocale = str_replace(
            '_',
            '-',
            (string) config('app.fallback_locale', 'en')
        );
        DB::table('system_messages')
            ->whereNotNull('message_template')
            ->where('message_template', '<>', '')
            ->orderBy('id')
            ->chunkById(100, function ($messages) use ($fallbackLocale): void {
                foreach ($messages as $message) {
                    DB::table('system_message_translations')->insertOrIgnore([
                        'system_message_id' => $message->id,
                        'locale' => $fallbackLocale,
                        'title' => $message->title,
                        'message' => $message->message_template,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });

        $this->insertDefaultMessages($fallbackLocale);
        $this->grantSystemMessagePermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('system_message_translations');

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropColumn('message_parameters');
        });

        Schema::table('system_messages', function (Blueprint $table) {
            if (Schema::hasIndex('system_messages', 'system_messages_category_type_idx')) {
                $table->dropIndex('system_messages_category_type_idx');
            }
            if (Schema::hasIndex('system_messages', 'system_messages_active_idx')) {
                $table->dropIndex('system_messages_active_idx');
            }
            $columns = array_values(array_filter(
                ['message_type', 'category'],
                fn (string $column): bool => Schema::hasColumn('system_messages', $column)
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }

    private function insertDefaultMessages(string $locale): void
    {
        $defaults = [
            ['EMPLOYEE_REGISTERED', 'SUCCESS', 'employees', 'Employee registered successfully.'],
            ['DEPARTMENT_CREATED', 'SUCCESS', 'departments', 'Department created successfully.'],
            ['DEPARTMENT_UPDATED', 'SUCCESS', 'departments', 'Department updated successfully.'],
            ['DEPARTMENT_DEACTIVATED', 'SUCCESS', 'departments', 'Department deactivated successfully.'],
            ['DEPARTMENTS_MERGED', 'SUCCESS', 'departments', 'Departments merged successfully.'],
            ['DEPARTMENT_REACTIVATED', 'SUCCESS', 'departments', 'Department reactivated successfully.'],
            ['REQUEST_SUBMITTED', 'SUCCESS', 'requests', 'Your request was submitted and the first approval task was assigned.'],
            ['REQUEST_RESUBMITTED', 'SUCCESS', 'requests', 'Your corrected request was resubmitted for review.'],
            ['WORKFLOW_CREATED', 'SUCCESS', 'workflows', 'Workflow created successfully.'],
            ['WORKFLOW_UPDATED', 'SUCCESS', 'workflows', 'Workflow updated successfully.'],
            ['WORKFLOW_ACTIVATED', 'SUCCESS', 'workflows', 'Workflow activated successfully.'],
            ['WORKFLOW_DEACTIVATED', 'SUCCESS', 'workflows', 'Workflow deactivated successfully.'],
            ['WORKFLOW_REACTIVATED', 'SUCCESS', 'workflows', 'Workflow reactivated successfully.'],
            ['TASK_APPROVED', 'SUCCESS', 'approvals', 'The workflow task was approved.'],
            ['TASK_REJECTED', 'SUCCESS', 'approvals', 'The workflow task was rejected.'],
            ['TASK_RETURNED', 'SUCCESS', 'approvals', 'The workflow task was returned for correction.'],
            ['TASK_ASSIGNED', 'INFO', 'notifications', 'Request :reference requires your review.', 'Approval task assigned'],
            ['REQUEST_APPROVED', 'SUCCESS', 'notifications', 'Your request :reference has been approved.', 'Request approved'],
            ['REQUEST_REJECTED', 'ERROR', 'notifications', 'Your request :reference was rejected. Reason: :reason', 'Request rejected'],
            ['REQUEST_RETURNED', 'WARNING', 'notifications', 'Your request :reference was returned. Reason: :reason', 'Request returned for correction'],
            ['SYSTEM_MESSAGE_CREATED', 'SUCCESS', 'system-messages', 'System message created successfully.'],
            ['SYSTEM_MESSAGE_UPDATED', 'SUCCESS', 'system-messages', 'System message updated successfully.'],
            ['MANAGER_ACTING_ASSIGNMENT_CREATED', 'SUCCESS', 'assignments', 'Acting Department Manager assignment created.'],
            ['MANAGER_ACTING_ASSIGNMENT_REVOKED', 'SUCCESS', 'assignments', 'Acting Department Manager assignment revoked.'],
            ['APPROVAL_ROUTE_CREATED', 'SUCCESS', 'workflows', 'Approval Route created.'],
            ['DEFAULT_APPROVAL_ROUTE_UPDATED', 'SUCCESS', 'workflows', 'Default Approval Route updated.'],
            ['APPROVAL_ROUTE_DELETED', 'SUCCESS', 'workflows', 'Approval Route deleted.'],
            ['OFFICER_RESPONSIBILITIES_SAVED', 'SUCCESS', 'assignments', 'Officer Primary and Backup responsibilities saved.'],
            ['OFFICER_ACTING_ASSIGNMENT_CREATED', 'SUCCESS', 'assignments', 'Officer Acting assignment created.'],
            ['OFFICER_ACTING_ASSIGNMENT_REVOKED', 'SUCCESS', 'assignments', 'Officer Acting assignment revoked.'],
            ['PROFILE_UPDATED', 'SUCCESS', 'profile', 'Profile updated successfully.'],
            ['REQUEST_FORM_SCHEMA_DRAFT_CREATED', 'SUCCESS', 'request-form-schemas', 'Draft schema version :version created.'],
            ['REQUEST_FORM_FIELD_SAVED', 'SUCCESS', 'request-form-schemas', 'Form field saved.'],
            ['REQUEST_FORM_FIELD_UPDATED', 'SUCCESS', 'request-form-schemas', 'Form field updated.'],
            ['REQUEST_FORM_FIELD_REMOVED', 'SUCCESS', 'request-form-schemas', 'Form field removed.'],
            ['REQUEST_FORM_FIELD_ORDER_SAVED', 'SUCCESS', 'request-form-schemas', 'Field order saved.'],
            ['REQUEST_FORM_SCHEMA_PUBLISHED', 'SUCCESS', 'request-form-schemas', 'Schema version :version published.'],
            ['POSITION_CREATED', 'SUCCESS', 'positions', 'Position created successfully.'],
            ['POSITION_UPDATED', 'SUCCESS', 'positions', 'Position updated successfully.'],
            ['POSITION_DEACTIVATED', 'SUCCESS', 'positions', 'Position deactivated successfully.'],
            ['POSITION_REACTIVATED', 'SUCCESS', 'positions', 'Position reactivated successfully.'],
            ['ROLE_PERMISSIONS_UPDATED', 'SUCCESS', 'roles', 'Role permissions updated successfully.'],
            ['REQUEST_TYPE_CREATED', 'SUCCESS', 'request-types', 'Request type created successfully.'],
            ['REQUEST_TYPE_UPDATED', 'SUCCESS', 'request-types', 'Request type updated successfully.'],
            ['REQUEST_TYPE_DEACTIVATED', 'SUCCESS', 'request-types', 'Request type deactivated successfully.'],
            ['REQUEST_TYPE_REACTIVATED', 'SUCCESS', 'request-types', 'Request type reactivated successfully.'],
            ['SELECTED_ROLE_CHANGED', 'SUCCESS', 'authorization', 'Active role changed to :role.'],
            ['MAXIMUM_LEAVE_DURATION_UPDATED', 'SUCCESS', 'system-settings', 'Maximum Leave Duration updated successfully.'],
            ['WORKFLOW_VERSION_CREATED', 'SUCCESS', 'workflows', 'Workflow version created successfully.'],
            ['WORKFLOW_FORM_SCHEMA_PINNED', 'SUCCESS', 'workflows', 'Published Form Schema Version pinned successfully.'],
            ['WORKFLOW_VERSION_PUBLISHED', 'SUCCESS', 'workflows', 'Workflow version published successfully.'],
            ['WORKFLOW_STEP_CREATED', 'SUCCESS', 'workflows', 'Workflow step created successfully.'],
            ['WORKFLOW_STEP_UPDATED', 'SUCCESS', 'workflows', 'Workflow step updated successfully.'],
            ['WORKFLOW_STEP_ORDER_UPDATED', 'SUCCESS', 'workflows', 'Workflow step order updated.'],
            ['WORKFLOW_STEP_DELETED', 'SUCCESS', 'workflows', 'Workflow step deleted successfully.'],
            ['WORKFLOW_RULE_CREATED', 'SUCCESS', 'workflows', 'Workflow rule created successfully.'],
            ['WORKFLOW_RULE_UPDATED', 'SUCCESS', 'workflows', 'Workflow rule updated successfully.'],
            ['WORKFLOW_RULE_ACTIVATED', 'SUCCESS', 'workflows', 'Workflow rule activated successfully.'],
            ['WORKFLOW_RULE_DEACTIVATED', 'SUCCESS', 'workflows', 'Workflow rule deactivated successfully.'],
            ['WORKFLOW_CONDITION_CREATED', 'SUCCESS', 'workflows', 'Condition created successfully.'],
            ['WORKFLOW_CONDITION_UPDATED', 'SUCCESS', 'workflows', 'Condition updated successfully.'],
            ['WORKFLOW_CONDITION_DELETED', 'SUCCESS', 'workflows', 'Condition deleted successfully.'],
            ['WORKFLOW_CONDITION_ORDER_UPDATED', 'SUCCESS', 'workflows', 'Condition order updated successfully.'],
            ['WORKFLOW_CONDITION_GROUP_ADDED', 'SUCCESS', 'workflows', 'OR condition group added.'],
            ['WORKFLOW_CONDITION_GROUP_ORDER_UPDATED', 'SUCCESS', 'workflows', 'Condition group order updated.'],
            ['WORKFLOW_CONDITION_GROUP_DELETED', 'SUCCESS', 'workflows', 'Condition group deleted.'],
            ['NOTIFICATION_MARKED_READ', 'SUCCESS', 'notifications', 'Notification marked as read.'],
            ['NOTIFICATION_ALREADY_READ', 'INFO', 'notifications', 'This notification was already read.'],
            ['NO_UNREAD_NOTIFICATIONS', 'INFO', 'notifications', 'There were no unread notifications to mark as read.'],
            ['ONE_NOTIFICATION_MARKED_READ', 'SUCCESS', 'notifications', '1 notification marked as read.'],
            ['NOTIFICATIONS_MARKED_READ', 'SUCCESS', 'notifications', ':count notifications marked as read.'],
            ['DM_ACTING_CREATED_FOR_ACTING', 'INFO', 'notifications', 'You have been formally assigned as Acting Department Manager for :department.', 'Department Manager Acting assignment created'],
            ['DM_ACTING_CREATED_FOR_PRIMARY', 'INFO', 'notifications', 'An Acting Department Manager was assigned for :department.', 'Department Manager Acting assignment created'],
            ['DM_ACTING_REVOKED_FOR_ACTING', 'WARNING', 'notifications', 'Your Acting Department Manager assignment for :department was revoked.', 'Department Manager Acting assignment revoked'],
            ['DM_ACTING_REVOKED_FOR_PRIMARY', 'INFO', 'notifications', 'The Acting Department Manager assignment for :department was revoked.', 'Department Manager Acting assignment revoked'],
            ['OFFICER_ACTING_CREATED_FOR_ACTING', 'INFO', 'notifications', 'You have been assigned as Acting :role for :department.', ':role Acting assignment created'],
            ['OFFICER_ACTING_CREATED_FOR_PRIMARY', 'INFO', 'notifications', 'An Acting :role was assigned for :department.', ':role Acting assignment created'],
            ['OFFICER_ACTING_REVOKED_FOR_ACTING', 'WARNING', 'notifications', 'Your Acting :role assignment for :department was revoked.', ':role Acting assignment revoked'],
            ['OFFICER_ACTING_REVOKED_FOR_PRIMARY', 'INFO', 'notifications', 'The Acting :role assignment for :department was revoked.', ':role Acting assignment revoked'],
            ['EMPLOYEE_REGISTERED_NOTICE', 'INFO', 'notifications', ':name (:employee_number) is registered and awaiting company email setup.', 'New employee registered'],
        ];

        foreach ($defaults as $default) {
            [$code, $type, $category, $message] = $default;
            $title = $default[4] ?? null;
            $existing = DB::table('system_messages')
                ->where('message_code', $code)
                ->first();

            if ($existing) {
                $messageId = $existing->id;
            } else {
                $messageId = DB::table('system_messages')->insertGetId([
                    'message_code' => $code,
                    'message_type' => $type,
                    'category' => $category,
                    'is_active' => true,
                    'title' => $title,
                    'message_template' => $message,
                    'description' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('system_message_translations')->insertOrIgnore([
                'system_message_id' => $messageId,
                'locale' => $locale,
                'title' => $title,
                'message' => $message,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function grantSystemMessagePermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('permission_role')) {
            return;
        }

        $roleId = DB::table('roles')
            ->where('role_name', 'System Administrator')
            ->value('id');
        $permissionIds = [];

        foreach (['view', 'create', 'update'] as $action) {
            $name = "system-messages.{$action}";
            DB::table('permissions')->insertOrIgnore([
                'permission_name' => $name,
                'description' => ucfirst($action).' system messages',
            ]);
            $permissionIds[] = DB::table('permissions')
                ->where('permission_name', $name)
                ->value('id');
        }

        if ($roleId) {
            foreach (array_filter($permissionIds) as $permissionId) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }
};
