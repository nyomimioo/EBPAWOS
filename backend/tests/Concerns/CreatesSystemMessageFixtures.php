<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait CreatesSystemMessageFixtures
{
    protected function createSystemMessageFixtures(): void
    {
        if (! Schema::hasTable('system_messages')) {
            Schema::create('system_messages', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('message_code', 100)->unique();
                $table->string('title')->nullable();
                $table->text('message_template')->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('message_type', 20)->default('INFO');
                $table->string('category', 100)->default('general');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('system_message_translations')) {
            Schema::create('system_message_translations', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('system_message_id');
                $table->string('locale', 20);
                $table->string('title')->nullable();
                $table->text('message');
                $table->timestamps();
                $table->unique(['system_message_id', 'locale']);
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('notification_type_id');
                $table->unsignedInteger('system_message_id')->nullable();
                $table->json('message_parameters')->nullable();
                $table->string('title')->nullable();
                $table->text('message')->nullable();
                $table->string('related_type', 100)->nullable();
                $table->unsignedInteger('related_id')->nullable();
                $table->dateTime('read_at')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        } else {
            Schema::table('notifications', function (Blueprint $table): void {
                if (! Schema::hasColumn('notifications', 'system_message_id')) {
                    $table->unsignedInteger('system_message_id')->nullable();
                }
                if (! Schema::hasColumn('notifications', 'message_parameters')) {
                    $table->json('message_parameters')->nullable();
                }
            });
        }

        foreach ($this->systemMessageFixtureDefaults() as [$code, $type, $category, $title, $text]) {
            DB::table('system_messages')->insertOrIgnore([
                'message_code' => $code,
                'message_type' => $type,
                'category' => $category,
                'is_active' => true,
                'title' => $title,
                'message_template' => $text,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $messageId = DB::table('system_messages')
                ->where('message_code', $code)
                ->value('id');
            DB::table('system_message_translations')->insertOrIgnore([
                'system_message_id' => $messageId,
                'locale' => 'en',
                'title' => $title,
                'message' => $text,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function systemMessageFixtureDefaults(): array
    {
        return [
            ['TASK_ASSIGNED', 'INFO', 'notifications', 'Approval task assigned', 'Request :reference requires your review.'],
            ['REQUEST_APPROVED', 'SUCCESS', 'notifications', 'Request approved', 'Your request :reference has been approved.'],
            ['REQUEST_REJECTED', 'ERROR', 'notifications', 'Request rejected', 'Your request :reference was rejected. Reason: :reason'],
            ['REQUEST_RETURNED', 'WARNING', 'notifications', 'Request returned for correction', 'Your request :reference was returned. Reason: :reason'],
            ['DM_ACTING_CREATED_FOR_ACTING', 'INFO', 'notifications', 'Department Manager Acting assignment created', 'You have been formally assigned as Acting Department Manager for :department.'],
            ['DM_ACTING_CREATED_FOR_PRIMARY', 'INFO', 'notifications', 'Department Manager Acting assignment created', 'An Acting Department Manager was assigned for :department.'],
            ['DM_ACTING_REVOKED_FOR_ACTING', 'WARNING', 'notifications', 'Department Manager Acting assignment revoked', 'Your Acting Department Manager assignment for :department was revoked.'],
            ['DM_ACTING_REVOKED_FOR_PRIMARY', 'INFO', 'notifications', 'Department Manager Acting assignment revoked', 'The Acting Department Manager assignment for :department was revoked.'],
            ['OFFICER_ACTING_CREATED_FOR_ACTING', 'INFO', 'notifications', ':role Acting assignment created', 'You have been assigned as Acting :role for :department.'],
            ['OFFICER_ACTING_CREATED_FOR_PRIMARY', 'INFO', 'notifications', ':role Acting assignment created', 'An Acting :role was assigned for :department.'],
            ['OFFICER_ACTING_REVOKED_FOR_ACTING', 'WARNING', 'notifications', ':role Acting assignment revoked', 'Your Acting :role assignment for :department was revoked.'],
            ['OFFICER_ACTING_REVOKED_FOR_PRIMARY', 'INFO', 'notifications', ':role Acting assignment revoked', 'The Acting :role assignment for :department was revoked.'],
            ['EMPLOYEE_REGISTERED_NOTICE', 'INFO', 'notifications', 'New employee registered', ':name (:employee_number) is registered and awaiting company email setup.'],
            ['WORKFLOW_CONDITION_CREATED', 'SUCCESS', 'workflows', null, 'Condition created successfully.'],
            ['WORKFLOW_FORM_SCHEMA_PINNED', 'SUCCESS', 'workflows', null, 'Published Form Schema Version pinned successfully.'],
        ];
    }
}
