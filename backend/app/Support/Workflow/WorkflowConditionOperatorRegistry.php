<?php

namespace App\Support\Workflow;

use App\Models\RequestFormField;
use App\Support\RequestForms\ComputedFieldCalculatorRegistry;

final class WorkflowConditionOperatorRegistry
{
    private const DEFINITIONS = [
        'text' => [
            'EQUALS' => ['label' => 'Equals', 'value_mode' => 'single'],
            'NOT_EQUALS' => ['label' => 'Does Not Equal', 'value_mode' => 'single'],
            'CONTAINS' => ['label' => 'Contains', 'value_mode' => 'single'],
            'NOT_CONTAINS' => ['label' => 'Does Not Contain', 'value_mode' => 'single'],
            'IS_EMPTY' => ['label' => 'Is Empty', 'value_mode' => 'none'],
            'IS_NOT_EMPTY' => ['label' => 'Is Not Empty', 'value_mode' => 'none'],
        ],
        'integer' => [
            'EQUALS' => ['label' => 'Equals', 'value_mode' => 'single'],
            'NOT_EQUALS' => ['label' => 'Does Not Equal', 'value_mode' => 'single'],
            'GREATER_THAN' => ['label' => 'Greater Than', 'value_mode' => 'single'],
            'LESS_THAN' => ['label' => 'Less Than', 'value_mode' => 'single'],
            'GREATER_THAN_OR_EQUAL' => ['label' => 'Greater Than or Equal To', 'value_mode' => 'single'],
            'LESS_THAN_OR_EQUAL' => ['label' => 'Less Than or Equal To', 'value_mode' => 'single'],
            'BETWEEN' => ['label' => 'Between', 'value_mode' => 'range'],
            'IS_EMPTY' => ['label' => 'Is Empty', 'value_mode' => 'none'],
            'IS_NOT_EMPTY' => ['label' => 'Is Not Empty', 'value_mode' => 'none'],
        ],
        'decimal' => [
            'EQUALS' => ['label' => 'Equals', 'value_mode' => 'single'],
            'NOT_EQUALS' => ['label' => 'Does Not Equal', 'value_mode' => 'single'],
            'GREATER_THAN' => ['label' => 'Greater Than', 'value_mode' => 'single'],
            'LESS_THAN' => ['label' => 'Less Than', 'value_mode' => 'single'],
            'GREATER_THAN_OR_EQUAL' => ['label' => 'Greater Than or Equal To', 'value_mode' => 'single'],
            'LESS_THAN_OR_EQUAL' => ['label' => 'Less Than or Equal To', 'value_mode' => 'single'],
            'BETWEEN' => ['label' => 'Between', 'value_mode' => 'range'],
            'IS_EMPTY' => ['label' => 'Is Empty', 'value_mode' => 'none'],
            'IS_NOT_EMPTY' => ['label' => 'Is Not Empty', 'value_mode' => 'none'],
        ],
        'date' => [
            'EQUALS' => ['label' => 'On', 'value_mode' => 'single'],
            'ON' => ['label' => 'On', 'value_mode' => 'single'],
            'BEFORE' => ['label' => 'Before', 'value_mode' => 'single'],
            'AFTER' => ['label' => 'After', 'value_mode' => 'single'],
            'BETWEEN' => ['label' => 'Between', 'value_mode' => 'range'],
            'IS_EMPTY' => ['label' => 'Is Empty', 'value_mode' => 'none'],
            'IS_NOT_EMPTY' => ['label' => 'Is Not Empty', 'value_mode' => 'none'],
        ],
        'time' => [
            'EQUALS' => ['label' => 'At', 'value_mode' => 'single'],
            'BEFORE' => ['label' => 'Before', 'value_mode' => 'single'],
            'AFTER' => ['label' => 'After', 'value_mode' => 'single'],
            'BETWEEN' => ['label' => 'Between', 'value_mode' => 'range'],
            'IS_EMPTY' => ['label' => 'Is Empty', 'value_mode' => 'none'],
            'IS_NOT_EMPTY' => ['label' => 'Is Not Empty', 'value_mode' => 'none'],
        ],
        'select' => [
            'EQUALS' => ['label' => 'Equals', 'value_mode' => 'single'],
            'NOT_EQUALS' => ['label' => 'Does Not Equal', 'value_mode' => 'single'],
            'IN' => ['label' => 'Is Any Of', 'value_mode' => 'multiple'],
            'NOT_IN' => ['label' => 'Is None Of', 'value_mode' => 'multiple'],
            'IS_EMPTY' => ['label' => 'Is Empty', 'value_mode' => 'none'],
            'IS_NOT_EMPTY' => ['label' => 'Is Not Empty', 'value_mode' => 'none'],
        ],
        'radio' => [
            'EQUALS' => ['label' => 'Equals', 'value_mode' => 'single'],
            'NOT_EQUALS' => ['label' => 'Does Not Equal', 'value_mode' => 'single'],
            'IS_EMPTY' => ['label' => 'Is Empty', 'value_mode' => 'none'],
            'IS_NOT_EMPTY' => ['label' => 'Is Not Empty', 'value_mode' => 'none'],
        ],
        'checkbox' => [
            'EQUALS' => ['label' => 'Equals', 'value_mode' => 'single'],
            'NOT_EQUALS' => ['label' => 'Does Not Equal', 'value_mode' => 'single'],
            'IS_SELECTED' => ['label' => 'Is Selected', 'value_mode' => 'none'],
            'IS_NOT_SELECTED' => ['label' => 'Is Not Selected', 'value_mode' => 'none'],
            'IS_TRUE' => ['label' => 'Is True', 'value_mode' => 'none'],
            'IS_FALSE' => ['label' => 'Is False', 'value_mode' => 'none'],
            'IN' => ['label' => 'Is Any Of', 'value_mode' => 'multiple'],
            'NOT_IN' => ['label' => 'Is None Of', 'value_mode' => 'multiple'],
            'IS_EMPTY' => ['label' => 'Is Empty', 'value_mode' => 'none'],
            'IS_NOT_EMPTY' => ['label' => 'Is Not Empty', 'value_mode' => 'none'],
        ],
    ];

