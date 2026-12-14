<?php

namespace App\Http\Controllers\Web;

use App\Contracts\AuditLogServiceInterface;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function __construct(
        private AuditLogServiceInterface $auditLogService
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'module' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:date_from',
            ],
        ]);

        $filters = array_merge([
            'search' => '',
            'module' => '',
            'action' => '',
            'date_from' => '',
            'date_to' => '',
        ], $filters);

        return view('audit-logs.index', [
            'auditLogs' => $this->auditLogService->getAuditLogs($filters),
            'modules' => $this->auditLogService->getModules(),
            'actions' => $this->auditLogService->getActions($filters['module'] ?: null),
            'filters' => $filters,
        ]);
    }
}