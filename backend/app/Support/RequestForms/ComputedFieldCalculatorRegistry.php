<?php

namespace App\Support\RequestForms;

final class ComputedFieldCalculatorRegistry
{
    public function __construct(
        private readonly array $registeredKeys = []
    ) {}

    public function supports(string $calculatorKey): bool
    {
        return in_array($calculatorKey, $this->registeredKeys, true);
    }

    public function availableKeys(): array
    {
        return $this->registeredKeys;
    }
}
