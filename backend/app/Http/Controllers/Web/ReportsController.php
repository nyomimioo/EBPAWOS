<?php

namespace App\Http\Controllers\Web;

use App\Contracts\ReportsExportServiceInterface;
use App\Contracts\ReportsServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\SelectedRoleContext;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

class ReportsController extends Controller
{
    public function __construct(
        private ReportsServiceInterface $reportsService,
        private ReportsExportServiceInterface $reportsExportService,
        private readonly SelectedRoleContext $selectedRoleContext
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $role = $this->selectedRole($request);
        $filterOptions = $this->reportsService->getFilterOptions($user, $role);
        $validated = $this->validatedFilters($request, $filterOptions);

        return view('reports.index', [
            'reportData' => $this->reportsService->getReportData(
                $user,
                $role,
                $validated
            ),
            'filterOptions' => $filterOptions,
            'filters' => $validated,
        ]);
    }

    public function export(Request $request, string $format): mixed
    {
        abort_unless(
            in_array($format, ['xlsx', 'pdf', 'csv'], true),
            404
        );

        $role = $this->selectedRole($request);
        $filterOptions = $this->reportsService->getFilterOptions(
            $request->user(),
            $role
        );
        $validated = $this->validatedFilters($request, $filterOptions);

        return $this->reportsExportService->export(
            $request->user(),
            $role,
            $validated,
            $format
        );
    }

    private function validatedFilters(
        Request $request,
        array $filterOptions
    ): array
    {
        $departmentIds = $filterOptions['departments']->pluck('id')->all();
        $requestTypeIds = $filterOptions['request_types']->pluck('id')->all();
        $statusIds = $filterOptions['statuses']->pluck('id')->all();

        return $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'department_id' => ['nullable', 'integer', Rule::in($departmentIds)],
            'request_type_id' => ['nullable', 'integer', Rule::in($requestTypeIds)],
            'status_id' => ['nullable', 'integer', Rule::in($statusIds)],
        ]);
    }

    private function selectedRole(Request $request): Role
    {
        $role = $this->selectedRoleContext->currentRole(
            $request->user(),
            $request
        );

        abort_unless($role instanceof Role, 403);

        return $role;
    }
}