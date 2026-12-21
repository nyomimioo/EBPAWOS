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
        $operator = strtoupper((string) ($data['operator'] ?? ''));
        $definition = $this->operatorRegistry->definitionForField($field, $operator);
        if ($definition === null) {
            throw ValidationException::withMessages([
                'operator' => 'The selected operator is not supported for this field.',
            ]);
        }

        return [
            'operator' => $operator,
            ...$this->validateValues(
                strtolower($field->field_type),
                $definition['value_mode'],
                $data,
                function (string $value, string $attribute) use ($field): void {
                    if ($field->field_type === 'checkbox') {
                        if (! in_array($value, ['true', 'false'], true)) {
                            throw ValidationException::withMessages([
                                $attribute => 'Checkbox condition values must be true or false.',
                            ]);
                        }

                        return;
                    }

                    $this->validateFieldValue($field, $value, $attribute);
                },
                $field->options->where('is_active', true)->pluck('option_value')->all()
            ),
        ];
    }

    public function validateLegacy(string $type, array $data): array
    {
        $type = strtolower($type);
        $operator = strtoupper((string) ($data['operator'] ?? ''));
        $definition = WorkflowConditionOperatorRegistry::definitionForType($type, $operator);
        if ($definition === null) {
            throw ValidationException::withMessages([
                'operator' => 'The selected operator is not supported for this field.',
            ]);
        }

        return [
            'operator' => $operator,
            ...$this->validateValues(
                $type,
                $definition['value_mode'],
                $data,
                function (string $value, string $attribute) use ($type): void {
                    $rules = match ($type) {
                        'string', 'text', 'textarea', 'email' => ['required', 'string', 'max:255'],
                        'integer' => ['required', 'integer'],
                        'decimal' => ['required', 'numeric'],
                        'date' => ['required', 'date_format:Y-m-d'],
                        'time' => ['required', 'date_format:H:i'],
                        default => throw ValidationException::withMessages([
                            $attribute => 'This field type cannot be used in a condition.',
                        ]),
                    };

                    validator([$attribute => $value], [$attribute => $rules])->validate();
                }
            ),
        ];
    }

    private function validateValues(
        string $type,
        string $valueMode,
        array $data,
        callable $validateSingleValue,
        array $allowedOptions = []
    ): array {
        $value = $data['condition_value'] ?? null;
        $valueTo = $data['condition_value_to'] ?? null;
        $values = $data['condition_values'] ?? null;

        if ($valueMode === 'none') {
            if (
                ($value !== null && $value !== '')
                || ($valueTo !== null && $valueTo !== '')
                || ($values !== null && $values !== [])
            ) {
                throw ValidationException::withMessages([
                    'condition_value' => 'This operator does not accept comparison values.',
                ]);
            }

            return [
                'condition_value' => '',
                'condition_value_to' => null,
                'condition_values' => null,
            ];
        }

        if ($valueMode === 'multiple') {
            if ($value !== null && $value !== '') {
                throw ValidationException::withMessages([
                    'condition_value' => 'Choose one or more configured values.',
                ]);
            }
            if ($valueTo !== null && $valueTo !== '') {
                throw ValidationException::withMessages([
                    'condition_value_to' => 'A second value is not used by this operator.',
                ]);
            }
            if (! is_array($values) || $values === []) {
                throw ValidationException::withMessages([
                    'condition_values' => 'Choose at least one comparison value.',
                ]);
            }

            $values = array_values($values);
            if (count($values) > 100) {
                throw ValidationException::withMessages([
                    'condition_values' => 'Choose no more than 100 values.',
                ]);
            }

            foreach ($values as $index => $item) {
                if (! is_string($item) || $item === '' || strlen($item) > 100) {
                    throw ValidationException::withMessages([
                        "condition_values.{$index}" => 'Each selected value must be valid.',
                    ]);
                }
                if ($type === 'checkbox' && ! in_array($item, ['true', 'false'], true)) {
                    throw ValidationException::withMessages([
                        "condition_values.{$index}" => 'Checkbox values must be true or false.',
                    ]);
                }
                if ($type !== 'checkbox' && ! in_array($item, $allowedOptions, true)) {
                    throw ValidationException::withMessages([
                        "condition_values.{$index}" => 'Choose values from the active options for this field.',
                    ]);
                }
            }
            if (count($values) !== count(array_unique($values))) {
                throw ValidationException::withMessages([
                    'condition_values' => 'Choose unique values.',
                ]);
            }

            return [
                'condition_value' => '',
                'condition_value_to' => null,
                'condition_values' => $values,
            ];
        }

        if (! is_string($value) || $value === '') {
            throw ValidationException::withMessages([
                'condition_value' => 'Enter a condition value.',
            ]);
        }
        if ($values !== null && $values !== []) {
            throw ValidationException::withMessages([
                'condition_values' => 'Multiple values are only allowed with an Is Any Of or Is None Of operator.',
            ]);
        }

        $validateSingleValue($value, 'condition_value');
        if ($valueMode === 'range') {
            if (! is_string($valueTo) || $valueTo === '') {
                throw ValidationException::withMessages([
                    'condition_value_to' => 'Enter the ending value for this range.',
                ]);
            }
            $validateSingleValue($valueTo, 'condition_value_to');
            if ($this->compareConditionValues($type, $value, $valueTo) > 0) {
                throw ValidationException::withMessages([
                    'condition_value_to' => 'The ending value must not be less than the starting value.',
                ]);
            }
        } elseif ($valueTo !== null && $valueTo !== '') {
            throw ValidationException::withMessages([
                'condition_value_to' => 'A second value is only allowed with the Between operator.',
            ]);
        }

        return [
            'condition_value' => $value,
            'condition_value_to' => $valueMode === 'range' ? $valueTo : null,
            'condition_values' => null,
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
        RequestFormField|string $fieldOrType,
        string $left,
        string $right
    ): int {
        $type = $fieldOrType instanceof RequestFormField
            ? $fieldOrType->field_type
            : $fieldOrType;

        return match ($type) {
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
        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?$/', $value, $matches)) {
            return null;
        }

        $digits = $matches[2].($matches[3] ?? '');
        $exponentValue = $matches[4] ?? '0';
        if (strlen(ltrim($exponentValue, '+-')) > 4 || abs((int) $exponentValue) > 1000) {
            return null;
        }
        $decimalPosition = strlen($matches[2]) + (int) $exponentValue;

        if ($decimalPosition <= 0) {
            $whole = '0';
            $fraction = str_repeat('0', abs($decimalPosition)).$digits;
        } elseif ($decimalPosition >= strlen($digits)) {
            $whole = $digits.str_repeat('0', $decimalPosition - strlen($digits));
            $fraction = '';
        } else {
            $whole = substr($digits, 0, $decimalPosition);
            $fraction = substr($digits, $decimalPosition);
        }

        $whole = ltrim($whole, '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = rtrim($fraction, '0');
        $isZero = $whole === '0' && $fraction === '';

        return [
            'negative' => $matches[1] === '-' && ! $isZero,
            'whole' => $whole,
            'fraction' => $fraction,
        ];
    }
}
