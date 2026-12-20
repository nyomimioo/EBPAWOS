<?php

namespace App\Services;

use App\Models\RequestFormField;
use App\Support\Workflow\WorkflowConditionOperatorRegistry;
use Illuminate\Validation\ValidationException;

class WorkflowConditionDefinitionValidator
{
    public function __construct(
        private readonly WorkflowConditionOperatorRegistry $operatorRegistry,
        private readonly RequestFormSchemaSubmissionValidator $formSubmissionValidator
    ) {}

    public function validate(RequestFormField $field, array $data): array
    {
        $operator = (string) ($data['operator'] ?? '');
        if (! $this->operatorRegistry->allows($field, $operator)) {
            throw ValidationException::withMessages([
                'operator' => 'The selected operator is not supported for this field.',
            ]);
        }

        $isBetween = $operator === 'BETWEEN';
        $value = $data['condition_value'] ?? null;
        $valueTo = $data['condition_value_to'] ?? null;

        if (! is_string($value) || $value === '') {
            throw ValidationException::withMessages([
                'condition_value' => 'Enter a condition value.',
            ]);
        }

        if ($isBetween && (! is_string($valueTo) || $valueTo === '')) {
            throw ValidationException::withMessages([
                'condition_value_to' => 'Enter the ending value for this range.',
            ]);
        }

        if (! $isBetween && $valueTo !== null && $valueTo !== '') {
            throw ValidationException::withMessages([
                'condition_value_to' => 'A second value is only allowed with the Between operator.',
            ]);
        }

        if ($field->field_type === 'checkbox') {
            foreach (array_filter([$value, $isBetween ? $valueTo : null], fn ($item) => $item !== null) as $booleanValue) {
                if (! in_array($booleanValue, ['true', 'false'], true)) {
                    throw ValidationException::withMessages([
                        'condition_value' => 'Checkbox condition values must be exactly true or false.',
                    ]);
                }
            }
        } else {
            $this->validateFieldValue($field, $value, 'condition_value');
            if ($isBetween) {
                $this->validateFieldValue($field, $valueTo, 'condition_value_to');
            }
        }

        if (
            $isBetween
            && $this->compareConditionValues($field, $value, $valueTo) > 0
        ) {
            throw ValidationException::withMessages([
                'condition_value_to' => 'The ending value must not be less than the starting value.',
            ]);
        }

        return [
            'operator' => $operator,
            'condition_value' => $value,
            'condition_value_to' => $isBetween ? $valueTo : null,
        ];
    }

    private function validateFieldValue(
        RequestFormField $field,
        string $value,
        string $attribute
    ): void {
        $rules = $this->formSubmissionValidator->rulesForField($field, 'required');
        validator(
            ['request_data' => [$field->field_key => $value]],
            ['request_data.'.$field->field_key => $rules],
            [],
            ['request_data.'.$field->field_key => $field->label]
        )->validate();
    }

    public function compareConditionValues(
        RequestFormField $field,
        string $left,
        string $right
    ): int {
        return match ($field->field_type) {
            'integer', 'decimal' => $this->compareDecimals($left, $right),
            'date', 'time' => strcmp($left, $right),
            default => strcmp(mb_strtolower($left), mb_strtolower($right)),
        };
    }

    public function compareNumericValues(string $left, string $right): int
    {
        return $this->compareDecimals($left, $right);
    }

    private function compareDecimals(string $left, string $right): int
    {
        $leftParts = $this->normalizeDecimal($left);
        $rightParts = $this->normalizeDecimal($right);
        if (! $leftParts || ! $rightParts) {
            return 0;
        }

        if ($leftParts['negative'] !== $rightParts['negative']) {
            return $leftParts['negative'] ? -1 : 1;
        }

        $wholeComparison = strlen($leftParts['whole']) <=> strlen($rightParts['whole']);
        if ($wholeComparison === 0) {
            $wholeComparison = strcmp($leftParts['whole'], $rightParts['whole']);
        }

        $fractionLength = max(
            strlen($leftParts['fraction']),
            strlen($rightParts['fraction'])
        );
        $fractionComparison = strcmp(
            str_pad($leftParts['fraction'], $fractionLength, '0'),
            str_pad($rightParts['fraction'], $fractionLength, '0')
        );

        $comparison = $wholeComparison !== 0
            ? $wholeComparison
            : $fractionComparison;

        return $leftParts['negative'] ? -$comparison : $comparison;
    }

    private function normalizeDecimal(string $value): ?array
    {
        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/', $value, $matches)) {
            return null;
        }

        $whole = ltrim($matches[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = rtrim($matches[3] ?? '', '0');
        $isZero = $whole === '0' && $fraction === '';

        return [
            'negative' => $matches[1] === '-' && ! $isZero,
            'whole' => $whole,
            'fraction' => $fraction,
        ];
    }
}
