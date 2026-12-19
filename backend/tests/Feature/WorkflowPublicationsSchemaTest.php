<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesIsolatedMigrationSchema;
use Tests\TestCase;

class WorkflowPublicationsSchemaTest extends TestCase
{
    use UsesIsolatedMigrationSchema;

    protected function isolatedMigrationConnection(): string
    {
        return 'sqlite_stage_b';
    }

    protected function isolatedMigrationCutoff(): ?string
    {
        return null;
    }

    public function test_publication_schema_and_stored_generated_key(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertTrue(Schema::hasTable('workflow_publications'));

        foreach ([
            ['id', 'integer', false],
            ['request_type_id', 'integer', false],
            ['workflow_id', 'integer', false],
            ['workflow_version_id', 'integer', false],
            ['published_by', 'integer', true],
            ['published_at', 'datetime', false],
            ['superseded_at', 'datetime', true],
            ['active_request_type_id', 'integer', true],
        ] as [$column, $type, $nullable]) {
            $info = collect(DB::select('PRAGMA table_xinfo("workflow_publications")'))
                ->firstWhere('name', $column);

            $this->assertNotNull($info, "Missing workflow_publications.{$column}.");
            $this->assertSame($type, strtolower((string) $info->type));
            $this->assertSame($nullable, (int) $info->notnull === 0 && (int) $info->pk === 0);
        }

        $id = collect(DB::select('PRAGMA table_xinfo("workflow_publications")'))
            ->firstWhere('name', 'id');
        $this->assertSame(1, (int) $id->pk);

        $generated = collect(DB::select('PRAGMA table_xinfo("workflow_publications")'))
            ->firstWhere('name', 'active_request_type_id');
        $this->assertSame(3, (int) $generated->hidden);

        [$requestTypeId, $workflowId, $versionId] = $this->createWorkflowGraph();
        $publicationId = $this->insertPublication($requestTypeId, $workflowId, $versionId);

        $this->assertSame(
            $requestTypeId,
            (int) DB::table('workflow_publications')
                ->where('id', $publicationId)
                ->value('active_request_type_id')
        );

        DB::table('workflow_publications')
            ->where('id', $publicationId)
            ->update(['superseded_at' => '2026-12-19 10:00:00']);

        $this->assertNull(
            DB::table('workflow_publications')
                ->where('id', $publicationId)
                ->value('active_request_type_id')
        );
    }

    public function test_only_one_active_publication_per_request_type_is_allowed(): void
    {
        [$requestTypeId, $workflowId, $firstVersionId, $secondVersionId] = $this->createWorkflowGraph(2);

        $this->insertPublication($requestTypeId, $workflowId, $firstVersionId);

        try {
            $this->insertPublication($requestTypeId, $workflowId, $secondVersionId);
            $this->fail('A second active publication for the same Request Type must violate the unique key.');
        } catch (QueryException) {
            $this->assertSame(
                1,
                DB::table('workflow_publications')
                    ->where('request_type_id', $requestTypeId)
                    ->whereNull('superseded_at')
                    ->count()
            );
        }
    }

    public function test_multiple_superseded_publications_for_a_request_type_are_allowed(): void
    {
        [$requestTypeId, $workflowId, $firstVersionId, $secondVersionId] = $this->createWorkflowGraph(2);

        foreach ([$firstVersionId, $secondVersionId] as $versionId) {
            $this->insertPublication(
                $requestTypeId,
                $workflowId,
                $versionId,
                '2026-12-19 10:00:00'
            );
        }

        $this->assertSame(
            2,
            DB::table('workflow_publications')
                ->where('request_type_id', $requestTypeId)
                ->whereNotNull('superseded_at')
                ->whereNull('active_request_type_id')
                ->count()
        );
    }

