<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_INDEX = 'workflow_rules_rule_set_priority_unique';

    private const VERSION_INDEX = 'workflow_rules_rule_set_version_priority_unique';

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException(
                "Workflow rule priority migration does not support the [{$driver}] driver."
            );
        }

        if (! Schema::hasTable('workflow_rules')) {
            throw new RuntimeException(
                'Cannot scope workflow rule priorities: workflow_rules does not exist.'
            );
        }

        foreach (['workflow_rule_set_id', 'workflow_version_id', 'priority'] as $column) {
            if (! Schema::hasColumn('workflow_rules', $column)) {
                throw new RuntimeException(
                    "Cannot scope workflow rule priorities: workflow_rules.{$column} does not exist."
                );
            }
        }

        $indexes = $this->indexesByName();
        $legacy = $indexes[self::LEGACY_INDEX] ?? null;
        $versionScoped = $indexes[self::VERSION_INDEX]
            ?? $this->findEquivalentIndex(
                $indexes,
                ['workflow_rule_set_id', 'workflow_version_id', 'priority']
            );

        if ($legacy) {
            $this->assertIndex(
                $legacy,
                ['workflow_rule_set_id', 'priority'],
                self::LEGACY_INDEX
            );
        }

        foreach ($indexes as $name => $index) {
            if (
                $name !== self::LEGACY_INDEX
                && $index['unique']
                && $index['columns'] === ['workflow_rule_set_id', 'priority']
            ) {
                throw new RuntimeException(
                    "Unexpected legacy priority index [{$name}] exists on workflow_rules."
                );
            }
        }

        if ($versionScoped) {
            $this->assertIndex(
                $versionScoped,
                ['workflow_rule_set_id', 'workflow_version_id', 'priority'],
                self::VERSION_INDEX
            );
        }

        if (! $legacy && ! $versionScoped) {
            throw new RuntimeException(
                'Cannot scope workflow rule priorities: neither the expected legacy nor version-scoped unique index exists.'
            );
        }

        if (! $versionScoped) {
            Schema::table('workflow_rules', function (Blueprint $table): void {
                $table->unique(
                    ['workflow_rule_set_id', 'workflow_version_id', 'priority'],
                    self::VERSION_INDEX
                );
            });
        }

        if ($legacy) {
            Schema::table('workflow_rules', function (Blueprint $table): void {
                $table->dropUnique(self::LEGACY_INDEX);
            });
        }

        $indexes = $this->indexesByName();
        $versionScoped = $indexes[self::VERSION_INDEX]
            ?? $this->findEquivalentIndex(
                $indexes,
                ['workflow_rule_set_id', 'workflow_version_id', 'priority']
            );

        if ($versionScoped) {
            $this->assertIndex(
                $versionScoped,
                ['workflow_rule_set_id', 'workflow_version_id', 'priority'],
                self::VERSION_INDEX
            );
        }

        $legacyPriorityIndexExists = false;

        foreach ($indexes as $index) {
            if (
                $index['unique']
                && $index['columns'] === ['workflow_rule_set_id', 'priority']
            ) {
                $legacyPriorityIndexExists = true;
                break;
            }
        }

        if (! $versionScoped || $legacyPriorityIndexExists) {
            throw new RuntimeException(
                'Workflow rule priority indexes are incomplete after the guarded schema change. Rerun after inspecting the current indexes.'
            );
        }
    }

    public function down(): void
    {
        throw new RuntimeException(
            'This forward-only migration cannot be rolled back because version-scoped rule priorities may already exist.'
        );
    }

    private function indexesByName(): array
    {
        $indexes = [];

        foreach (Schema::getIndexes('workflow_rules') as $index) {
            $indexes[$index['name']] = $index;
        }

        return $indexes;
    }

    private function findEquivalentIndex(array $indexes, array $columns): ?array
    {
        foreach ($indexes as $index) {
            if ($index['unique'] && $index['columns'] === $columns) {
                return $index;
            }
        }

        return null;
    }

    private function assertIndex(array $index, array $columns, string $name): void
    {
        if (! $index['unique'] || $index['columns'] !== $columns) {
            throw new RuntimeException(
                "Index [{$name}] exists on workflow_rules with an incompatible definition."
            );
        }
    }
};
