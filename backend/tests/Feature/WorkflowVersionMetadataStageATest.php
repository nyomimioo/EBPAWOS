<?php

namespace Tests\Feature;

use App\Models\LookupCategory;
use App\Models\LookupValue;
use App\Models\RequestType;
use App\Models\Workflow;
use App\Models\WorkflowRuleCondition;
use App\Models\WorkflowRuleSet;
use App\Models\WorkflowVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\UsesIsolatedMigrationSchema;
use Tests\TestCase;

class WorkflowVersionMetadataStageATest extends TestCase
{
    use UsesIsolatedMigrationSchema;

    protected function isolatedMigrationConnection(): string
    {
        return 'sqlite_stage_a';
    }

    protected function isolatedMigrationCutoff(): ?string
    {
        return '2026_12_19_000000_add_workflow_version_metadata_and_rule_targets.php';
    }

    public function test_required_columns_are_nullable_and_legacy_columns_remain(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        foreach ([
            ['workflow_versions', 'source_workflow_version_id'],
            ['workflow_versions', 'published_by'],
            ['workflow_versions', 'configuration_locked_at'],
            ['workflow_rule_sets', 'workflow_version_id'],
            ['workflow_rules', 'target_workflow_version_id'],
        ] as [$table, $column]) {
            $this->assertTrue(Schema::hasColumn($table, $column));
            $this->assertTrue($this->columnIsNullable($table, $column));
        }

        $this->assertTrue(Schema::hasColumn('workflow_rule_sets', 'request_type_id'));
        $this->assertTrue(Schema::hasColumn('workflow_rule_sets', 'default_workflow_version_id'));
        $this->assertTrue(Schema::hasColumn('workflow_rules', 'workflow_version_id'));
        $this->assertFalse(Schema::hasTable('workflow_publications'));
        $this->assertFalse(Schema::hasTable('workflow_version_configurations'));
    }

    public function test_new_foreign_keys_and_supporting_indexes_are_correct(): void
    {
        $this->assertForeignKey(
            'workflow_versions',
            ['source_workflow_version_id'],
            'workflow_versions',
            ['id'],
            'RESTRICT'
        );
        $this->assertForeignKey(
            'workflow_versions',
            ['published_by'],
            'users',
            ['id'],
            'SET NULL'
        );
        $this->assertForeignKey(
            'workflow_rule_sets',
            ['workflow_version_id'],
            'workflow_versions',
            ['id'],
            'RESTRICT'
        );
        $this->assertForeignKey(
            'workflow_rules',
            ['target_workflow_version_id'],
            'workflow_versions',
            ['id'],
            'RESTRICT'
        );

        $this->assertIndex(
            'workflow_versions',
            'workflow_versions_source_index',
            ['source_workflow_version_id'],
            false
        );
        $this->assertIndex(
            'workflow_versions',
            'workflow_versions_published_by_index',
            ['published_by'],
            false
        );
        $this->assertIndex(
            'workflow_rule_sets',
            'workflow_rule_sets_workflow_version_unique',
            ['workflow_version_id'],
            true
        );
        $this->assertIndex(
            'workflow_rules',
            'workflow_rules_target_workflow_version_index',
            ['target_workflow_version_id'],
            false
        );
    }

    public function test_expected_mysql_auto_increment_metadata_is_accepted(): void
    {
        $this->expectNotToPerformAssertions();

        $this->assertExtraMetadata('mysql', 'auto_increment', true);
        $this->assertExtraMetadata('mysql', '', false);
        $this->assertExtraMetadata('sqlite', '', true);
    }

    public function test_unexpected_extra_metadata_is_rejected(): void
    {
        foreach ([
            ['mysql', 'VIRTUAL GENERATED', true],
            ['mysql', 'auto_increment', false],
            ['sqlite', 'generated', false],
        ] as [$driver, $extra, $autoIncrement]) {
            try {
                $this->assertExtraMetadata($driver, $extra, $autoIncrement);
                $this->fail("Expected {$driver} EXTRA metadata to be rejected.");
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString(
                    'Incompatible EXTRA metadata',
                    $exception->getMessage()
                );
            }
        }
    }