    public function test_composite_foreign_keys_enforce_request_type_and_workflow_ownership(): void
    {
        [$firstRequestTypeId, $firstWorkflowId] = $this->createWorkflowGraph();
        [$secondRequestTypeId, $secondWorkflowId, $secondVersionId] = $this->createWorkflowGraph();

        try {
            $this->insertPublication($firstRequestTypeId, $secondWorkflowId, $secondVersionId);
            $this->fail('A publication cannot pair a Request Type with another Request Type’s Workflow.');
        } catch (QueryException) {
            $this->assertSame(0, DB::table('workflow_publications')->count());
        }

        $firstVersionId = (int) DB::table('workflow_versions')
            ->where('workflow_id', $firstWorkflowId)
            ->value('id');

        try {
            $this->insertPublication($firstRequestTypeId, $firstWorkflowId, $secondVersionId);
            $this->fail('A publication cannot pair a Workflow with another Workflow’s Version.');
        } catch (QueryException) {
            $this->assertSame(0, DB::table('workflow_publications')->count());
        }

        $this->assertGreaterThan(0, $firstVersionId);
        $this->assertGreaterThan(0, $secondRequestTypeId);
    }

    public function test_publisher_is_nullable_and_deleted_publishers_are_set_null(): void
    {
        [$requestTypeId, $workflowId, $versionId] = $this->createWorkflowGraph();
        $nullPublisherPublication = $this->insertPublication($requestTypeId, $workflowId, $versionId);

        $userStatusId = $this->createStatus();
        $userId = DB::table('users')->insertGetId([
            'name' => 'Stage B Publisher',
            'employee_number' => 'STAGE-B-PUBLISHER',
            'personal_email' => 'stage-b-publisher@example.test',
            'password' => 'not-a-real-login',
            'onboarding_status_id' => $userStatusId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        [$otherRequestTypeId, $otherWorkflowId, $otherVersionId] = $this->createWorkflowGraph();
        $publicationWithPublisher = $this->insertPublication(
            $otherRequestTypeId,
            $otherWorkflowId,
            $otherVersionId,
            null,
            $userId
        );

        DB::table('users')->where('id', $userId)->delete();

        $this->assertNull(
            DB::table('workflow_publications')
                ->where('id', $publicationWithPublisher)
                ->value('published_by')
        );
        $this->assertNull(
            DB::table('workflow_publications')
                ->where('id', $nullPublisherPublication)
                ->value('published_by')
        );
    }

    public function test_workflow_and_version_publication_references_are_restrictive(): void
    {
        [$requestTypeId, $workflowId, $versionId] = $this->createWorkflowGraph();
        $this->insertPublication($requestTypeId, $workflowId, $versionId);

        $this->expectException(QueryException::class);
        DB::table('workflow_versions')->where('id', $versionId)->delete();
    }

    public function test_parent_indexes_are_unique_and_ordered_for_composite_foreign_keys(): void
    {
        $this->assertIndex(
            'workflows',
            'workflows_request_type_id_id_unique',
            ['request_type_id', 'id'],
            true
        );
        $this->assertIndex(
            'workflow_versions',
            'workflow_versions_workflow_id_id_unique',
            ['workflow_id', 'id'],
            true
        );
        $this->assertIndex(
            'workflow_versions',
            'workflow_versions_id_workflow_id_unique',
            ['id', 'workflow_id'],
            true
        );

        $this->assertIndex(
            'workflow_publications',
            'workflow_publications_request_workflow_index',
            ['request_type_id', 'workflow_id'],
            false
        );
        $this->assertIndex(
            'workflow_publications',
            'workflow_publications_workflow_version_index',
            ['workflow_id', 'workflow_version_id'],
            false
        );
        $this->assertIndex(
            'workflow_publications',
            'workflow_publications_published_by_index',
            ['published_by'],
            false
        );
        $this->assertIndex(
            'workflow_publications',
            'workflow_publications_active_request_type_unique',
            ['active_request_type_id'],
            true
        );
        $this->assertForeignKey(
            'workflow_publications',
            ['request_type_id', 'workflow_id'],
            'workflows',
            ['request_type_id', 'id'],
            'RESTRICT'
        );
        $this->assertForeignKey(
            'workflow_publications',
            ['workflow_id', 'workflow_version_id'],
            'workflow_versions',
            ['workflow_id', 'id'],
            'RESTRICT'
        );
    }

    public function test_stage_a_and_legacy_constraints_remain_and_rerun_does_not_change_data(): void
    {
        foreach ([
            ['workflow_versions', 'source_workflow_version_id'],
            ['workflow_versions', 'published_by'],
            ['workflow_versions', 'configuration_locked_at'],
            ['workflow_rule_sets', 'workflow_version_id'],
            ['workflow_rules', 'target_workflow_version_id'],
        ] as [$table, $column]) {
            $this->assertTrue(Schema::hasColumn($table, $column));
        }

        $this->assertIndex(
            'workflow_rule_sets',
            'workflow_rule_sets_request_type_id_unique',
            ['request_type_id'],
            true
        );
        $this->assertIndex(
            'workflow_rule_sets',
            'workflow_rule_sets_workflow_version_unique',
            ['workflow_version_id'],
            true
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
            'workflow_rules',
            'workflow_rules_target_workflow_version_index',
            ['target_workflow_version_id'],
            false
        );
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

        $requestTypeId = $this->createRequestType();
        $legacyRuleSetId = DB::table('workflow_rule_sets')->insertGetId([
            'request_type_id' => $requestTypeId,
            'default_workflow_version_id' => null,
            'is_active' => true,
            'created_at' => '2026-12-19 10:00:00',
            'updated_at' => '2026-12-19 10:00:00',
        ]);
        $before = DB::table('workflow_rule_sets')->where('id', $legacyRuleSetId)->first();

        $migration = require base_path(
            'database/migrations/2026_12_19_010000_create_workflow_publications_table.php'
        );
        $migration->up();

        $after = DB::table('workflow_rule_sets')->where('id', $legacyRuleSetId)->first();
        $this->assertEquals($before, $after);
        $this->assertSame(0, DB::table('workflow_publications')->count());
    }

    private function createWorkflowGraph(int $versions = 1): array
    {
        $requestTypeId = $this->createRequestType();
        $statusId = $this->createStatus();
        $workflowId = DB::table('workflows')->insertGetId([
            'request_type_id' => $requestTypeId,
            'workflow_name' => 'Stage B Workflow '.$requestTypeId,
            'status_id' => $statusId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $versionIds = [];
        for ($versionNumber = 1; $versionNumber <= $versions; $versionNumber++) {
            $versionIds[] = DB::table('workflow_versions')->insertGetId([
                'workflow_id' => $workflowId,
                'version_number' => $versionNumber,
                'status_id' => $statusId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [$requestTypeId, $workflowId, ...$versionIds];
    }

    private function createRequestType(): int
    {
        return (int) DB::table('request_types')->insertGetId([
            'type_name' => 'Stage B Request Type '.uniqid('', true),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createStatus(): int
    {
        $categoryId = DB::table('lookup_categories')->insertGetId([
            'category_code' => 'STAGE_B_WORKFLOW_STATUS_'.uniqid('', true),
            'category_name' => 'Stage B Workflow Status',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('lookup_values')->insertGetId([
            'category_id' => $categoryId,
            'value_code' => 'ACTIVE',
            'label' => 'Active',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertPublication(
        int $requestTypeId,
        int $workflowId,
        int $versionId,
        ?string $supersededAt = null,
        ?int $publishedBy = null
    ): int {
        return (int) DB::table('workflow_publications')->insertGetId([
            'request_type_id' => $requestTypeId,
            'workflow_id' => $workflowId,
            'workflow_version_id' => $versionId,
            'published_by' => $publishedBy,
            'published_at' => '2026-12-19 09:00:00',
            'superseded_at' => $supersededAt,
        ]);
    }

    private function assertIndex(string $table, string $name, array $columns, bool $unique): void
    {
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

    private function assertForeignKey(
        string $table,
        array $columns,
        string $referencedTable,
        array $referencedColumns,
        string $onDelete
    ): void {
        $foreignKeys = collect(DB::select('PRAGMA foreign_key_list("'.$table.'")'))
            ->groupBy('id')
            ->map(static function ($group): array {
                $ordered = $group->sortBy('seq');
                $first = $ordered->first();

                return [
                    'columns' => $ordered->pluck('from')->map(static fn ($value): string => (string) $value)->all(),
                    'table' => (string) $first->table,
                    'referenced_columns' => $ordered->pluck('to')->map(static fn ($value): string => (string) $value)->all(),
                    'on_delete' => strtoupper((string) $first->on_delete),
                ];
            });

        $this->assertTrue(
            $foreignKeys->contains(
                fn (array $foreignKey): bool => $foreignKey['columns'] === $columns
                    && $foreignKey['table'] === $referencedTable
                    && $foreignKey['referenced_columns'] === $referencedColumns
                    && $foreignKey['on_delete'] === $onDelete
            ),
            "Missing expected foreign key on {$table}.".implode(', ', $columns).'.'
        );
    }
}
