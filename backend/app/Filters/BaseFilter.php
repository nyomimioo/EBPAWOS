<?php

namespace App\Filters;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

abstract class BaseFilter
{
    protected function searchColumns(): array
    {
        return [];
    }

    protected function searchRelations(): array
    {
        return [];
    }

    protected function exactFilters(): array
    {
        return [];
    }

    protected function customFilters(): array
    {
        return [];
    }

    protected function dateColumn(): ?string
    {
        return null;
    }

    abstract protected function sortableColumns(): array;

    abstract protected function defaultSort(): string;

    protected function defaultDirection(): string
    {
        return 'asc';
    }

    protected function supportsSearch(): bool
    {
        return true;
    }

    protected function supportsSorting(): bool
    {
        return true;
    }

    protected function supportsPagination(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [];

        if ($this->supportsSearch()) {
            $rules['search'] = ['nullable', 'string', 'max:255'];
        }

        if ($this->supportsSorting()) {
            $rules['sort_by'] = [
                'nullable',
                'string',
                Rule::in(array_keys($this->sortableColumns())),
            ];
            $rules['sort_direction'] = ['nullable', Rule::in(['asc', 'desc'])];
        }

        if ($this->supportsPagination()) {
            $rules['per_page'] = ['nullable', 'integer', Rule::in([10, 15, 25, 50, 100])];
        }

        if ($this->dateColumn() !== null) {
            $rules['date_from'] = ['nullable', 'date_format:Y-m-d'];
            $rules['date_to'] = ['nullable', 'date_format:Y-m-d'];
        }

        return $rules;
    }

    public function filter(Builder $query, array $filters): Builder
    {
        $search = is_string($filters['search'] ?? null)
            ? trim($filters['search'])
            : '';
        if ($search !== '' && ($this->searchColumns() !== [] || $this->searchRelations() !== [])) {
            $query->where(function (Builder $searchQuery) use ($search): void {
                $pattern = '%'.$search.'%';

                foreach ($this->searchColumns() as $column) {
                    $searchQuery->orWhere($column, 'like', $pattern);
                }

                foreach ($this->searchRelations() as $relation => $columns) {
                    $searchQuery->orWhereHas($relation, function (Builder $relatedQuery) use (
                        $columns,
                        $pattern
                    ): void {
                        $relatedQuery->where(function (Builder $columnQuery) use (
                            $columns,
                            $pattern
                        ): void {
                            foreach ($columns as $column) {
                                $columnQuery->orWhere($column, 'like', $pattern);
                            }
                        });
                    });
                }
            });
        }

        foreach ($this->exactFilters() as $filter => $column) {
            if (isset($filters[$filter]) && $filters[$filter] !== '') {
                $query->where($column, $filters[$filter]);
            }
        }

        foreach ($this->customFilters() as $filter => $callback) {
            if (isset($filters[$filter]) && $filters[$filter] !== '') {
                $callback($query, $filters[$filter]);
            }
        }

        $dateColumn = $this->dateColumn();
        if ($dateColumn !== null) {
            if (! empty($filters['date_from'])) {
                $query->whereDate($dateColumn, '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $query->whereDate($dateColumn, '<=', $filters['date_to']);
            }
        }

        return $query;
    }

    public function sort(Builder $query, array $filters): Builder
    {
        $sorts = $this->sortableColumns();
        $key = is_string($filters['sort_by'] ?? null)
            ? $filters['sort_by']
            : $this->defaultSort();
        $column = $sorts[$key] ?? $sorts[$this->defaultSort()];
        $direction = is_string($filters['sort_direction'] ?? null)
            ? strtolower($filters['sort_direction'])
            : $this->defaultDirection();

        if (! in_array($direction, ['asc', 'desc'], true)) {
            $direction = $this->defaultDirection();
        }

        $query->orderBy($column, $direction);

        if ($key !== 'id' && ! str_ends_with($column, '.id')) {
            $query->orderBy('id', $direction);
        }

        return $query;
    }

    public function paginate(Builder $query, array $filters, int $defaultPerPage = 15): LengthAwarePaginator
    {
        $perPage = filter_var(
            $filters['per_page'] ?? $defaultPerPage,
            FILTER_VALIDATE_INT
        );
        if ($perPage === false) {
            $perPage = $defaultPerPage;
        }
        if (! in_array($perPage, [10, 15, 25, 50, 100], true)) {
            $perPage = $defaultPerPage;
        }

        return $this->sort($this->filter($query, $filters), $filters)
            ->paginate($perPage)
            ->appends($filters);
    }

    public function sortableKeys(): array
    {
        return array_keys($this->sortableColumns());
    }
}
