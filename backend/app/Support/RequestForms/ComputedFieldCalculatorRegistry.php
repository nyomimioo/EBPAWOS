<?php

namespace App\Support\RequestForms;

final class ComputedFieldCalculatorRegistry
{
    public const DATE_DURATION_DAYS = 'date_duration_days';

    public function __construct(
        private readonly array $registeredKeys = []
    ) {}

    public function supports(string $calculatorKey): bool
    {
        return $calculatorKey === self::DATE_DURATION_DAYS
            || in_array($calculatorKey, $this->registeredKeys, true);
    }

    public function availableKeys(): array
    {
        return array_values(array_unique([
            self::DATE_DURATION_DAYS,
            ...$this->registeredKeys,
        ]));
    }

    public function configurationIsValid(
        string $calculatorKey,
        array $configuration,
        array $dateInputFieldKeys
    ): bool {
        if ($calculatorKey !== self::DATE_DURATION_DAYS) {
            return $this->supports($calculatorKey) && $configuration === [];
        }

        $keys = array_keys($configuration);
        sort($keys);
        if (
            $keys !== ['end_field', 'start_field']
            || ! is_string($configuration['start_field'])
            || ! is_string($configuration['end_field'])
            || $configuration['start_field'] === $configuration['end_field']
        ) {
            return false;
        }

        return in_array($configuration['start_field'], $dateInputFieldKeys, true)
            && in_array($configuration['end_field'], $dateInputFieldKeys, true);
    }

    public function calculate(
        string $calculatorKey,
        array $configuration,
        array $inputValues
    ): ?int {
        if ($calculatorKey !== self::DATE_DURATION_DAYS) {
            throw new \InvalidArgumentException(
                "No calculation is registered for {$calculatorKey}."
            );
        }

        $start = $this->parseDate($inputValues[$configuration['start_field']] ?? null);
        $end = $this->parseDate($inputValues[$configuration['end_field']] ?? null);

        if (! $start || ! $end || $end < $start) {
            return null;
        }

        return $start->diff($end)->days + 1;
    }

    private function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value
            ? $date
            : null;
    }
}
