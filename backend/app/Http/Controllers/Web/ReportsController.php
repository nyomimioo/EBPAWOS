<?php

namespace App\Http\Controllers\Web;

use App\Contracts\ReportsExportServiceInterface;
use App\Contracts\ReportsServiceInterface;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportsController extends Controller
{
    public function __construct(
        private ReportsServiceInterface $reportsService,
        private ReportsExportServiceInterface $reportsExportService
    ) {
    }

    public function index(Request $request): View
    {
        $validated = $this->validatedFilters($request);
        $user = $request->user();

        return view('reports.index', [
            'reportData' => $this->reportsService->getReportData($user, $validated),
            'filterOptions' => $this->reportsService->getFilterOptions($user),
            'filters' => $validated,
        ]);
    }

    public function export(Request $request, string $format): mixed
    {
        abort_unless(
            in_array($format, ['xlsx', 'pdf', 'csv'], true),
            404
        );

        $validated = $this->validatedFilters($request);

        return $this->reportsExportService->export(
            $request->user(),
            $validated,
            $format
        );
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'request_type_id' => ['nullable', 'integer', 'exists:request_types,id'],
            'status_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
        ]);
    }
}