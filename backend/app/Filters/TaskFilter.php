<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;

class TaskFilter extends BaseFilter
{
    protected function searchColumns(): array
    {
        return ['tasks.id', 'tasks.task_title', 'tasks.description'];
    }

    protected function searchRelations(): array
    {
        return [
            'request' => ['requests.reference_number', 'requests.title'],
            'workflowStep' => ['workflow_steps.step_name'],
            'assignee' => ['users.name', 'users.employee_number'],
        ];
    }

    protected function exactFilters(): array
    {
        return [
            'status_id' => 'tasks.status_id',
            'assignee_id' => 'tasks.assigned_to',
        ];
    }

    protected function customFilters(): array
    {
        return [
            'assigned_role_id' => function (Builder $query, mixed $value): void {
                $query->whereHas('workflowStep', function (Builder $stepQuery) use ($value): void {
                    $stepQuery->where(function (Builder $roleQuery) use ($value): void {
                        $roleQuery
                            ->where('assigned_role_id', $value)
                            ->orWhere('eligibility_role_id', $value);
                    });
                });
            },
            'workflow_id' => function (Builder $query, mixed $value): void {
                $query->whereHas(
                    'workflowVersion',
                    fn (Builder $versionQuery) => $versionQuery
                        ->where('workflow_id', $value)
                );
            },
        ];
    }

    protected function dateColumn(): ?string
    {
        return 'tasks.created_at';
    }

    protected function sortableColumns(): array
    {
        return [
            'created_at' => 'tasks.created_at',
            'due_date' => 'tasks.due_date',
            'task_title' => 'tasks.task_title',
            'id' => 'tasks.id',
        ];
    }

    protected function defaultSort(): string
    {
        return 'created_at';
    }

    protected function defaultDirection(): string
    {
        return 'desc';
    }
}
