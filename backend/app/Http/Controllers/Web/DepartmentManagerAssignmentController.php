<?php

namespace App\Http\Controllers\Web;

use App\Contracts\DepartmentManagerAssignmentServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\RevokeDepartmentManagerActingAssignmentRequest;
use App\Http\Requests\StoreDepartmentManagerActingAssignmentRequest;
use App\Models\Department;
use App\Models\DepartmentManagerAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DepartmentManagerAssignmentController extends Controller
{
    public function __construct(
        private readonly DepartmentManagerAssignmentServiceInterface $assignmentService
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeSystemAdministrator(
            $request,
            'department-manager-assignments.view'
        );

        $departmentId = $request->filled('department_id')
            ? $request->integer('department_id')
            : old('department_id');
        $departmentId = $departmentId !== null && $departmentId !== ''
            ? (int) $departmentId
            : (int) old('department_id', 0);

        return view('department-manager-assignments.index', [
            'departments' => Department::query()
                ->where('is_active', true)
                ->orderBy('department_name')
                ->get(),
            'departmentId' => $departmentId,
            'assignments' => $this->assignmentService->getAssignments($departmentId),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeSystemAdministrator(
            $request,
            'department-manager-assignments.create'
        );

        $departments = Department::query()
            ->where('is_active', true)
            ->orderBy('department_name')
            ->get();
        $departmentId = $request->filled('department_id')
            ? $request->integer('department_id')
            : old('department_id');
        $departmentId = $departmentId !== null && $departmentId !== ''
            ? (int) $departmentId
            : null;
        $department = $departmentId
            ? $departments->firstWhere('id', $departmentId)
            : null;

        return view('department-manager-assignments.create', [
            'departments' => $departments,
            'department' => $department,
            'primaryManager' => $department
                ? $this->assignmentService->getPrimaryManager($department->id)
                : null,
            'eligibleCandidates' => $department
                ? $this->assignmentService->getEligibleActingCandidates($department->id)
                : collect(),
        ]);
    }

    public function store(
        StoreDepartmentManagerActingAssignmentRequest $request
    ): RedirectResponse {
        $assignment = $this->assignmentService->createActingAssignment(
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('department-manager-assignments.index', [
                'department_id' => $assignment->department_id,
            ])
            ->with('success', $this->systemMessageText('MANAGER_ACTING_ASSIGNMENT_CREATED'));
    }

    public function history(
        Request $request,
        DepartmentManagerAssignment $assignment
    ): View {
        $this->authorizeSystemAdministrator(
            $request,
            'department-manager-assignments.view'
        );

        return view('department-manager-assignments.history', [
            'assignment' => $assignment->load([
                'department',
                'user',
                'previousPrimary',
                'status',
            ]),
            'history' => $this->assignmentService->getHistory($assignment->id),
        ]);
    }

    public function notification(
        Request $request,
        DepartmentManagerAssignment $assignment
    ): View {
        $user = $request->user();
        $isSystemAdministrator = $user
            && $user->hasSelectedRole('System Administrator')
            && $user->hasPermission('department-manager-assignments.view');
        $isRelevantManager = $user
            && (
                (int) $assignment->user_id === (int) $user->id
                || (int) $assignment->previous_primary_user_id === (int) $user->id
            );

        abort_unless(
            $isSystemAdministrator || $isRelevantManager,
            403
        );

        return view('department-manager-assignments.history', [
            'assignment' => $assignment->load([
                'department',
                'user',
                'previousPrimary',
                'status',
            ]),
            'history' => $this->assignmentService->getHistory($assignment->id),
        ]);
    }

    public function revoke(
        RevokeDepartmentManagerActingAssignmentRequest $request,
        DepartmentManagerAssignment $assignment
    ): RedirectResponse {
        $this->assignmentService->revokeActingAssignment(
            $assignment,
            $request->validated('reason'),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('department-manager-assignments.index', [
                'department_id' => $assignment->department_id,
            ])
            ->with('success', $this->systemMessageText('MANAGER_ACTING_ASSIGNMENT_REVOKED'));
    }

    private function authorizeSystemAdministrator(
        Request $request,
        string $permission
    ): void {
        $user = $request->user();

        abort_unless(
            $user
                && $user->hasSelectedRole('System Administrator')
                && $user->hasPermission($permission),
            403
        );
    }
}
