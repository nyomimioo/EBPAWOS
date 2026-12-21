<?php

namespace App\Services;

use App\Models\Department;
use App\Models\DepartmentManagerAssignment;
use App\Models\Role;
use App\Models\User;
use App\Support\Workflow\WorkflowApprovalAuthority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class WorkflowStepAssigneeEligibility
{
    public function eligibleUsersQuery(Role $role, Department $department): Builder
    {
        $users = User::query()
            ->whereHas('accountStatus', function (Builder $statusQuery): void {
                $statusQuery
                    ->where('value_code', 'ACTIVE')
                    ->where('is_active', true)
                    ->whereHas('category', function (Builder $categoryQuery): void {
                        $categoryQuery
                            ->where('category_code', 'ACCOUNT_STATUS')
                            ->where('is_active', true);
                    });
            });

        if (
            ! $role->is_active
            || ! $department->is_active
            || ! WorkflowApprovalAuthority::mayActInRole($role->role_name)
        ) {
            return $users->whereRaw('1 = 0');
        }

        $users->whereHas('roles', function (Builder $roleQuery) use ($role): void {
            $roleQuery
                ->where('roles.id', $role->id)
                ->where('roles.is_active', true);
        });

        if ($role->role_name === 'Department Manager') {
            return $users->where(function (Builder $query) use ($department): void {
                $query->whereHas(
                    'departmentManagerAssignments',
                    fn (Builder $assignments) => $this->applyDepartmentManagerAssignmentScope(
                        $assignments,
                        $department,
                        'PRIMARY'
                    )
                )->orWhereHas(
                    'departmentManagerAssignments',
                    fn (Builder $assignments) => $this->applyDepartmentManagerAssignmentScope(
                        $assignments,
                        $department,
                        'ACTING'
                    )
                );
            });
        }

        if ($role->role_name === 'Final Approver') {
            return $users;
        }

        return $users
            ->where('department_id', $department->id)
            ->whereHas('department', function (Builder $departmentQuery): void {
                $departmentQuery->where('is_active', true);
            });
    }

    public function departmentManagerEligibleUsersQuery(
        Role $role,
        Department $department,
        string $assignmentType
    ): Builder {
        if ($role->role_name !== 'Department Manager') {
            return User::query()->whereRaw('1 = 0');
        }

        $users = User::query()
            ->whereHas('accountStatus', function (Builder $statusQuery): void {
                $statusQuery
                    ->where('value_code', 'ACTIVE')
                    ->where('is_active', true)
                    ->whereHas('category', function (Builder $categoryQuery): void {
                        $categoryQuery
                            ->where('category_code', 'ACCOUNT_STATUS')
                            ->where('is_active', true);
                    });
            })
            ->whereHas('roles', function (Builder $roleQuery) use ($role): void {
                $roleQuery
                    ->where('roles.id', $role->id)
                    ->where('roles.is_active', true);
            })
            ->whereHas(
                'departmentManagerAssignments',
                fn (Builder $assignments) => $this->applyDepartmentManagerAssignmentScope(
                    $assignments,
                    $department,
                    $assignmentType
                )
            );

        if (! $role->is_active || ! $department->is_active) {
            return $users->whereRaw('1 = 0');
        }

        return $users;
    }

    public function departmentManagerActingAssignmentsQuery(
        Role $role,
        Department $department
    ): Builder {
        if (! $role->is_active || ! $department->is_active) {
            return DepartmentManagerAssignment::query()->whereRaw('1 = 0');
        }

        return $this->eligibleDepartmentManagerAssignmentsQuery(
            $role,
            $department,
            'ACTING'
        )->with('user');
    }

    public function authorizedDepartmentIdsFor(User $actor, Role $role): array
    {
        if (
            ! $role->is_active
            || $role->role_name !== 'Department Manager'
            || ! $this->isEligibleDepartmentManager($actor, $role)
        ) {
            return [];
        }

        $effectiveActingAssignments = $this->eligibleDepartmentManagerAssignmentsQuery(
            $role,
            null,
            'ACTING'
        );
        $actingDepartmentIds = (clone $effectiveActingAssignments)
            ->where('user_id', $actor->id)
            ->pluck('department_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $primaryDepartmentIds = $this->eligibleDepartmentManagerAssignmentsQuery(
            $role,
            null,
            'PRIMARY'
        )
            ->where('user_id', $actor->id)
            ->whereNotIn(
                'department_id',
                (clone $effectiveActingAssignments)->select('department_id')
            )
            ->pluck('department_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_values(array_unique([
            ...$actingDepartmentIds,
            ...$primaryDepartmentIds,
        ]));
    }

    private function applyDepartmentManagerAssignmentScope(
        Builder $assignments,
        ?Department $department,
        string $assignmentType
    ): void {
        $assignments->where('assignment_type', $assignmentType);

        if ($department !== null) {
            $assignments->where('department_id', $department->id);
        }

        $assignments->whereHas('status', function (Builder $statusQuery): void {
            $statusQuery
                ->where('value_code', 'ACTIVE')
                ->where('is_active', true)
                ->whereHas('category', function (Builder $categoryQuery): void {
                    $categoryQuery
                        ->where('category_code', 'MANAGER_ASSIGNMENT_STATUS')
                        ->where('is_active', true);
                });
        });

        $now = Carbon::now();
        $hasEffectiveStart = Schema::hasColumn(
            'department_manager_assignments',
            'effective_start_at'
        );
        $hasEffectiveEnd = Schema::hasColumn(
            'department_manager_assignments',
            'effective_end_at'
        );

        if ($assignmentType === 'ACTING') {
            if ($hasEffectiveStart !== $hasEffectiveEnd) {
                $assignments->whereRaw('1 = 0');

                return;
            }

            if ($hasEffectiveStart && $hasEffectiveEnd) {
                $assignments->where(function (Builder $period) use ($now): void {
                    $period
                        ->where(function (Builder $effective) use ($now): void {
                            $effective
                                ->whereNotNull('effective_start_at')
                                ->where('effective_start_at', '<=', $now)
                                ->whereNotNull('effective_end_at')
                                ->where('effective_end_at', '>', $now);
                        })
                        ->orWhere(function (Builder $legacy) use ($now): void {
                            $legacy
                                ->whereNull('effective_start_at')
                                ->whereNull('effective_end_at')
                                ->whereNotNull('start_date')
                                ->where('start_date', '<=', $now->toDateString())
                                ->whereNotNull('end_date')
                                ->where('end_date', '>', $now->toDateString());
                        });
                });

                return;
            }

            $assignments
                ->whereNotNull('start_date')
                ->where('start_date', '<=', $now->toDateString())
                ->whereNotNull('end_date')
                ->where('end_date', '>', $now->toDateString());

            return;
        }

        if ($hasEffectiveStart && $hasEffectiveEnd) {
            $assignments->where(function (Builder $period) use ($now): void {
                $period
                    ->where(function (Builder $effective) use ($now): void {
                        $effective
                            ->where(function (Builder $configured): void {
                                $configured->whereNotNull('effective_start_at')
                                    ->orWhereNotNull('effective_end_at');
                            })
                            ->where(function (Builder $start) use ($now): void {
                                $start->whereNull('effective_start_at')
                                    ->orWhere('effective_start_at', '<=', $now);
                            })
                            ->where(function (Builder $end) use ($now): void {
                                $end->whereNull('effective_end_at')
                                    ->orWhere('effective_end_at', '>', $now);
                            });
                    })
                    ->orWhere(function (Builder $legacy) use ($now): void {
                        $legacy
                            ->whereNull('effective_start_at')
                            ->whereNull('effective_end_at')
                            ->where(function (Builder $dates) use ($now): void {
                                $dates->whereNull('start_date')
                                    ->orWhere('start_date', '<=', $now->toDateString());
                            })
                            ->where(function (Builder $dates) use ($now): void {
                                $dates->whereNull('end_date')
                                    ->orWhere('end_date', '>', $now->toDateString());
                                        });
                            });
                });

            return;
        }

        $assignments
            ->where(function (Builder $dates) use ($now): void {
                $dates->whereNull('start_date')
                    ->orWhere('start_date', '<=', $now->toDateString());
            })
            ->where(function (Builder $dates) use ($now): void {
                $dates->whereNull('end_date')
                    ->orWhere('end_date', '>', $now->toDateString());
            });
    }

    private function eligibleDepartmentManagerAssignmentsQuery(
        Role $role,
        ?Department $department,
        string $assignmentType
    ): Builder {
        $query = DepartmentManagerAssignment::query()
            ->whereHas('user.accountStatus', function (Builder $statusQuery): void {
                $statusQuery
                    ->where('value_code', 'ACTIVE')
                    ->where('is_active', true)
                    ->whereHas('category', function (Builder $categoryQuery): void {
                        $categoryQuery
                            ->where('category_code', 'ACCOUNT_STATUS')
                            ->where('is_active', true);
                    });
            })
            ->whereHas('user.roles', function (Builder $roleQuery) use ($role): void {
                $roleQuery
                    ->where('roles.id', $role->id)
                    ->where('roles.is_active', true);
            })
            ->whereHas('department', function (Builder $departmentQuery): void {
                $departmentQuery->where('is_active', true);
            });

        $this->applyDepartmentManagerAssignmentScope(
            $query,
            $department,
            $assignmentType
        );

        return $query;
    }

    private function isEligibleDepartmentManager(User $user, Role $role): bool
    {
        return $user->accountStatus?->value_code === 'ACTIVE'
            && $user->accountStatus?->is_active
            && $user->accountStatus?->category?->category_code === 'ACCOUNT_STATUS'
            && $user->accountStatus?->category?->is_active
            && $user->roles()
                ->where('roles.id', $role->id)
                ->where('roles.is_active', true)
                ->exists();
    }
}