    public function test_legacy_unique_and_rule_target_foreign_keys_are_preserved(): void
    {
        $this->assertIndex(
            'workflow_rule_sets',
            'workflow_rule_sets_request_type_id_unique',
            ['request_type_id'],
            true
        );
        $this->assertForeignKey(
            'workflow_rules',
            ['workflow_version_id'],
            'workflow_versions',
            ['id'],
            'NO ACTION'
        );
        $this->assertFalse($this->indexExists('workflows_request_type_id_unique'));
        $this->assertFalse($this->indexExists('workflow_versions_workflow_id_id_unique'));
    }

    public function test_existing_legacy_values_and_timestamps_are_unchanged_on_retry(): void
    {
        $statusId = $this->createStatus('WORKFLOW_VERSION_STATUS', 'DRAFT');
        $requestType = RequestType::create([
            'type_name' => 'Stage A Legacy Preservation',
            'is_active' => true,
        ]);
        $workflow = Workflow::create([
            'request_type_id' => $requestType->id,
            'workflow_name' => 'Stage A Legacy Workflow',
            'status_id' => $statusId,
        ]);
        $version = WorkflowVersion::create([
            'workflow_id' => $workflow->id,
            'version_number' => 1,
            'status_id' => $statusId,
        ]);

        $timestamp = '2026-01-02 03:04:05';
        $ruleSetId = DB::table('workflow_rule_sets')->insertGetId([
            'request_type_id' => $requestType->id,
            'default_workflow_version_id' => $version->id,
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $ruleId = DB::table('workflow_rules')->insertGetId([
            'workflow_rule_set_id' => $ruleSetId,
            'workflow_version_id' => $version->id,
            'rule_name' => 'Legacy target',
            'priority' => 1,
            'is_active' => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $condition = WorkflowRuleCondition::create([
            'workflow_rule_id' => $ruleId,
            'condition_order' => 1,
            'field_key' => 'amount',
            'operator' => 'GREATER_THAN',
            'condition_value' => '100',
            'condition_value_to' => null,
        ]);
        DB::table('workflow_rule_conditions')
            ->where('id', $condition->id)
            ->update(['created_at' => $timestamp, 'updated_at' => $timestamp]);

        $legacyBefore = [
            'rule_set' => DB::table('workflow_rule_sets')->where('id', $ruleSetId)->first(),
            'rule' => DB::table('workflow_rules')->where('id', $ruleId)->first(),
            'condition' => DB::table('workflow_rule_conditions')->where('id', $condition->id)->first(),
        ];

        $this->loadMigration()->up();

        $legacyAfter = [
            'rule_set' => DB::table('workflow_rule_sets')->where('id', $ruleSetId)->first(),
            'rule' => DB::table('workflow_rules')->where('id', $ruleId)->first(),
            'condition' => DB::table('workflow_rule_conditions')->where('id', $condition->id)->first(),
        ];

        $this->assertEquals($legacyBefore, $legacyAfter);
        $this->assertSame($version->id, $legacyAfter['rule']->workflow_version_id);
        $this->assertSame($version->id, $legacyAfter['rule_set']->default_workflow_version_id);
        $this->assertSame($timestamp, $legacyAfter['rule_set']->updated_at);
        $this->assertSame($timestamp, $legacyAfter['rule']->updated_at);
        $this->assertSame($timestamp, $legacyAfter['condition']->updated_at);
        $this->assertNull($legacyAfter['rule']->target_workflow_version_id);
        $this->assertNull($legacyAfter['rule_set']->workflow_version_id);
    }

    public function test_multiple_ownerless_rule_sets_are_allowed(): void
    {
        foreach (['Ownerless One', 'Ownerless Two'] as $name) {
            $requestType = RequestType::create([
                'type_name' => $name,
                'is_active' => true,
            ]);
            WorkflowRuleSet::create([
                'request_type_id' => $requestType->id,
                'default_workflow_version_id' => null,
                'is_active' => true,
            ]);
        }

        $this->assertSame(
            2,
            DB::table('workflow_rule_sets')->whereNull('workflow_version_id')->count()
        );
    }

    public function test_exact_existing_objects_are_skipped_when_migration_is_retried(): void
    {
        $this->loadMigration()->up();

        $this->assertIndex(
            'workflow_rules',
            'workflow_rules_target_workflow_version_index',
            ['target_workflow_version_id'],
            false
        );
        $this->assertForeignKey(
            'workflow_rules',
            ['target_workflow_version_id'],
            'workflow_versions',
            ['id'],
            'RESTRICT'
        );
    }

    public function test_incompatible_named_index_fails_without_replacing_it(): void
    {
        Schema::table('workflow_rules', function ($table): void {
            $table->dropIndex('workflow_rules_target_workflow_version_index');
        });
        Schema::table('workflow_rules', function ($table): void {
            $table->index('workflow_version_id', 'workflow_rules_target_workflow_version_index');
        });

        try {
            $this->loadMigration()->up();
            $this->fail('Stage A should reject an incompatible existing index.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString(
                'Incompatible definition for index workflow_rules.workflow_rules_target_workflow_version_index',
                $exception->getMessage()
            );
        }

        $this->assertIndex(
            'workflow_rules',
            'workflow_rules_target_workflow_version_index',
            ['workflow_version_id'],
            false
        );
    }

    public function test_migration_is_forward_only(): void
    {
        try {
            $this->loadMigration()->down();
            $this->fail('Stage A down() must not remove additive schema.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('forward-only', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('workflow_versions', 'source_workflow_version_id'));
        $this->assertTrue(Schema::hasColumn('workflow_rules', 'target_workflow_version_id'));
    }

    private function loadMigration(): object
    {
        return require base_path(
            'database/migrations/2026_12_19_000000_add_workflow_version_metadata_and_rule_targets.php'
        );
    }

    private function assertExtraMetadata(
        string $driver,
        string $extra,
        bool $autoIncrement
    ): void {
        $method = new \ReflectionMethod($this->loadMigration(), 'assertExtraAttributes');
        $method->setAccessible(true);
        $method->invoke(null, $driver, $extra, $autoIncrement);
    }

    private function columnIsNullable(string $table, string $column): bool
    {
        $info = collect(DB::select('PRAGMA table_info("'.$table.'")'))
            ->firstWhere('name', $column);

        return $info !== null && (int) $info->notnull === 0;
    }

    private function assertIndex(
        string $table,
        string $name,
        array $columns,
        bool $unique
    ): void {
        $index = collect(DB::select('PRAGMA index_list("'.$table.'")'))
            ->firstWhere('name', $name);

        $this->assertNotNull($index, "Missing index {$table}.{$name}.");
        $actualColumns = collect(DB::select('PRAGMA index_xinfo("'.$name.'")'))
            ->where('key', 1)
            ->sortBy('seqno')
            ->pluck('name')
            ->all();

        $this->assertSame($columns, $actualColumns);
        $this->assertSame($unique, (int) $index->unique === 1);
    }

    private function indexExists(string $name): bool
    {
        foreach (['workflows', 'workflow_versions'] as $table) {
            if (collect(DB::select('PRAGMA index_list("'.$table.'")'))
                ->contains(fn (object $index): bool => $index->name === $name)) {
                return true;
            }
        }

        return false;
    }

    private function assertForeignKey(
        string $table,
        array $columns,
        string $referencedTable,
        array $referencedColumns,
        string $onDelete
    ): void {
        $foreignKeys = collect(DB::select('PRAGMA foreign_key_list("'.$table.'")'))
            ->groupBy('id')
            ->map(function ($group): array {
                $ordered = $group->sortBy('seq');
                $first = $ordered->first();

                return [
                    'columns' => $ordered->pluck('from')->map(
                        static fn ($value): string => (string) $value
                    )->all(),
                    'referenced_table' => (string) $first->table,
                    'referenced_columns' => $ordered->pluck('to')->map(
                        static fn ($value): string => (string) $value
                    )->all(),
                    'on_delete' => strtoupper((string) $first->on_delete),
                ];
            });

        $this->assertTrue(
            $foreignKeys->contains(fn (array $foreignKey): bool => $foreignKey['columns'] === $columns
                && $foreignKey['referenced_table'] === $referencedTable
                && $foreignKey['referenced_columns'] === $referencedColumns
                && $foreignKey['on_delete'] === $onDelete
            ),
            "Missing expected foreign key on {$table}.".implode(', ', $columns).'.'
        );
    }

    private function createStatus(string $categoryCode, string $valueCode): int
    {
        $category = LookupCategory::create([
            'category_code' => $categoryCode,
            'category_name' => $categoryCode,
            'is_active' => true,
        ]);

        return LookupValue::create([
            'category_id' => $category->id,
            'value_code' => $valueCode,
            'label' => $valueCode,
            'is_active' => true,
        ])->id;
    }
}
