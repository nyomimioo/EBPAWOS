<?php

namespace App\Services;

use App\Models\ApprovalRoute;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApprovalRouteService
{
    public function getRoutes(WorkflowVersion $version): Collection
    {
        return $version->approvalRoutes()
            ->withCount(['steps', 'targetRules'])
            ->get();
    }

    public function createRoute(
        WorkflowVersion $version,
        string $routeName,
        User $actor,
        ?string $ipAddress = null
    ): ApprovalRoute {
        return DB::transaction(function () use ($version, $routeName, $actor, $ipAddress): ApprovalRoute {
            $version = $this->lockDraftVersion($version);
            $baseKey = Str::limit(Str::slug($routeName, '-'), 80, '');
            $baseKey = $baseKey !== '' ? $baseKey : 'route';
            $routeKey = $baseKey;
            $suffix = 2;
            while ($version->approvalRoutes()->where('route_key', $routeKey)->exists()) {
                $routeKey = Str::limit($baseKey, 75, '').'-'.$suffix++;
            }

            $route = $version->approvalRoutes()->create([
                'route_key' => $routeKey,
                'route_name' => trim($routeName),
                'is_default' => ! $version->approvalRoutes()->exists(),
                'is_active' => true,
            ]);

            $this->audit($actor, 'WORKFLOW_APPROVAL_ROUTE_CREATED', $route, $ipAddress);

            return $route;
        });
    }

    public function setDefault(
        WorkflowVersion $version,
        ApprovalRoute $route,
        User $actor,
        ?string $ipAddress = null
    ): void {
        DB::transaction(function () use ($version, $route, $actor, $ipAddress): void {
            $version = $this->lockDraftVersion($version);
            $route = ApprovalRoute::query()
                ->where('workflow_version_id', $version->id)
                ->lockForUpdate()
                ->findOrFail($route->id);
            if (! $route->is_active) {
                throw ValidationException::withMessages([
                    'approval_route' => 'An inactive route cannot be the default.',
                ]);
            }

            $version->approvalRoutes()->lockForUpdate()->get()
                ->each(fn (ApprovalRoute $item) => $item->update(['is_default' => false]));
            $route->update(['is_default' => true]);
            $this->audit($actor, 'WORKFLOW_APPROVAL_ROUTE_DEFAULTED', $route, $ipAddress);
        });
    }

    public function deleteRoute(
        WorkflowVersion $version,
        ApprovalRoute $route,
        User $actor,
        ?string $ipAddress = null
    ): void {
        DB::transaction(function () use ($version, $route, $actor, $ipAddress): void {
            $version = $this->lockDraftVersion($version);
            $route = ApprovalRoute::query()
                ->where('workflow_version_id', $version->id)
                ->withCount(['steps', 'targetRules', 'instances'])
                ->lockForUpdate()
                ->findOrFail($route->id);

            if ($route->is_default) {
                throw ValidationException::withMessages([
                    'approval_route' => 'Choose another default route before deleting this route.',
                ]);
            }
            if ($route->steps_count || $route->target_rules_count || $route->instances_count) {
                throw ValidationException::withMessages([
                    'approval_route' => 'A route referenced by steps, rules, or workflow activity cannot be deleted.',
                ]);
            }

            $routeName = $route->route_name;
            $routeId = $route->id;
            $route->delete();

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'WORKFLOW_APPROVAL_ROUTE_DELETED',
                'module' => 'WORKFLOW',
                'description' => "Deleted Approval Route: {$routeName}",
                'target_type' => ApprovalRoute::class,
                'target_id' => $routeId,
                'ip_address' => $ipAddress,
            ]);
        });
    }

    private function lockDraftVersion(WorkflowVersion $version): WorkflowVersion
    {
        $version = WorkflowVersion::query()
            ->with('status')
            ->lockForUpdate()
            ->findOrFail($version->id);
        if ($version->status?->value_code !== 'DRAFT') {
            throw ValidationException::withMessages([
                'approval_route' => 'Only Draft Workflow Versions can be modified.',
            ]);
        }

        return $version;
    }

    private function audit(
        User $actor,
        string $action,
        ApprovalRoute $route,
        ?string $ipAddress
    ): void {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'WORKFLOW',
            'description' => "{$action}: {$route->route_name}",
            'target_type' => ApprovalRoute::class,
            'target_id' => $route->id,
            'ip_address' => $ipAddress,
        ]);
    }
}
