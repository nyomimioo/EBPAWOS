<?php

namespace App\Http\Controllers\Web;

use App\Contracts\AuditLogServiceInterface;
use App\Filters\AuditLogFilter;
use App\Filters\FilterInput;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AuditLogController extends Controller
{
    public function __construct(
        private AuditLogServiceInterface $auditLogService
    ) {}

    public function index(Request $request): View
    {
        $filter = new AuditLogFilter;
        $modules = $this->auditLogService->getModules();
        $requestedModule = $request->query('module');
        $actions = $this->auditLogService->getActions(
            is_string($requestedModule) && $modules->contains($requestedModule)
                ? $requestedModule
                : null
        );
        $actors = $this->auditLogService->getActors();
        $filters = FilterInput::validateQuery($request, $filter, [
            'module' => ['nullable', 'string', Rule::in($modules->all())],
            'action' => ['nullable', 'string', Rule::in($actions->all())],
            'actor_id' => ['nullable', 'integer', Rule::in($actors->modelKeys())],
        ]);
        $filters = array_merge([
            'search' => '',
            'module' => '',
            'action' => '',
            'actor_id' => '',
            'date_from' => '',
            'date_to' => '',
            'sort_by' => 'created_at',
            'sort_direction' => 'desc',
            'per_page' => 15,
        ], $filters);

        return view('audit-logs.index', [
            'auditLogs' => $this->auditLogService->getAuditLogs($filters),
            'modules' => $modules,
            'actions' => $this->auditLogService->getActions($filters['module'] ?: null),
            'actors' => $actors,
            'filters' => $filters,
            'activeFilterLabels' => array_filter([
                $filters['search'] !== '' ? 'Search applied' : null,
                $filters['module'] !== '' ? 'Module: '.$filters['module'] : null,
                $filters['action'] !== '' ? 'Action: '.$filters['action'] : null,
                $filters['actor_id'] !== ''
                    ? 'Actor: '.($actors->firstWhere('id', (int) $filters['actor_id'])?->name ?? '')
                    : null,
                $filters['date_from'] !== '' ? 'From: '.$filters['date_from'] : null,
                $filters['date_to'] !== '' ? 'To: '.$filters['date_to'] : null,
                $filters['sort_by'] !== 'created_at'
                    ? 'Sort: '.ucwords(str_replace('_', ' ', $filters['sort_by']))
                    : null,
                $filters['sort_direction'] !== 'desc'
                    ? 'Direction: '.$filters['sort_direction']
                    : null,
                (int) $filters['per_page'] !== 15 ? 'Rows: '.$filters['per_page'] : null,
            ]),
        ]);
    }
}