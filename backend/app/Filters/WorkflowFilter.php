<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;

class WorkflowFilter extends BaseFilter
{
    public function filter(Builder $query, array $filters): Builder
    {
        $versionNumber = $filters['version_number'] ?? null;
        $publicationStatusId = $filters['publication_status_id'] ?? null;
        unset($filters['version_number'], $filters['publication_status_id']);

        $query = parent::filter($query, $filters);

        if ($versionNumber !== null || $publicationStatusId !== null) {
            $query->whereHas('versions', function (Builder $versionQuery) use (
                $versionNumber,
                $publicationStatusId
            ): void {
                if ($versionNumber !== null && $versionNumber !== '') {
                    $versionQuery->where('version_number', $versionNumber);
                }
                if ($publicationStatusId !== null && $publicationStatusId !== '') {
                    $versionQuery->where('status_id', $publicationStatusId);
                }
            });
        }

        return $query;
    }

    protected function searchColumns(): array
    {
        return ['workflows.workflow_name', 'workflows.description'];
    }

    protected function searchRelations(): array
    {
        return [
            'requestType' => ['request_types.type_name'],
            'versions' => ['workflow_versions.version_number'],
        ];
    }

    protected function exactFilters(): array
    {
        return [
            'status_id' => 'workflows.status_id',
            'request_type_id' => 'workflows.request_type_id',
        ];
    }

    protected function dateColumn(): ?string
    {
        return 'workflows.created_at';
    }

    protected function sortableColumns(): array
    {
        return [
            'workflow_name' => 'workflows.workflow_name',
            'created_at' => 'workflows.created_at',
            'status_id' => 'workflows.status_id',
        ];
    }

    protected function defaultSort(): string
    {
        return 'workflow_name';
    }
}
