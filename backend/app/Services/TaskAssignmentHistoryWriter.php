<?php

namespace App\Services;

use App\Models\Request as EmployeeRequest;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class TaskAssignmentHistoryWriter
{
    public function recordInitialAssignment(
        Task $task,
        EmployeeRequest $request,
        WorkflowInstance $instance,
        WorkflowStep $step,
        User $assignedBy,
        OfficerAssigneeProvenance $assignee,
        Carbon $assignedAt
    ): void {
        if (! Schema::hasTable('task_assignment_histories')) {
            if ($assignee->allocationId !== null) {
                throw new RuntimeException(
                    'Dynamic Officer task assignments require task assignment history storage.'
                );
            }

            return;
        }

        $this->assertDynamicHistoryColumns($assignee);
        $history = [
            'task_id' => $task->id,
            'previous_assigned_to' => null,
            'new_assigned_to' => $assignee->user->id,
            'reassigned_by' => $assignedBy->id,
            'reason' => 'Initial workflow task assignment.',
            'assigned_at' => $assignedAt,
        ];

        $optional = [
            'officer_work_assignment_id' => $assignee->allocationId,
            'officer_responsibility_id' => $assignee->responsibilityId,
            'officer_acting_work_assignment_id' => $assignee->actingAllocationId,
            'request_department_id' => $request->department_id,
            'request_type_id' => $request->request_type_id,
            'assignment_basis' => $assignee->basis,
            'assignment_snapshot' => json_encode([
                'assigned_user_id' => $assignee->user->id,
                'assignment_basis' => $assignee->basis,
                'officer_work_assignment_id' => $assignee->allocationId,
                'officer_responsibility_id' => $assignee->responsibilityId,
                'officer_acting_work_assignment_id' => $assignee->actingAllocationId,
                'department_id' => $request->department_id,
                'request_type_id' => $request->request_type_id,
                'workflow_instance_id' => $instance->id,
                'workflow_version_id' => $instance->workflow_version_id,
                'workflow_step_id' => $step->id,
                'assigned_at' => $assignedAt->toISOString(),
            ], JSON_THROW_ON_ERROR),
        ];

        foreach ($optional as $column => $value) {
            if (Schema::hasColumn('task_assignment_histories', $column)) {
                $history[$column] = $value;
            }
        }

        DB::table('task_assignment_histories')->insert($history);
    }

    public function recordReassignment(
        Task $task,
        EmployeeRequest $request,
        WorkflowInstance $instance,
        WorkflowStep $step,
        User $assignedBy,
        OfficerAssigneeProvenance $assignee,
        Carbon $assignedAt,
        string $reason
    ): void {
        $this->assertDynamicHistoryColumns($assignee);

        $snapshot = [
            'assigned_user_id' => $assignee->user->id,
            'assignment_basis' => $assignee->basis,
            'officer_work_assignment_id' => $assignee->allocationId,
            'officer_responsibility_id' => $assignee->responsibilityId,
            'officer_acting_work_assignment_id' => $assignee->actingAllocationId,
            'department_id' => $request->department_id,
            'request_type_id' => $request->request_type_id,
            'workflow_instance_id' => $instance->id,
            'workflow_version_id' => $instance->workflow_version_id,
            'workflow_step_id' => $step->id,
            'assigned_at' => $assignedAt->toISOString(),
        ];

        DB::table('task_assignment_histories')->insert([
            'task_id' => $task->id,
            'previous_assigned_to' => $task->assigned_to,
            'new_assigned_to' => $assignee->user->id,
            'reassigned_by' => $assignedBy->id,
            'reason' => $reason,
            'assigned_at' => $assignedAt,
            'officer_work_assignment_id' => $assignee->allocationId,
            'officer_responsibility_id' => $assignee->responsibilityId,
            'officer_acting_work_assignment_id' => $assignee->actingAllocationId,
            'request_department_id' => $request->department_id,
            'request_type_id' => $request->request_type_id,
            'assignment_basis' => $assignee->basis,
            'assignment_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
        ]);
    }

    private function assertDynamicHistoryColumns(OfficerAssigneeProvenance $assignee): void
    {
        if ($assignee->allocationId === null) {
            return;
        }

        foreach ([
            'officer_work_assignment_id',
            'officer_responsibility_id',
            'officer_acting_work_assignment_id',
            'request_department_id',
            'request_type_id',
            'assignment_basis',
            'assignment_snapshot',
        ] as $column) {
            if (! Schema::hasColumn('task_assignment_histories', $column)) {
                throw new RuntimeException(
                    "Dynamic Officer task assignment history requires task_assignment_histories.{$column}."
                );
            }
        }
    }
}
