<?php

namespace App\Support\Database;

use App\Support\Workflow\WorkflowMigration100RecoveryPlanner;
use RuntimeException;

final class MigrationSchemaRecoveryPlanner
{
    private WorkflowMigration100RecoveryPlanner $definitionPlanner;

    public function __construct()
    {
        $this->definitionPlanner = new WorkflowMigration100RecoveryPlanner;
    }

    public function tableDisposition(
        string $table,
        bool $exists,
        array $actualColumns,
        array $expectedColumns,
        string $driver
    ): string {
        if (! $exists) {
            return 'create';
        }

        $actual = [];
        foreach ($actualColumns as $column) {
            $actual[$column['name']] = $column;
        }

        $actualNames = array_keys($actual);
        $expectedNames = array_keys($expectedColumns);
        sort($actualNames);
        sort($expectedNames);
        if ($actualNames !== $expectedNames) {
            throw new RuntimeException(
                "Existing table {$table} has an incomplete or unexpected column set; reconcile it without dropping data before retrying."
            );
        }

        foreach ($expectedColumns as $name => $definition) {
            $this->columnDisposition($table, $name, $actual[$name], $definition, $driver);
        }

        return 'present';
    }

    public function columnDisposition(
        string $table,
        string $column,
        ?array $actual,
        array $expected,
        string $driver
    ): string {
        if ($actual === null) {
            return 'create';
        }

        $expectedType = strtolower((string) ($expected[$driver] ?? ''));
        if (
            ! self::columnTypesMatch(
                (string) ($actual['type'] ?? ''),
                $expectedType,
                $driver,
                strtolower((string) ($expected['mysql'] ?? '')) === 'tinyint(1)'
            )
            || (bool) ($actual['nullable'] ?? false) !== (bool) $expected['nullable']
            || $this->normalizeDefault($actual['default'] ?? null)
                !== $this->normalizeDefault($expected['default'] ?? null)
            || (
                ($expected['auto_increment'] ?? false)
                && $driver === 'mysql'
                && ! (bool) ($actual['auto_increment'] ?? false)
            )
        ) {
            throw new RuntimeException(
                "Existing column {$table}.{$column} has an incompatible definition; expected {$expectedType}, declared nullability, and default."
            );
        }

        return 'present';
    }

    public function indexDisposition(
        array $indexes,
        string $name,
        array $columns,
        bool $unique
    ): string {
        return $this->definitionPlanner->indexDisposition(
            $indexes,
            $name,
            $columns,
            $unique
        );
    }

    public function foreignKeyDisposition(
        array $foreignKeys,
        string $name,
        array $columns,
        string $foreignTable,
        array $foreignColumns,
        string $onDelete,
        ?string $foreignSchema = null
    ): string {
        return $this->definitionPlanner->foreignKeyDisposition(
            $foreignKeys,
            $name,
            $columns,
            $foreignTable,
            $foreignColumns,
            $onDelete,
            $foreignSchema
        );
    }

    public static function columnTypesMatch(
        string $actualType,
        string $expectedType,
        string $driver,
        bool $booleanColumn = false
    ): bool {
        $actualType = strtolower(trim($actualType));
        $expectedType = strtolower(trim($expectedType));
        if (
            $driver === 'sqlite'
            && $booleanColumn
            && in_array($actualType, ['integer', 'tinyint(1)'], true)
            && in_array($expectedType, ['integer', 'tinyint(1)'], true)
        ) {
            return true;
        }

        return $actualType === $expectedType;
    }

    private function normalizeDefault(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value, " ()'\"");

        return strtoupper($normalized) === 'NULL' ? null : $normalized;
    }
}
