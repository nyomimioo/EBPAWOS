<?php

namespace Tests\Unit;

use App\Support\Database\MigrationSchemaRecoveryPlanner;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class MigrationSchemaRecoveryPlannerTest extends TestCase
{
    public function test_it_resumes_missing_tables_and_accepts_complete_existing_tables(): void
    {
        $planner = new MigrationSchemaRecoveryPlanner;
        $expected = [
            'id' => [
                'mysql' => 'int unsigned',
                'sqlite' => 'integer',
                'nullable' => false,
                'default' => null,
                'auto_increment' => true,
            ],
            'status' => [
                'mysql' => 'varchar(16)',
                'sqlite' => 'varchar',
                'nullable' => false,
                'default' => 'DRAFT',
            ],
        ];

        self::assertSame(
            'create',
            $planner->tableDisposition('request_form_schema_versions', false, [], $expected, 'mysql')
        );
        self::assertSame(
            'present',
            $planner->tableDisposition('request_form_schema_versions', true, [
                [
                    'name' => 'id',
                    'type' => 'int unsigned',
                    'nullable' => false,
                    'default' => null,
                    'auto_increment' => true,
                ],
                [
                    'name' => 'status',
                    'type' => 'varchar(16)',
                    'nullable' => false,
                    'default' => "'DRAFT'",
                ],
            ], $expected, 'mysql')
        );
    }

    public function test_it_rejects_partial_or_incompatible_existing_tables(): void
    {
        $planner = new MigrationSchemaRecoveryPlanner;
        $expected = [
            'id' => [
                'mysql' => 'int unsigned',
                'sqlite' => 'integer',
                'nullable' => false,
                'default' => null,
            ],
            'request_type_id' => [
                'mysql' => 'int unsigned',
                'sqlite' => 'integer',
                'nullable' => false,
                'default' => null,
            ],
        ];

        try {
            $planner->tableDisposition('request_form_schemas', true, [[
                'name' => 'id',
                'type' => 'int unsigned',
                'nullable' => false,
                'default' => null,
            ]], $expected, 'mysql');
            self::fail('An incomplete table must not be accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('incomplete', $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $planner->columnDisposition(
            'requests',
            'request_form_schema_version_id',
            [
                'type' => 'int',
                'nullable' => true,
                'default' => null,
            ],
            [
                'mysql' => 'int unsigned',
                'sqlite' => 'integer',
                'nullable' => true,
                'default' => null,
            ],
            'mysql'
        );
    }

    public function test_it_rejects_conflicting_index_and_foreign_key_definitions(): void
    {
        $planner = new MigrationSchemaRecoveryPlanner;

        try {
            $planner->indexDisposition([[
                'name' => 'requests_rfs_version_index',
                'columns' => ['request_type_id'],
                'unique' => false,
                'type' => 'BTREE',
            ]], 'requests_rfs_version_index', ['request_form_schema_version_id'], false);
            self::fail('A conflicting named index must not be accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('incompatible', $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('incompatible');
        $planner->foreignKeyDisposition([[
            'name' => 'requests_rfs_version_fk',
            'columns' => ['request_form_schema_version_id'],
            'foreign_table' => 'request_form_schema_versions',
            'foreign_columns' => ['id'],
            'on_delete' => 'CASCADE',
            'on_update' => 'NO ACTION',
            'foreign_schema' => 'isolated_copy',
        ]], 'requests_rfs_version_fk', ['request_form_schema_version_id'], 'request_form_schema_versions', ['id'], 'RESTRICT', 'isolated_copy');
    }

    public function test_it_plans_missing_090_objects_without_replacing_existing_data(): void
    {
        $planner = new MigrationSchemaRecoveryPlanner;

        self::assertSame(
            'create',
            $planner->columnDisposition(
                'requests',
                'request_form_schema_version_id',
                null,
                [
                    'mysql' => 'int unsigned',
                    'sqlite' => 'integer',
                    'nullable' => true,
                    'default' => null,
                ],
                'mysql'
            )
        );
        self::assertSame(
            'create',
            $planner->indexDisposition(
                [],
                'requests_rfs_version_index',
                ['request_form_schema_version_id'],
                false
            )
        );
        self::assertSame(
            'create',
            $planner->foreignKeyDisposition(
                [],
                'requests_rfs_version_fk',
                ['request_form_schema_version_id'],
                'request_form_schema_versions',
                ['id'],
                'RESTRICT',
                'isolated_copy'
            )
        );
    }

    public function test_sqlite_normalizes_only_boolean_integer_affinity_types(): void
    {
        $planner = new MigrationSchemaRecoveryPlanner;
        $expected = [
            'mysql' => 'tinyint(1)',
            'sqlite' => 'integer',
            'nullable' => false,
            'default' => '0',
        ];

        self::assertSame(
            'present',
            $planner->columnDisposition(
                'request_form_fields',
                'is_required',
                [
                    'type' => 'tinyint(1)',
                    'nullable' => false,
                    'default' => 0,
                ],
                $expected,
                'sqlite'
            )
        );

        foreach ([
            [
                'type' => 'tinyint(2)',
                'nullable' => false,
                'default' => 0,
            ],
            [
                'type' => 'tinyint(1)',
                'nullable' => true,
                'default' => 0,
            ],
            [
                'type' => 'tinyint(1)',
                'nullable' => false,
                'default' => 1,
            ],
        ] as $actual) {
            try {
                $planner->columnDisposition(
                    'request_form_fields',
                    'is_required',
                    $actual,
                    $expected,
                    'sqlite'
                );
                self::fail('SQLite normalization must not relax unrelated column types or properties.');
            } catch (RuntimeException) {
                // Expected: the tested definition is not safely equivalent.
            }
        }

        try {
            $planner->columnDisposition(
                'request_form_schema_versions',
                'id',
                [
                    'type' => 'tinyint(1)',
                    'nullable' => false,
                    'default' => null,
                ],
                [
                    'mysql' => 'int unsigned',
                    'sqlite' => 'integer',
                    'nullable' => false,
                    'default' => null,
                ],
                'sqlite'
            );
            self::fail('Integer affinity normalization must be limited to boolean columns.');
        } catch (RuntimeException) {
            // Expected: this is an integer key, not a boolean field.
        }

        try {
            $planner->columnDisposition(
                'request_form_fields',
                'is_required',
                [
                    'type' => 'tinyint(1)',
                    'nullable' => false,
                    'default' => 0,
                ],
                [
                    'mysql' => 'integer',
                    'sqlite' => 'integer',
                    'nullable' => false,
                    'default' => '0',
                ],
                'mysql'
            );
            self::fail('MySQL type validation must remain exact.');
        } catch (RuntimeException) {
            // Expected: SQLite normalization does not apply to MySQL.
        }
    }
}
