<?php

namespace App\Support\Workflow;

use App\Models\RequestFormField;
use App\Support\RequestForms\ComputedFieldCalculatorRegistry;

final class WorkflowConditionOperatorRegistry
{
    private const OPERATORS = [
        'text' => [
            'EQUALS' => 'Equals',
            'NOT_EQUALS' => 'Does Not Equal',
            'CONTAINS' => 'Contains',
        ],
        'textarea' => [
            'EQUALS' => 'Equals',
            'NOT_EQUALS' => 'Does Not Equal',
            'CONTAINS' => 'Contains',
        ],
        'integer' => [
            'EQUALS' => 'Equals',
            'NOT_EQUALS' => 'Does Not Equal',
            'GREATER_THAN' => 'Greater Than',
            'LESS_THAN' => 'Less Than',
            'BETWEEN' => 'Between',
        ],
        'decimal' => [
            'EQUALS' => 'Equals',
            'NOT_EQUALS' => 'Does Not Equal',
            'GREATER_THAN' => 'Greater Than',
            'LESS_THAN' => 'Less Than',
            'BETWEEN' => 'Between',
        ],
        'date' => [
            'EQUALS' => 'Equals',
            'BEFORE' => 'Before',
            'AFTER' => 'After',
            'BETWEEN' => 'Between',
        ],
        'time' => [
            'EQUALS' => 'Equals',
            'BEFORE' => 'Before',
            'AFTER' => 'After',
            'BETWEEN' => 'Between',
        ],
        'select' => [
            'EQUALS' => 'Equals',
            'NOT_EQUALS' => 'Does Not Equal',
        ],
        'checkbox' => [
            'EQUALS' => 'Equals',
            'NOT_EQUALS' => 'Does Not Equal',
        ],
    ];

    public function __construct(
        private readonly ComputedFieldCalculatorRegistry $calculatorRegistry
    ) {}

    public function operatorsForField(RequestFormField $field): array
    {
        if (! $field->is_conditionable) {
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

        if ($field->source !== 'INPUT' && $field->source !== 'COMPUTED') {
            return [];
        }

        $type = strtolower($field->field_type);

        return self::OPERATORS[$type] ?? [];
    }

    public function typeForField(RequestFormField $field): ?string
    {
        if ($this->operatorsForField($field) === []) {
            return null;
        }

        return match (strtolower($field->field_type)) {
            'text', 'textarea' => 'string',
            'integer', 'decimal', 'date', 'time', 'select', 'checkbox' => strtolower($field->field_type),
            default => null,
        };
    }

    public function allows(RequestFormField $field, string $operator): bool
    {
        return array_key_exists($operator, $this->operatorsForField($field));
    }
}
