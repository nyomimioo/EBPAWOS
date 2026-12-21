<?php

namespace Tests\Unit;

use App\Support\Database\IrreversibleMigrationPolicy;
use App\Support\Workflow\WorkflowMigration100RecoveryPlanner;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class WorkflowMigration100RecoveryPlannerTest extends TestCase
{
    private WorkflowMigration100RecoveryPlanner $planner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->planner = new WorkflowMigration100RecoveryPlanner;
    }

    public function test_schema_pin_uses_only_unanimous_historical_request_pins(): void
    {
        $decision = $this->planner->schemaPinDecision(
            7,
            null,
            [
                [
                    'request_exists' => true,
                    'request_type_id' => 7,
                    'request_form_schema_version_id' => 12,
                    'submitted_at' => '2026-01-03 12:00:00',
                ],
                [
                    'request_exists' => true,
                    'request_type_id' => 7,
                    'request_form_schema_version_id' => 12,
                    'submitted_at' => '2026-01-04 12:00:00',
                ],
            ],
            [
                12 => [
                    'request_type_id' => 7,
                    'status' => 'PUBLISHED',
                    'published_at' => '2026-01-01 12:00:00',
                ],
                13 => [
                    'request_type_id' => 7,
                    'status' => 'PUBLISHED',
                    'published_at' => '2026-01-02 12:00:00',
                ],
            ]
        );

        self::assertSame(12, $decision['schema_version_id']);
        self::assertSame('unambiguous_request_pins', $decision['reason']);
        self::assertTrue($decision['safe']);
    }

    public function test_missing_or_conflicting_historical_pins_fail_closed_without_latest_fallback(): void
    {
        $schemas = [
            12 => [
                'request_type_id' => 7,
                'status' => 'PUBLISHED',
                'published_at' => '2026-01-01 12:00:00',
            ],
            13 => [
                'request_type_id' => 7,
                'status' => 'PUBLISHED',
                'published_at' => '2026-01-02 12:00:00',
            ],
        ];

        $noInstances = $this->planner->schemaPinDecision(7, null, [], $schemas);
        self::assertNull($noInstances['schema_version_id']);
        self::assertSame('no_workflow_instances', $noInstances['reason']);

        $missingPin = $this->planner->schemaPinDecision(
            7,
            null,
            [[
                'request_type_id' => 7,
                'request_form_schema_version_id' => null,
                'submitted_at' => '2026-01-03',
            ]],
            $schemas
        );
        self::assertSame('missing_request_schema_pin', $missingPin['reason']);

        $conflictingPins = $this->planner->schemaPinDecision(
            7,
            null,
            [
                ['request_type_id' => 7, 'request_form_schema_version_id' => 12, 'submitted_at' => '2026-01-03'],
                ['request_type_id' => 7, 'request_form_schema_version_id' => 13, 'submitted_at' => '2026-01-04'],
            ],
            $schemas
        );
        self::assertSame('conflicting_request_schema_pins', $conflictingPins['reason']);
        self::assertNull($conflictingPins['schema_version_id']);
    }

    public function test_valid_existing_pin_without_workflow_instances_is_preserved(): void
    {
        $decision = $this->planner->schemaPinDecision(
            7,
            12,
            [],
            [
                12 => [
                    'request_type_id' => 7,
                    'status' => 'PUBLISHED',
                    'published_at' => '2026-01-01 12:00:00',
                ],
                13 => [
                    'request_type_id' => 7,
                    'status' => 'PUBLISHED',
                    'published_at' => '2026-02-01 12:00:00',
                ],
            ]
        );

        self::assertSame(12, $decision['schema_version_id']);
        self::assertSame('existing_valid_pin', $decision['reason']);
        self::assertTrue($decision['safe']);
    }

    public function test_invalid_existing_pins_without_workflow_instances_fail_closed(): void
    {
        $cases = [
            [
                [],
                'schema_version_missing',
            ],
            [
                [
                    12 => [
                        'request_type_id' => 7,
                        'status' => 'DRAFT',
                        'published_at' => '2026-01-01 12:00:00',
                    ],
                ],
                'schema_not_published',
            ],
            [
                [
                    12 => [
                        'request_type_id' => 8,
                        'status' => 'PUBLISHED',
                        'published_at' => '2026-01-01 12:00:00',
                    ],
                ],
                'schema_request_type_mismatch',
            ],
            [
                [
                    12 => [
                        'request_type_id' => 7,
                        'status' => 'PUBLISHED',
                        'published_at' => null,
                    ],
                ],
                'schema_publication_time_missing',
            ],
        ];

        foreach ($cases as [$schemaVersions, $reason]) {
            $decision = $this->planner->schemaPinDecision(
                7,
                12,
                [],
                $schemaVersions
            );

            self::assertFalse($decision['safe']);
            self::assertSame($reason, $decision['reason']);
            self::assertNull($decision['schema_version_id']);
        }
    }

    public function test_schema_pin_rejects_cross_type_and_submission_before_publication(): void
    {
        $schemas = [
            12 => [
                'request_type_id' => 8,
                'status' => 'PUBLISHED',
                'published_at' => '2026-01-02 12:00:00',
            ],
        ];
        $crossType = $this->planner->schemaPinDecision(
            7,
            null,
            [[
                'request_type_id' => 7,
                'request_form_schema_version_id' => 12,
                'submitted_at' => '2026-01-03',
            ]],
            $schemas
        );
        self::assertSame('schema_request_type_mismatch', $crossType['reason']);

        $schemas[12]['request_type_id'] = 7;
        $beforePublication = $this->planner->schemaPinDecision(
            7,
            null,
            [[
                'request_type_id' => 7,
                'request_form_schema_version_id' => 12,
                'submitted_at' => '2026-01-01 12:00:00',
            ]],
            $schemas
        );
        self::assertSame('schema_published_after_submission', $beforePublication['reason']);
    }

    public function test_valid_existing_schema_pin_is_preserved_and_conflicts_are_rejected(): void
    {
        $schemas = [
            12 => [
                'request_type_id' => 7,
                'status' => 'PUBLISHED',
                'published_at' => '2026-01-01 12:00:00',
            ],
        ];
        $existing = $this->planner->schemaPinDecision(
            7,
            12,
            [[
                'request_type_id' => 7,
                'request_form_schema_version_id' => 12,
                'submitted_at' => '2026-01-03 12:00:00',
            ]],
            $schemas
        );
        self::assertSame(12, $existing['schema_version_id']);
        self::assertSame('existing_valid_pin', $existing['reason']);

        $conflict = $this->planner->schemaPinDecision(
            7,
            12,
            [[
                'request_type_id' => 7,
                'request_form_schema_version_id' => 13,
                'submitted_at' => '2026-01-03',
            ]],
            $schemas
        );
        self::assertFalse($conflict['safe']);
        self::assertSame('existing_pin_conflicts_with_request', $conflict['reason']);
    }

    public function test_existing_pin_requires_every_request_to_have_a_matching_schema_pin(): void
    {
        $schemaVersions = [
            12 => [
                'request_type_id' => 7,
                'status' => 'PUBLISHED',
                'published_at' => '2026-01-01 12:00:00',
            ],
            13 => [
                'request_type_id' => 7,
                'status' => 'PUBLISHED',
                'published_at' => '2026-01-01 12:00:00',
            ],
        ];

        $missing = $this->planner->schemaPinDecision(
            7,
            12,
            [[
                'request_type_id' => 7,
                'request_form_schema_version_id' => null,
                'submitted_at' => '2026-01-03 12:00:00',
            ]],
            $schemaVersions
        );
        self::assertSame('missing_request_schema_pin', $missing['reason']);

        $mixed = $this->planner->schemaPinDecision(
            7,
            12,
            [
                [
                    'request_type_id' => 7,
                    'request_form_schema_version_id' => 12,
                    'submitted_at' => '2026-01-03 12:00:00',
                ],
                [
                    'request_type_id' => 7,
                    'request_form_schema_version_id' => 13,
                    'submitted_at' => '2026-01-04 12:00:00',
                ],
            ],
            $schemaVersions
        );
        self::assertSame('conflicting_request_schema_pins', $mixed['reason']);
    }

    public function test_schema_pin_requires_a_non_null_matching_request_type(): void
    {
        $schemaVersions = [
            12 => [
                'request_type_id' => 7,
                'status' => 'PUBLISHED',
                'published_at' => '2026-01-01 12:00:00',
            ],
        ];

        $missing = $this->planner->schemaPinDecision(
            7,
            12,
            [[
                'request_type_id' => null,
                'request_form_schema_version_id' => 12,
                'submitted_at' => '2026-01-03 12:00:00',
            ]],
            $schemaVersions
        );
        self::assertSame('request_type_id_missing', $missing['reason']);

        $mismatch = $this->planner->schemaPinDecision(
            7,
            12,
            [[
                'request_type_id' => 8,
                'request_form_schema_version_id' => 12,
                'submitted_at' => '2026-01-03 12:00:00',
            ]],
            $schemaVersions
        );
        self::assertSame('request_type_mismatch', $mismatch['reason']);
    }

    public function test_missing_workflow_request_type_is_not_classified_as_safe(): void
    {
        $decision = $this->planner->schemaPinDecision(null, 12, [], [
            12 => [
                'request_type_id' => 7,
                'status' => 'PUBLISHED',
                'published_at' => '2026-01-01 12:00:00',
            ],
        ]);

        self::assertFalse($decision['safe']);
        self::assertSame('workflow_request_type_missing', $decision['reason']);
    }

    public function test_existing_pin_requires_submission_timestamp_and_prior_publication(): void
    {
        $schemaVersions = [
            12 => [
                'request_type_id' => 7,
                'status' => 'PUBLISHED',
                'published_at' => '2026-01-02 12:00:00',
            ],
        ];
        $request = [
            'request_type_id' => 7,
            'request_form_schema_version_id' => 12,
        ];

        $missingTimestamp = $this->planner->schemaPinDecision(
            7,
            12,
            [$request],
            $schemaVersions
        );
        self::assertSame('request_submission_timestamp_missing', $missingTimestamp['reason']);

        $publishedLater = $this->planner->schemaPinDecision(
            7,
            12,
            [$request + ['submitted_at' => '2026-01-01 12:00:00']],
            $schemaVersions
        );
        self::assertSame('schema_published_after_submission', $publishedLater['reason']);
    }

    public function test_existing_pin_requires_a_published_schema_for_the_same_request_type(): void
    {
        $request = [[
            'request_type_id' => 7,
            'request_form_schema_version_id' => 12,
            'submitted_at' => '2026-01-03 12:00:00',
        ]];

        $missing = $this->planner->schemaPinDecision(7, 12, $request, []);
        self::assertSame('schema_version_missing', $missing['reason']);

        $draft = $this->planner->schemaPinDecision(
            7,
            12,
            $request,
            [12 => [
                'request_type_id' => 7,
                'status' => 'DRAFT',
                'published_at' => '2026-01-01 12:00:00',
            ]]
        );
        self::assertSame('schema_not_published', $draft['reason']);

        $wrongType = $this->planner->schemaPinDecision(
            7,
            12,
            $request,
            [12 => [
                'request_type_id' => 8,
                'status' => 'PUBLISHED',
                'published_at' => '2026-01-01 12:00:00',
            ]]
        );
        self::assertSame('schema_request_type_mismatch', $wrongType['reason']);
    }

    public function test_route_backfill_preserves_existing_assignments_and_is_idempotent(): void
    {
        $routes = [
            [
                'id' => 20,
                'workflow_version_id' => 5,
                'route_key' => 'legacy_default',
                'route_name' => 'Default Route',
                'is_default' => 1,
                'is_active' => 1,
            ],
            [
                'id' => 21,
                'workflow_version_id' => 5,
                'route_key' => 'finance',
                'route_name' => 'Finance Review',
                'is_default' => 0,
                'is_active' => 1,
            ],
        ];
        $steps = [
            ['id' => 1, 'step_order' => 1, 'approval_route_id' => 21, 'route_step_order' => 1],
            ['id' => 2, 'step_order' => 2, 'approval_route_id' => 20, 'route_step_order' => 1],
        ];
        $rules = [
            ['id' => 9, 'target_approval_route_id' => 21, 'target_workflow_version_id' => 73],
            ['id' => 10, 'target_approval_route_id' => null, 'target_workflow_version_id' => 74],
        ];

        $plan = $this->planner->routePlan(5, $routes, $steps, $rules);
        self::assertSame([], $plan['errors']);
        self::assertSame([], $plan['step_updates']);
        self::assertSame(
            [['id' => 10, 'target_approval_route_id' => 20]],
            $plan['rule_updates']
        );
        self::assertSame(73, $rules[0]['target_workflow_version_id']);
        self::assertSame(74, $rules[1]['target_workflow_version_id']);

        $rules[1]['target_approval_route_id'] = 20;
        $retry = $this->planner->routePlan(5, $routes, $steps, $rules);
        self::assertSame([], $retry['errors']);
        self::assertSame([], $retry['step_updates']);
        self::assertSame([], $retry['rule_updates']);
    }

    public function test_conflicting_route_and_condition_group_partial_states_fail_closed(): void
    {
        $routePlan = $this->planner->routePlan(
            5,
            [[
                'id' => 20,
                'workflow_version_id' => 6,
                'route_key' => 'legacy_default',
                'route_name' => 'Default Route',
                'is_default' => 1,
                'is_active' => 1,
            ]],
            [['id' => 1, 'step_order' => 1, 'approval_route_id' => 20, 'route_step_order' => 1]],
            []
        );
        self::assertNotEmpty($routePlan['errors']);

        $groupPlan = $this->planner->conditionGroupPlan(
            9,
            [[
                'id' => 30,
                'workflow_rule_id' => 9,
                'group_order' => 1,
            ]],
            [
                ['id' => 41, 'workflow_rule_id' => 9, 'condition_group_id' => 30],
                ['id' => 42, 'workflow_rule_id' => 9, 'condition_group_id' => null],
            ]
        );
        self::assertNotEmpty($groupPlan['errors']);
        self::assertSame([], $groupPlan['condition_updates']);
    }

    public function test_existing_condition_group_associations_are_preserved_on_retry(): void
    {
        $plan = $this->planner->conditionGroupPlan(
            9,
            [
                ['id' => 30, 'workflow_rule_id' => 9, 'group_order' => 1],
                ['id' => 31, 'workflow_rule_id' => 9, 'group_order' => 2],
            ],
            [
                ['id' => 41, 'workflow_rule_id' => 9, 'condition_group_id' => 30],
                ['id' => 42, 'workflow_rule_id' => 9, 'condition_group_id' => 31],
            ]
        );

        self::assertSame([], $plan['errors']);
        self::assertSame([], $plan['condition_updates']);
        self::assertNull($plan['create_group_order']);
    }

    public function test_invalid_legacy_step_orders_are_reported(): void
    {
        $plan = $this->planner->routePlan(
            5,
            [[
                'id' => 20,
                'workflow_version_id' => 5,
                'route_key' => 'legacy_default',
                'route_name' => 'Default Route',
                'is_default' => 1,
                'is_active' => 1,
            ]],
            [['id' => 1, 'step_order' => 0, 'approval_route_id' => null, 'route_step_order' => null]],
            []
        );

        self::assertStringContainsString('non-positive legacy step_order', implode(' ', $plan['errors']));
    }

    public function test_route_orders_must_be_continuous_and_groups_without_conditions_are_conflicts(): void
    {
        $routePlan = $this->planner->routePlan(
            5,
            [[
                'id' => 20,
                'workflow_version_id' => 5,
                'route_key' => 'legacy_default',
                'route_name' => 'Default Route',
                'is_default' => 1,
                'is_active' => 1,
            ]],
            [
                ['id' => 1, 'step_order' => 1, 'approval_route_id' => 20, 'route_step_order' => 1],
                ['id' => 2, 'step_order' => 2, 'approval_route_id' => 20, 'route_step_order' => 3],
            ],
            []
        );
        self::assertStringContainsString('non-contiguous', implode(' ', $routePlan['errors']));

        $groupPlan = $this->planner->conditionGroupPlan(
            9,
            [['id' => 30, 'workflow_rule_id' => 9, 'group_order' => 1]],
            []
        );
        self::assertStringContainsString('without conditions', implode(' ', $groupPlan['errors']));
    }

    public function test_route_order_rejects_non_positive_and_duplicate_values(): void
    {
        $route = [[
            'id' => 20,
            'workflow_version_id' => 5,
            'route_key' => 'legacy_default',
            'route_name' => 'Default Route',
            'is_default' => 1,
            'is_active' => 1,
        ]];
        $nonPositive = $this->planner->routePlan(
            5,
            $route,
            [['id' => 1, 'step_order' => 1, 'approval_route_id' => 20, 'route_step_order' => 0]],
            []
        );
        self::assertStringContainsString('non-positive route_step_order', implode(' ', $nonPositive['errors']));

        $duplicate = $this->planner->routePlan(
            5,
            $route,
            [
                ['id' => 1, 'step_order' => 1, 'approval_route_id' => 20, 'route_step_order' => 1],
                ['id' => 2, 'step_order' => 2, 'approval_route_id' => 20, 'route_step_order' => 1],
            ],
            []
        );
        self::assertStringContainsString('duplicate route_step_order', implode(' ', $duplicate['errors']));
    }

    public function test_index_and_foreign_key_checks_accept_equivalent_definitions_but_reject_conflicts(): void
    {
        $equivalentIndex = [[
            'name' => 'operator_created_name',
            'columns' => ['workflow_version_id', 'route_key'],
            'unique' => true,
            'type' => 'BTREE',
            'has_prefix' => false,
            'partial' => false,
            'descending' => false,
        ]];
        self::assertSame(
            'present',
            $this->planner->indexDisposition(
                $equivalentIndex,
                'approval_routes_version_key_uq',
                ['workflow_version_id', 'route_key'],
                true
            )
        );

        $this->expectException(RuntimeException::class);
        $this->planner->indexDisposition(
            [[
                'name' => 'approval_routes_version_key_uq',
                'columns' => ['route_key'],
                'unique' => true,
                'type' => 'BTREE',
            ]],
            'approval_routes_version_key_uq',
            ['workflow_version_id', 'route_key'],
            true
        );
    }

    public function test_foreign_key_check_requires_matching_schema_when_expected(): void
    {
        $foreignKey = [
            'name' => 'operator_created_fk',
            'columns' => ['request_form_schema_version_id'],
            'foreign_schema' => 'ebpawos_phase2c_preflight',
            'foreign_table' => 'request_form_schema_versions',
            'foreign_columns' => ['id'],
            'on_delete' => 'RESTRICT',
            'on_update' => 'NO ACTION',
        ];

        self::assertSame(
            'present',
            $this->planner->foreignKeyDisposition(
                [$foreignKey],
                'workflow_versions_rfs_version_fk',
                ['request_form_schema_version_id'],
                'request_form_schema_versions',
                ['id'],
                'RESTRICT',
                'ebpawos_phase2c_preflight'
            )
        );

        unset($foreignKey['foreign_schema']);
        try {
            $this->planner->foreignKeyDisposition(
                [$foreignKey],
                'workflow_versions_rfs_version_fk',
                ['request_form_schema_version_id'],
                'request_form_schema_versions',
                ['id'],
                'RESTRICT',
                'ebpawos_phase2c_preflight'
            );
            self::fail('An unknown referenced schema must not be accepted or duplicated.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('incompatible definition', $exception->getMessage());
        }

        $foreignKey['foreign_schema'] = 'another_schema';
        try {
            $this->planner->foreignKeyDisposition(
                [$foreignKey],
                'workflow_versions_rfs_version_fk',
                ['request_form_schema_version_id'],
                'request_form_schema_versions',
                ['id'],
                'RESTRICT',
                'ebpawos_phase2c_preflight'
            );
            self::fail('A foreign key to another schema must not be accepted or duplicated.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('incompatible definition', $exception->getMessage());
        }
    }

    public function test_rollback_policy_refuses_and_migration_sources_use_it(): void
    {
        try {
            IrreversibleMigrationPolicy::refuse(
                'test migration',
                'rollback would destroy business data.'
            );
            self::fail('The rollback guard must always refuse.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('intentionally irreversible', $exception->getMessage());
        }

        foreach ([
            '2026_12_20_080000_create_request_form_schema_tables.php',
            '2026_12_20_090000_add_request_form_schema_version_id_to_requests_table.php',
            '2026_12_20_100000_add_workflow_approval_routes_and_form_schema_pins.php',
        ] as $migration) {
            $source = file_get_contents(
                dirname(__DIR__, 2).'/database/migrations/'.$migration
            );
            self::assertIsString($source);
            self::assertStringContainsString('IrreversibleMigrationPolicy::refuse', $source);
        }
    }
}
