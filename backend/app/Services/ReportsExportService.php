<?php

namespace App\Services;

use App\Contracts\ReportsExportServiceInterface;
use App\Contracts\ReportsServiceInterface;
use App\Models\Role;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportsExportService implements ReportsExportServiceInterface
{
    public function __construct(
        private ReportsServiceInterface $reportsService
    ) {
    }

    public function export(
        User $user,
        Role $selectedRole,
        array $filters,
        string $format
    ): mixed {
        $reportData = $this->reportsService->getReportData(
            $user,
            $selectedRole,
            $filters
        );

        $filename = 'ebpawos-report-' . now()->format('Ymd-His');

        return match ($format) {
            'xlsx' => $this->exportExcel($reportData, $filters, $filename),
            'pdf' => $this->exportPdf($reportData, $filters, $filename),
            'csv' => $this->exportCsv($reportData, $filters, $filename),
            default => abort(404),
        };
    }

    private function exportExcel(
        array $reportData,
        array $filters,
        string $filename
    ) {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setTitle('Reports');

        $rows = $this->buildReportRows($reportData, $filters);

        $sheet->fromArray($rows, null, 'A1');

        $lastColumn = $sheet->getHighestColumn();

        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->getStyle('A1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '142D4E'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
            ],
        ]);

        $sheet->getStyle('A2:B2')->getFont()->setItalic(true);

        foreach (range('A', $lastColumn) as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(
            function () use ($writer, $spreadsheet) {
                $writer->save('php://output');
                $spreadsheet->disconnectWorksheets();
            },
            $filename . '.xlsx',
            [
                'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        );
    }

    private function exportCsv(
        array $reportData,
        array $filters,
        string $filename
    ) {
        $rows = $this->buildReportRows($reportData, $filters);

        return response()->streamDownload(
            function () use ($rows) {
                $handle = fopen('php://output', 'w');

                // UTF-8 BOM for spreadsheet compatibility.
                fwrite($handle, "\xEF\xBB\xBF");

                foreach ($rows as $row) {
                    fputcsv($handle, $row);
                }

                fclose($handle);
            },
            $filename . '.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    private function exportPdf(
        array $reportData,
        array $filters,
        string $filename
    ) {
        return Pdf::loadView('reports.exports.pdf', [
            'reportData' => $reportData,
            'filters' => $filters,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'portrait')
            ->download($filename . '.pdf');
    }

    private function buildReportRows(
        array $reportData,
        array $filters
    ): array {
        $rows = [
            ['EBPAWOS REPORT'],
            ['Generated At', now()->format('Y-m-d H:i:s')],
            ['Date From', $filters['date_from'] ?? 'All'],
            ['Date To', $filters['date_to'] ?? 'All'],
            [],
        ];

        if ($reportData['show_request_reports']) {
            $rows[] = ['REQUEST SUMMARY'];
            $rows[] = ['Metric', 'Total'];
            $rows[] = [
                'Total Requests',
                $reportData['request_summary']['total'] ?? 0,
            ];
            $rows[] = [
                'Pending Requests',
                $reportData['request_summary']['pending'] ?? 0,
            ];
            $rows[] = [];

            $this->appendBreakdown(
                $rows,
                'REQUEST STATUS BREAKDOWN',
                $reportData['status_breakdown'] ?? []
            );

            $this->appendBreakdown(
                $rows,
                'REQUEST TYPE BREAKDOWN',
                $reportData['type_breakdown'] ?? []
            );

            $this->appendBreakdown(
                $rows,
                'MONTHLY REQUEST TREND',
                $reportData['monthly_trend'] ?? [],
                'period'
            );

            $this->appendBreakdown(
                $rows,
                'APPROVAL ACTIVITY',
                $reportData['approval_activity'] ?? []
            );
        }

        if ($reportData['show_onboarding_reports']) {
            $rows[] = ['EMPLOYEE ONBOARDING SUMMARY'];
            $rows[] = ['Metric', 'Total'];

            foreach ($reportData['onboarding'] as $label => $total) {
                $rows[] = [
                    Str::headline($label),
                    $total,
                ];
            }
        }

        return $rows;
    }

    private function appendBreakdown(
        array &$rows,
        string $heading,
        iterable $items,
        string $labelKey = 'label'
    ): void {
        $rows[] = [$heading];
        $rows[] = ['Category', 'Total'];

        foreach ($items as $item) {
            $rows[] = [
                $item[$labelKey] ?? 'Unknown',
                $item['total'] ?? 0,
            ];
        }

        if (empty($items)) {
            $rows[] = ['No data available', 0];
        }

        $rows[] = [];
    }
}