<?php

namespace App\Http\Controllers\Web;

use App\Contracts\OfficerActingAssignmentServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\RevokeOfficerActingAssignmentRequest;
use App\Http\Requests\StoreOfficerActingAssignmentRequest;
use App\Models\Department;
use App\Models\DepartmentManagerAssignment;
use App\Models\OfficerActingAssignment;
use App\Models\OfficerResponsibility;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OfficerActingAssignmentController extends Controller
{
    public function __construct(
        private readonly OfficerActingAssignmentServiceInterface $assignmentService
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeManager($request, 'officer-acting-assignments.view');
        $departmentIds = $this->authorizedDepartmentIds($request->user());
        $departmentId = $request->filled('department_id')
            ? (int) $request->integer('department_id')
            : null;
        if ($departmentId !== null && ! $departmentIds->contains($departmentId)) {
            abort(403);
        }
        $assignments = $departmentId !== null
            ? $this->assignmentService->getAssignments($departmentId)
            : $departmentIds
                ->flatMap(fn (int $authorizedDepartmentId): \Illuminate\Support\Collection =>
                    $this->assignmentService->getAssignments($authorizedDepartmentId)
                );

        return view('officer-acting-assignments.index', [
            'departments' => Department::query()->whereKey($departmentIds)->where('is_active', true)->orderBy('department_name')->get(),
            'departmentId' => $departmentId,
            'assignments' => $assignments,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeManager($request, 'officer-acting-assignments.create');
        $departmentIds = $this->authorizedDepartmentIds($request->user());
        $departments = Department::query()->whereKey($departmentIds)->where('is_active', true)->orderBy('department_name')->get();
        $departmentId = $request->filled('department_id') ? (int) $request->integer('department_id') : null;
        $department = $departmentId !== null
            ? $departments->firstWhere('id', $departmentId)
            : null;
        if ($departmentId !== null && ! $department) {
            abort(403);
        }

        $officerRoles = Role::query()->where('is_active', true)
            ->whereIn('role_name', ['HR Officer', 'Finance Officer', 'IT Officer'])
            ->orderBy('role_name')
            ->get();
        $officerRoleId = $request->filled('officer_role_id') ? (int) $request->integer('officer_role_id') : null;
        $candidates = $department && $officerRoleId
            ? $this->assignmentService->getEligibleCandidates($department->id, $officerRoleId)
            : collect();
        $responsibility = $department && $officerRoleId
            ? OfficerResponsibility::query()
                ->where('department_id', $department->id)
                ->where('officer_role_id', $officerRoleId)
                ->with('primaryOfficer')
                ->first()
            : null;

        return view('officer-acting-assignments.create', [
            'departments' => $departments,
            'department' => $department,
            'officerRoles' => $officerRoles,
            'officerRoleId' => $officerRoleId,
            'eligibleCandidates' => $candidates,
            'responsibility' => $responsibility,
        ]);
    }

    public function responsibilities(Request $request): View
    {
        $this->authorizeManager($request, 'officer-acting-assignments.manage');
        $departmentIds = $this->authorizedDepartmentIds($request->user());
        $departmentId = $request->filled('department_id')
            ? (int) $request->integer('department_id')
            : ($departmentIds->count() === 1 ? (int) $departmentIds->first() : null);
        $departments = Department::query()
            ->whereKey($departmentIds)
            ->where('is_active', true)
            ->orderBy('department_name')
            ->get();
        $department = $departmentId !== null ? $departments->firstWhere('id', $departmentId) : null;
        if ($departmentId !== null && ! $department) {
            abort(403);
        }

        $roles = Role::query()->where('is_active', true)
            ->whereIn('role_name', ['HR Officer', 'Finance Officer', 'IT Officer'])
            ->orderBy('role_name')
            ->get();
        $responsibilities = $department
            ? $this->assignmentService->getResponsibilities($department->id)->keyBy('officer_role_id')
            : collect();
        $candidates = $department
            ? $roles->mapWithKeys(fn (Role $role): array => [
                $role->id => $this->assignmentService
                    ->getResponsibilityCandidates($department->id, $role->id),
            ])
            : collect();

        return view('officer-acting-assignments.responsibilities', compact(
            'departments',
            'department',
            'departmentId',
            'roles',
            'responsibilities',
            'candidates'
        ));
    }

    public function saveResponsibilities(Request $request): RedirectResponse
    {
        $this->authorizeManager($request, 'officer-acting-assignments.manage');
        $validated = $request->validate([
            'department_id' => ['required', 'integer'],
            'responsibilities' => ['required', 'array'],
            'responsibilities.*.officer_role_id' => ['required', 'integer'],
            'responsibilities.*.primary_officer_id' => ['required', 'integer'],
            'responsibilities.*.backup_officer_ids' => ['nullable', 'array'],
            'responsibilities.*.backup_officer_ids.*' => ['integer'],
        ]);
        $departmentId = (int) $validated['department_id'];
        $this->ensureDepartmentAuthorized($request->user(), $departmentId);

        DB::transaction(function () use ($validated, $departmentId, $request): void {
            foreach ($validated['responsibilities'] as $row) {
                $this->assignmentService->saveResponsibility([
                    'department_id' => $departmentId,
                    ...$row,
                ], $request->user(), $request->ip());
            }
        });

        return redirect()
            ->route('officer-acting-assignments.responsibilities', ['department_id' => $departmentId])
            ->with('success', $this->systemMessageText('OFFICER_RESPONSIBILITIES_SAVED'));
    }

    public function store(StoreOfficerActingAssignmentRequest $request): RedirectResponse
    {
        $assignment = $this->assignmentService->createAssignment(
            $request->validated(),
            $request->user(),
            $request->ip()
        );
        return redirect()
            ->route('officer-acting-assignments.index', ['department_id' => $assignment->department_id])
            ->with('success', $this->systemMessageText('OFFICER_ACTING_ASSIGNMENT_CREATED'));
    }

    public function history(Request $request, OfficerActingAssignment $assignment): View
    {
        $this->authorizeManager($request, 'officer-acting-assignments.history');
        $this->ensureDepartmentAuthorized($request->user(), (int) $assignment->department_id);
        return view('officer-acting-assignments.history', [
            'assignment' => $assignment->load(['department', 'officerRole', 'originalOfficer', 'actingOfficer', 'status', 'assignedBy', 'revokedBy']),
            'history' => $this->assignmentService->getHistory($assignment->id),
        ]);
    }

    public function notification(Request $request, OfficerActingAssignment $assignment): View
    {
        $user = $request->user();
        abort_unless(
            $user
                && ((int) $assignment->acting_officer_id === (int) $user->id
                    || (int) $assignment->original_officer_id === (int) $user->id
                    || ($user->hasSelectedRole('Department Manager')
                        && $this->authorizedDepartmentIds($user)->contains((int) $assignment->department_id))),
            403
        );
        return view('officer-acting-assignments.history', [
            'assignment' => $assignment->load(['department', 'officerRole', 'originalOfficer', 'actingOfficer', 'status', 'assignedBy', 'revokedBy']),
            'history' => $this->assignmentService->getHistory($assignment->id),
        ]);
    }

    public function revoke(RevokeOfficerActingAssignmentRequest $request, OfficerActingAssignment $assignment): RedirectResponse
    {
        $assignment = $this->assignmentService->revokeAssignment(
            $assignment,
            $request->validated('reason'),
            $request->user(),
            $request->ip()
        );
        return redirect()
            ->route('officer-acting-assignments.index', ['department_id' => $assignment->department_id])
            ->with('success', $this->systemMessageText('OFFICER_ACTING_ASSIGNMENT_REVOKED'));
    }

    private function authorizeManager(Request $request, string $permission): void
    {
        abort_unless(
            $request->user()
                && $request->user()->hasSelectedRole('Department Manager')
                && $request->user()->hasPermission($permission),
            403
        );
    }

    private function authorizedDepartmentIds($user): \Illuminate\Support\Collection
    {
        $activeStatusIds = \App\Models\LookupValue::query()
            ->where('value_code', 'ACTIVE')
            ->where('is_active', true)
            ->whereHas('category', fn ($category) => $category
                ->where('category_code', 'MANAGER_ASSIGNMENT_STATUS')
                ->where('is_active', true))
            ->pluck('id');
        $now = Carbon::now();
        return DepartmentManagerAssignment::query()
            ->where('user_id', $user->id)
            ->whereIn('status_id', $activeStatusIds)
            ->whereIn('assignment_type', ['PRIMARY', 'ACTING'])
            ->where(fn ($query) => $query->whereNull('effective_start_at')->orWhere('effective_start_at', '<=', $now))
            ->where(fn ($query) => $query->whereNull('effective_end_at')->orWhere('effective_end_at', '>', $now))
            ->pluck('department_id')
            ->unique();
    }

    private function ensureDepartmentAuthorized($user, int $departmentId): void
    {
        abort_unless($this->authorizedDepartmentIds($user)->contains($departmentId), 403);
    }
}
