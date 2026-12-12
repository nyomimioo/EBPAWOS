<?php

namespace App\Http\Controllers\Web;

use App\Contracts\DepartmentServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeactivateDepartmentRequest;
use App\Http\Requests\MergeDepartmentRequest;
use App\Http\Requests\ReactivateDepartmentRequest;
use App\Http\Requests\StoreDepartmentRequest;
use App\Http\Requests\UpdateDepartmentRequest;
use App\Models\Department;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    public function __construct(
        private DepartmentServiceInterface $departmentService
    ) {}

    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->toString();

        return view('departments.index', [
            'departments' => $this->departmentService->getDepartments($search),
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('departments.create');
    }

    public function store(StoreDepartmentRequest $request): RedirectResponse
    {
        $this->departmentService->createDepartment($request->validated());

        return redirect()
            ->route('departments.index')
            ->with('success', 'Department created successfully.');
    }

    public function edit(Department $department): View
    {
        return view('departments.edit', compact('department'));
    }

    public function update(
        UpdateDepartmentRequest $request,
        Department $department
    ): RedirectResponse {
        $this->departmentService->updateDepartment(
            $department,
            $request->validated()
        );

        return redirect()
            ->route('departments.index')
            ->with('success', 'Department updated successfully.');
    }

    public function deactivate(
        DeactivateDepartmentRequest $request,
        Department $department
    ): RedirectResponse {
        $this->departmentService->deactivateDepartment(
            $department,
            $request->validated('reason'),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('departments.index')
            ->with('success', 'Department deactivated successfully.');
    }

    public function merge(
        MergeDepartmentRequest $request,
        Department $department
    ): RedirectResponse {
        $destination = Department::query()
            ->findOrFail($request->validated('destination_department_id'));

        $this->departmentService->mergeDepartments(
            $department,
            $destination,
            $request->validated('reason'),
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('departments.index')
            ->with('success', 'Departments merged successfully.');
    }

    public function reactivate(
        ReactivateDepartmentRequest $request,
        Department $department
    ): RedirectResponse {
        $this->departmentService->reactivateDepartment(
            $department,
            $request->user(),
            $request->ip()
        );

        return redirect()
            ->route('departments.index')
            ->with('success', 'Department reactivated successfully.');
    }
}