<?php

namespace App\Services;

use App\Models\RequestFormSchemaVersion;
use App\Models\RequestType;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleSet;
use App\Models\WorkflowVersion;
use Illuminate\Support\Facades\Schema;

class WorkflowReleaseResolver
{
    public function isReadyForNewSubmissions(RequestType $requestType): bool
    {
        if (! $requestType->is_active) {
            return false;
        }

        $version = $this->publishedWorkflowVersionFor($requestType);

        return $version !== null && $this->hasUsableApprovalRoutes($version);
    }

    public function publishedWorkflowVersionFor(RequestType $requestType): ?WorkflowVersion
    {
        if (! $this->hasCompleteFormSchemaPinConfiguration()) {
            return null;
        }

        $relations = [
            'defaultWorkflowVersion.status.category',
            'defaultWorkflowVersion.workflow.status.category',
            'defaultWorkflowVersion.requestFormSchemaVersion.schema',
            'defaultWorkflowVersion.requestFormSchemaVersion.fields.options',
        ];

        $ruleSet = WorkflowRuleSet::query()
            ->where('request_type_id', $requestType->id)
            ->where('is_active', true)
            ->with($relations)
            ->first();

        $version = $ruleSet?->defaultWorkflowVersion;
        if (
            ! $version
            || $version->status?->value_code !== 'PUBLISHED'
            || $version->status?->category?->category_code !== 'WORKFLOW_VERSION_STATUS'
            || (int) $version->workflow?->request_type_id !== (int) $requestType->id
            || $version->workflow?->status?->value_code !== 'ACTIVE'
            || $version->workflow?->status?->category?->category_code !== 'WORKFLOW_STATUS'
        ) {
            return null;
        }

        $schemaVersion = $version->requestFormSchemaVersion;
        if (
            ! $schemaVersion
            || $schemaVersion->status !== RequestFormSchemaVersion::STATUS_PUBLISHED
            || ! $schemaVersion->published_at
            || $schemaVersion->published_at->isFuture()
            || (int) $schemaVersion->schema?->request_type_id !== (int) $requestType->id
            || ! app(RequestFormSchemaSubmissionValidator::class)->isUsable($schemaVersion)
        ) {
            return null;
        }

        return $version;
    }

    public function publishedFormSchemaVersionFor(
        RequestType $requestType
    ): ?RequestFormSchemaVersion {
        $version = $this->publishedWorkflowVersionFor($requestType);

        return $version?->requestFormSchemaVersion;
    }

    private function hasUsableApprovalRoutes(WorkflowVersion $version): bool
    {
        if (! Schema::hasTable('approval_routes')) {
            return $version->steps()->exists();
        }

        if (
            ! Schema::hasColumn('workflow_steps', 'approval_route_id')
            || ! Schema::hasColumn('workflow_steps', 'route_step_order')
            || ! Schema::hasTable('workflow_rules')
            || ! Schema::hasColumn('workflow_rules', 'target_approval_route_id')
        ) {
            return false;
        }

        $routes = $version->approvalRoutes()->get();
        $activeRoutes = $routes->where('is_active', true);
        $defaultRoutes = $routes->where('is_default', true);

        if (
            $activeRoutes->isEmpty()
            || $defaultRoutes->count() !== 1
            || ! $defaultRoutes->first()->is_active
        ) {
            return false;
        }

        foreach ($activeRoutes as $route) {
            $steps = $version->steps()
                ->where('approval_route_id', $route->id)
                ->orderBy('route_step_order')
                ->get(['id', 'route_step_order']);

            if ($steps->isEmpty()) {
                return false;
            }

            foreach ($steps->values() as $index => $step) {
                if ((int) $step->route_step_order !== $index + 1) {
                    return false;
                }
            }
        }

        $activeRouteIds = $activeRoutes->pluck('id')->all();

        return ! WorkflowRule::query()
            ->where('workflow_version_id', $version->id)
            ->where('is_active', true)
            ->where(function ($query) use ($activeRouteIds): void {
                $query->whereNull('target_approval_route_id')
                    ->orWhereNotIn('target_approval_route_id', $activeRouteIds);
            })
            ->exists();
    }

    private function hasCompleteFormSchemaPinConfiguration(): bool
    {
        foreach ([
            'request_form_schemas',
            'request_form_schema_versions',
            'request_form_fields',
            'request_form_field_options',
        ] as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return Schema::hasColumn(
            'workflow_versions',
            'request_form_schema_version_id'
        );
    }
}
