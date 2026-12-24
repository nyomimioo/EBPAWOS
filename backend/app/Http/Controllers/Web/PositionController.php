<?php

namespace App\Http\Controllers\Web;

use App\Contracts\PositionServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeactivatePositionRequest;
use App\Http\Requests\ReactivatePositionRequest;
use App\Http\Requests\StorePositionRequest;
use App\Http\Requests\UpdatePositionRequest;
use App\Models\Department;
use App\Models\Position;
use App\Models\Role;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PositionController extends Controller
{
    public function __construct(
        private PositionServiceInterface $positionService
    ) {}

    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->toString();
        $departmentId = $request->filled('department_id')
            ? (int) $request->input('department_id')
            : null;

        $isActive = $request->input('status') === 'active'
            ? true
            : ($request->input('status') === 'inactive' ? false : null);

        return view('positions.index', [
            'positions' => $this->positionService->paginatePositions(
                $search,
                $departmentId,
                $isActive,
                10
            ),
            'search' => $search,
            'departmentId' => $departmentId,
            'status' => $request->input('status', ''),
            'departments' => Department::query()
                ->orderBy('department_name')
                ->get(),
        ]);
    }

    public function byDepartment(int $department): JsonResponse
    {
        $eligibleDepartment = Department::query()
            ->whereKey($department)
            ->where('is_active', true)
            ->whereNull('merged_into_department_id')
            ->exists();

        abort_unless($eligibleDepartment, 404);

        $positions = $this->positionService->getPositions(
            '',
            $department,
            true
        );
        $positions = $positions->filter(fn (Position $position): bool => $position->roles
            ->contains(fn (Role $role): bool => $role->is_active
                && $role->role_name !== 'System Administrator'));

        return response()->json(
            $positions->map(fn (Position $position) => [
                'id' => $position->id,
                'name' => $position->position_name,
                'roles' => $position->roles
                    ->filter(fn (Role $role): bool => $role->is_active
                        && $role->role_name !== 'System Administrator')
                    ->pluck('role_name')
                    ->values(),
            ])->values()
        );
    }

    public function create(): View
    {
        return view('positions.create', [
            'departments' => Department::query()
                ->where('is_active', true)
                ->orderBy('department_name')
                ->get(),
            'roles' => $this->availableRoles(),
        ]);
    }

    public function store(StorePositionRequest $request): RedirectResponse
    {
        $this->positionService->createPosition(
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('positions.index')
            ->with('success', $this->systemMessageText('POSITION_CREATED'));
    }

    public function edit(Position $position): View
    {
        return view('positions.edit', [
            'position' => $position->load(['department', 'roles']),
            'departments' => Department::query()
                ->where('is_active', true)
                ->orderBy('department_name')
                ->get(),
            'roles' => $this->availableRoles(),
        ]);
    }

    public function update(
        UpdatePositionRequest $request,
        Position $position
    ): RedirectResponse {
        $this->positionService->updatePosition(
            $position,
            $request->validated(),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('positions.index')
            ->with('success', $this->systemMessageText('POSITION_UPDATED'));
    }

    public function deactivate(
        DeactivatePositionRequest $request,
        Position $position
    ): RedirectResponse {
        $this->positionService->deactivatePosition(
            $position,
            $request->validated('reason'),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('positions.index')
            ->with('success', $this->systemMessageText('POSITION_DEACTIVATED'));
    }

    public function reactivate(
        ReactivatePositionRequest $request,
        Position $position
    ): RedirectResponse {
        $this->positionService->reactivatePosition(
            $position,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('positions.index')
            ->with('success', $this->systemMessageText('POSITION_REACTIVATED'));
    }

    private function availableRoles()
    {
        return Role::query()
            ->where('role_name', '!=', 'System Administrator')
            ->orderBy('role_name')
            ->get();
    }
}
