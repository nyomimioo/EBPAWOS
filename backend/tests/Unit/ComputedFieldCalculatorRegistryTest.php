<?php

namespace Tests\Unit;

use App\Support\RequestForms\ComputedFieldCalculatorRegistry;
use PHPUnit\Framework\TestCase;

class ComputedFieldCalculatorRegistryTest extends TestCase
{
    public function test_it_calculates_inclusive_duration_from_configured_date_fields(): void
    {
        $registry = new ComputedFieldCalculatorRegistry;
        $configuration = [
            'start_field' => 'leave_start',
            'end_field' => 'leave_end',
        ];

        self::assertTrue(
            $registry->configurationIsValid(
                ComputedFieldCalculatorRegistry::DATE_DURATION_DAYS,
                $configuration,
                ['leave_start', 'leave_end']
            )
        );
        self::assertSame(
            5,
            $registry->calculate(
                ComputedFieldCalculatorRegistry::DATE_DURATION_DAYS,
                $configuration,
                [
                    'leave_start' => '2026-12-20',
                    'leave_end' => '2026-12-24',
                ]
            )
        );
    }

    public function test_it_rejects_missing_duplicate_or_non_date_dependencies(): void
    {
        $registry = new ComputedFieldCalculatorRegistry;

        self::assertFalse(
            $registry->configurationIsValid(
                ComputedFieldCalculatorRegistry::DATE_DURATION_DAYS,
                ['start_field' => 'start_date', 'end_field' => 'start_date'],
                ['start_date']
            )
        );
        self::assertFalse(
            $registry->configurationIsValid(
                ComputedFieldCalculatorRegistry::DATE_DURATION_DAYS,
                ['start_field' => 'start_date', 'end_field' => 'end_date'],
                ['start_date']
            )
        );
    }

    public function test_it_returns_null_for_missing_or_invalid_dates(): void
    {
        $registry = new ComputedFieldCalculatorRegistry;
        $configuration = [
            'start_field' => 'start_date',
            'end_field' => 'end_date',
        ];

        self::assertNull(
            $registry->calculate(
                ComputedFieldCalculatorRegistry::DATE_DURATION_DAYS,
                $configuration,
                ['start_date' => '2026-12-20']
            )
        );
        self::assertNull(
            $registry->calculate(
                ComputedFieldCalculatorRegistry::DATE_DURATION_DAYS,
                $configuration,
                [
                    'start_date' => '2026-12-28',
                    'end_date' => '2026-12-20',
                ]
            )
        );
        self::assertNull(
            $registry->calculate(
                ComputedFieldCalculatorRegistry::DATE_DURATION_DAYS,
                $configuration,
                [
                    'start_date' => 'not-a-date',
                    'end_date' => '2026-12-20',
                ]
            )
        );
    }
}
