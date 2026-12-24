<?php

namespace App\Support\RequestForms;

use App\Models\Department;
use App\Models\Position;
use App\Models\RequestFormField;
use Illuminate\Database\Eloquent\Collection;

final class RequestFormDynamicOptionSource
{
    public const DEPARTMENTS = 'departments';

    public const DEPARTMENT_POSITIONS = 'department_positions';

    public const DEPARTMENT_OPTION_VALUE = 'id';

    public const DEPARTMENT_OPTION_LABEL = 'department_name';

    public const POSITION_OPTION_VALUE = 'id';

    public const POSITION_OPTION_LABEL = 'position_name';

    public const POSITION_PARENT_FIELD = 'requested_department_id';

    public const POSITION_FIELD_KEY = 'requested_position_id';

    public static function configurationFor(string $source): ?array
    {
        return match ($source) {
            self::DEPARTMENTS => [
                'data_source' => self::DEPARTMENTS,
                'option_value' => self::DEPARTMENT_OPTION_VALUE,
                'option_label' => self::DEPARTMENT_OPTION_LABEL,
            ],
            self::DEPARTMENT_POSITIONS => [
                'data_source' => self::DEPARTMENT_POSITIONS,
                'parent_field' => self::POSITION_PARENT_FIELD,
                'option_value' => self::POSITION_OPTION_VALUE,
                'option_label' => self::POSITION_OPTION_LABEL,
            ],
            default => null,
        };
    }

    public static function hasConfiguration(array $configuration): bool
    {
        return array_intersect(
            ['data_source', 'parent_field', 'option_value', 'option_label'],
            array_keys($configuration)
        ) !== [];
    }

    public static function isDepartmentField(RequestFormField $field): bool
    {
        $configuration = $field->validation_config ?? [];

        return $field->source === 'INPUT'
            && $field->field_type === 'select'
            && $configuration === self::configurationFor(self::DEPARTMENTS);
    }

    public static function isDepartmentPositionField(RequestFormField $field): bool
    {
        $configuration = $field->validation_config ?? [];

        return $field->source === 'INPUT'
            && $field->field_type === 'select'
            && $field->field_key === self::POSITION_FIELD_KEY
            && $configuration === self::configurationFor(self::DEPARTMENT_POSITIONS);
    }

    public static function departmentsExcluding(?int $departmentId): Collection
    {
        return Department::query()
            ->where('is_active', true)
            ->when(
                $departmentId !== null,
                fn ($query) => $query->where('id', '<>', $departmentId)
            )
            ->orderBy('department_name')
            ->get(['id', 'department_name']);
    }

    public static function positionsForDepartment(?int $departmentId): Collection
    {
        if ($departmentId === null) {
            return new Collection;
        }

        return Position::query()
            ->where('department_id', $departmentId)
            ->where('is_active', true)
            ->whereHas('department', fn ($query) => $query->where('is_active', true))
            ->orderBy('position_name')
            ->get(['id', 'department_id', 'position_name']);
    }
}
