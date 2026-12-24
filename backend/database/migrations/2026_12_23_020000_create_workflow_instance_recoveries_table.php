<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $categoryId = DB::table('lookup_categories')
            ->where('category_code', 'TASK_STATUS')
            ->where('is_active', true)
            ->value('id');

        if (! $categoryId) {
            throw new RuntimeException('The active TASK_STATUS category is required for workflow recovery.');
        }

        Schema::create('workflow_instance_recoveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('workflow_instance_id')->unique();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('workflow_version_id');
            $table->unsignedBigInteger('original_approval_route_id')->nullable();
            $table->unsignedBigInteger('manager_step_id');
            $table->unsignedBigInteger('hr_step_id');
            $table->unsignedBigInteger('final_step_id');
            $table->unsignedBigInteger('final_task_id');
            $table->unsignedBigInteger('manager_task_id')->nullable();
            $table->unsignedBigInteger('hr_task_id')->nullable();
            $table->unsignedBigInteger('final_assignee_id');
            $table->unsignedBigInteger('manager_assignee_id');
            $table->string('manager_assignment_basis', 20);
            $table->unsignedBigInteger('hr_assignee_id');
            $table->unsignedBigInteger('hr_allocation_id');
            $table->unsignedBigInteger('hr_source_department_id');
            $table->string('current_stage', 20);
            $table->string('status', 20);
            $table->text('reason');
            $table->unsignedBigInteger('initiated_by');
            $table->unsignedInteger('initiated_role_id');
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'current_stage'], 'workflow_recovery_stage_idx');
        });

        $exists = DB::table('lookup_values')
            ->where('category_id', $categoryId)
            ->where('value_code', 'ON_HOLD')
            ->exists();

        if (! $exists) {
            $value = [
                'category_id' => $categoryId,
                'value_code' => 'ON_HOLD',
                'is_active' => true,
            ];
            if (Schema::hasColumn('lookup_values', 'created_at')) {
                $value['created_at'] = now();
            }
            if (Schema::hasColumn('lookup_values', 'updated_at')) {
                $value['updated_at'] = now();
            }
            if (Schema::hasColumn('lookup_values', 'label')) {
                $value['label'] = 'On Hold';
            }
            if (Schema::hasColumn('lookup_values', 'value_name')) {
                $value['value_name'] = 'On Hold';
            }
            if (Schema::hasColumn('lookup_values', 'description')) {
                $value['description'] = 'Temporarily held during an audited workflow recovery.';
            }
            if (Schema::hasColumn('lookup_values', 'sort_order')) {
                $value['sort_order'] = (int) DB::table('lookup_values')
                    ->where('category_id', $categoryId)
                    ->max('sort_order') + 1;
            }

            DB::table('lookup_values')->insert($value);
        }
    }

    public function down(): void
    {
        $onHoldId = DB::table('lookup_values')
            ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
            ->where('lookup_categories.category_code', 'TASK_STATUS')
            ->where('lookup_values.value_code', 'ON_HOLD')
            ->value('lookup_values.id');

        if (
            DB::table('workflow_instance_recoveries')->exists()
            || ($onHoldId && DB::table('tasks')->where('status_id', $onHoldId)->exists())
        ) {
            throw new RuntimeException(
                'Workflow recovery history or held tasks exist; this migration cannot be rolled back safely.'
            );
        }

        Schema::dropIfExists('workflow_instance_recoveries');
    }
};