    public function __construct(
        private readonly ComputedFieldCalculatorRegistry $calculatorRegistry
    ) {}

    public function operatorsForField(RequestFormField $field): array
    {
        return array_map(
            static fn (array $definition): string => $definition['label'],
            $this->definitionsForField($field)
        );
    }

    public function definitionsForField(RequestFormField $field): array
    {
        if (
            ! $field->is_conditionable
            || ! in_array($field->source, ['INPUT', 'COMPUTED'], true)
        ) {
            return [];
        }

        if (
            $field->source === 'COMPUTED'
            && (
                ! $field->calculator_key
                || ! $this->calculatorRegistry->supports($field->calculator_key)
            )
        ) {
            return [];
        }

        return self::definitionsForType($field->field_type);
    }

    public static function definitionsForType(string $type): array
    {
        $type = match (strtolower($type)) {
            'string', 'textarea', 'email' => 'text',
            'boolean' => 'checkbox',
            default => strtolower($type),
        };

        return self::DEFINITIONS[$type] ?? [];
    }

    public static function operatorsForType(string $type): array
    {
        return array_map(
            static fn (array $definition): string => $definition['label'],
            self::definitionsForType($type)
        );
    }

    public function definitionForField(
        RequestFormField $field,
        string $operator
    ): ?array {
        return $this->definitionsForField($field)[$operator] ?? null;
    }

    public static function definitionForType(string $type, string $operator): ?array
    {
        return self::definitionsForType($type)[$operator] ?? null;
    }

    public function typeForField(RequestFormField $field): ?string
    {
        if ($this->definitionsForField($field) === []) {
            return null;
        }

        return match (strtolower($field->field_type)) {
            'text', 'textarea', 'email' => 'string',
            'integer', 'decimal', 'date', 'time', 'select' => strtolower($field->field_type),
            'checkbox', 'boolean' => 'checkbox',
            'radio' => 'select',
            default => null,
        };
    }

    public function allows(RequestFormField $field, string $operator): bool
    {
        return array_key_exists($operator, $this->definitionsForField($field));
    }
}
