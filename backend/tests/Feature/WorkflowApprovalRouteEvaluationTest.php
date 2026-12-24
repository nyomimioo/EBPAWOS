<?php

namespace Tests\Feature;

use App\Contracts\WorkflowVersionServiceInterface;
use App\Contracts\WorkflowStepServiceInterface;
use App\Models\Request as EmployeeRequest;
use App\Models\RequestFormField;
use App\Models\RequestType;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\WorkflowConditionDefinitionValidator;
use App\Services\WorkflowRuleEvaluatorService;
use App\Services\WorkflowReleaseResolver;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use App\Support\Workflow\WorkflowConditionOperatorRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSystemMessageFixtures;
use Tests\TestCase;

class WorkflowApprovalRouteEvaluationTest extends TestCase
{
    use CreatesSystemMessageFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        $this->createSchema();
        $this->createSystemMessageFixtures();
        $this->seedBaseRecords();
    }

    public function test_priority_and_or_condition_groups_select_the_first_matching_route(): void
    {
        $firstRule = $this->createRule(1, 2);
        $firstGroup = $this->createGroup($firstRule, 1);
        $this->createCondition($firstRule, $firstGroup, 'title', 'CONTAINS', 'grant');
        $this->createCondition($firstRule, $firstGroup, 'amount', 'BETWEEN', '10', '20');

        $secondGroup = $this->createGroup($firstRule, 2);
        $this->createCondition($firstRule, $secondGroup, 'category', 'EQUALS', 'hardware');

        $secondRule = $this->createRule(2, 3);
        $secondGroup = $this->createGroup($secondRule, 1);
        $this->createCondition($secondRule, $secondGroup, 'title', 'CONTAINS', 'grant');

        $request = $this->request([
            'title' => 'GRANT REQUEST',
            'amount' => '20',
            'category' => 'software',
        ]);

        $route = $this->evaluator()->resolveApprovalRoute(
            $request,
            $this->workflowVersion()
        );

        $this->assertSame(2, (int) $route->id);
    }

    public function test_nonmatching_and_missing_values_use_the_default_route(): void
    {
        $rule = $this->createRule(1, 2);
        $group = $this->createGroup($rule, 1);
        $this->createCondition($rule, $group, 'title', 'CONTAINS', 'grant');

        $route = $this->evaluator()->resolveApprovalRoute(
            $this->request([]),
            $this->workflowVersion()
        );

        $this->assertSame(1, (int) $route->id);
    }

    public function test_and_conditions_and_inclusive_date_and_time_ranges_are_enforced(): void
    {
        $rule = $this->createRule(1, 2);
        $group = $this->createGroup($rule, 1);
        $this->createCondition($rule, $group, 'title', 'CONTAINS', 'grant');
        $this->createCondition($rule, $group, 'amount', 'BETWEEN', '10', '20');
        $this->createCondition($rule, $group, 'date', 'BETWEEN', '2026-01-15', '2026-01-20');
        $this->createCondition($rule, $group, 'time', 'BETWEEN', '12:00', '13:00');

        $matchingData = [
            'title' => 'grant request',
            'amount' => '20',
            'date' => '2026-01-20',
            'time' => '13:00',
        ];
        $matchingRoute = $this->evaluator()->resolveApprovalRoute(
            $this->request($matchingData),
            $this->workflowVersion()
        );
        $this->assertSame(2, (int) $matchingRoute->id);

        $matchingData['amount'] = '21';
        $nonmatchingRoute = $this->evaluator()->resolveApprovalRoute(
            $this->request($matchingData),
            $this->workflowVersion()
        );
        $this->assertSame(1, (int) $nonmatchingRoute->id);
    }

    public function test_unsupported_dropdown_operators_do_not_match_a_rule(): void
    {
        $rule = $this->createRule(1, 2);
        $group = $this->createGroup($rule, 1);
        $this->createCondition($rule, $group, 'category', 'CONTAINS', 'soft');

        $route = $this->evaluator()->resolveApprovalRoute(
            $this->request(['category' => 'software']),
            $this->workflowVersion()
        );

        $this->assertSame(1, (int) $route->id);
    }

    public function test_leave_routes_use_submitter_role_and_inclusive_employee_duration_bands(): void
    {
        DB::table('request_types')->where('id', 1)->update(['type_name' => 'Leave Request']);
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
        });
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'Employee/Requester'],
            ['id' => 2, 'role_name' => 'Department Manager'],
            ['id' => 3, 'role_name' => 'HR Officer'],
            ['id' => 4, 'role_name' => 'Finance Officer'],
            ['id' => 5, 'role_name' => 'IT Officer'],
            ['id' => 6, 'role_name' => 'Final Approver'],
        ]);

        foreach ([
            ['start_date', 'date', 'INPUT', null, null],
            ['end_date', 'date', 'INPUT', null, null],
            [
                'duration_days',
                'integer',
                'COMPUTED',
                'date_duration_days',
                json_encode(['start_field' => 'start_date', 'end_field' => 'end_date']),
            ],
        ] as [$key, $type, $source, $calculator, $configuration]) {
            DB::table('request_form_fields')->insert([
                'request_form_schema_version_id' => 1,
                'field_key' => $key,
                'label' => ucfirst(str_replace('_', ' ', $key)),
                'field_type' => $type,
                'sort_order' => 10,
                'is_required' => true,
                'is_conditionable' => true,
                'source' => $source,
                'calculator_key' => $calculator,
                'validation_config' => $configuration,
            ]);
        }

        $routes = [];
        foreach ([
            'employee-short' => ['Department Manager'],
            'employee-long' => ['Department Manager', 'HR Officer'],
            'manager-own' => ['Final Approver'],
            'hr-own' => ['Final Approver'],
            'finance-own' => ['Final Approver'],
            'it-own' => ['Final Approver'],
        ] as $routeKey => $stepRoles) {
            $routeId = (int) DB::table('approval_routes')->insertGetId([
                'workflow_version_id' => 1,
                'route_key' => $routeKey,
                'route_name' => $routeKey,
                'is_default' => false,
                'is_active' => true,
            ]);
            $routes[$routeKey] = $routeId;
            foreach ($stepRoles as $index => $roleName) {
                DB::table('workflow_steps')->insert([
                    'workflow_version_id' => 1,
                    'approval_route_id' => $routeId,
                    'route_step_order' => $index + 1,
                    'step_order' => 10 + $index,
                    'step_name' => $roleName,
                    'assignee_type' => 'ROLE',
                    'assigned_role_id' => DB::table('roles')
                        ->where('role_name', $roleName)
                        ->value('id'),
                ]);
            }
        }

        $durationFieldId = DB::table('request_form_fields')
            ->where('field_key', 'duration_days')
            ->value('id');
        foreach ([
            [1, $routes['employee-short'], 'Employee/Requester', 'BETWEEN', '1', '3'],
            [2, $routes['employee-long'], 'Employee/Requester', 'GREATER_THAN', '3', null],
            [3, $routes['manager-own'], 'Department Manager', null, null, null],
            [4, $routes['hr-own'], 'HR Officer', null, null, null],
            [5, $routes['finance-own'], 'Finance Officer', null, null, null],
            [6, $routes['it-own'], 'IT Officer', null, null, null],
        ] as [$priority, $routeId, $roleName, $durationOperator, $durationFrom, $durationTo]) {
            $ruleId = $this->createRule($priority, $routeId);
            $groupId = $this->createGroup($ruleId, 1);
            DB::table('workflow_rule_conditions')->insert([
                'workflow_rule_id' => $ruleId,
                'condition_group_id' => $groupId,
                'request_form_field_id' => null,
                'condition_order' => 1,
                'field_key' => 'requester_role',
                'operator' => 'EQUALS',
                'condition_value' => $roleName,
            ]);
            if ($durationOperator !== null) {
                DB::table('workflow_rule_conditions')->insert([
                    'workflow_rule_id' => $ruleId,
                    'condition_group_id' => $groupId,
                    'request_form_field_id' => $durationFieldId,
                    'condition_order' => 2,
                    'field_key' => 'duration_days',
                    'operator' => $durationOperator,
                    'condition_value' => $durationFrom,
                    'condition_value_to' => $durationTo,
                ]);
            }
        }

        $routeFor = function (int $roleId, int $durationDays): int {
            $request = $this->request([
                'start_date' => '2026-12-01',
                'end_date' => date('Y-m-d', strtotime('2026-12-01 +'.($durationDays - 1).' days')),
            ], $roleId);

            $route = $this->evaluator()->resolveApprovalRoute(
                $request,
                $this->workflowVersion()
            );

            return (int) $route->id;
        };

        $this->assertSame($routes['employee-short'], $routeFor(1, 1));
        $this->assertSame($routes['employee-short'], $routeFor(1, 3));
        $this->assertSame($routes['employee-long'], $routeFor(1, 4));
        $this->assertSame($routes['manager-own'], $routeFor(2, 1));
        $this->assertSame($routes['hr-own'], $routeFor(3, 1));
        $this->assertSame($routes['finance-own'], $routeFor(4, 1));
        $this->assertSame($routes['it-own'], $routeFor(5, 1));
        $routeRoles = fn (int $routeId): array => DB::table('workflow_steps as steps')
            ->join('roles', 'roles.id', '=', 'steps.assigned_role_id')
            ->where('steps.approval_route_id', $routeId)
            ->orderBy('steps.route_step_order')
            ->pluck('roles.role_name')
            ->all();
        $this->assertSame(['Department Manager'], $routeRoles($routes['employee-short']));
        $this->assertSame(
            ['Department Manager', 'HR Officer'],
            $routeRoles($routes['employee-long'])
        );
        $this->assertSame(['Final Approver'], $routeRoles($routes['manager-own']));
        $this->assertSame(['Final Approver'], $routeRoles($routes['hr-own']));
        $this->assertSame(['Final Approver'], $routeRoles($routes['finance-own']));
        $this->assertSame(['Final Approver'], $routeRoles($routes['it-own']));

        $missingRoleRequest = $this->request([
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-01',
        ]);
        $this->expectException(\RuntimeException::class);
        $this->evaluator()->resolveApprovalRoute($missingRoleRequest, $this->workflowVersion());
    }

    public function test_operator_registry_covers_configured_form_field_types(): void
    {
        $registry = app(WorkflowConditionOperatorRegistry::class);
        $expectedOperators = [
            'text' => ['NOT_CONTAINS', 'IS_EMPTY', 'IS_NOT_EMPTY'],
            'textarea' => ['NOT_CONTAINS', 'IS_EMPTY'],
            'email' => ['CONTAINS', 'IS_EMPTY'],
            'integer' => ['GREATER_THAN_OR_EQUAL', 'LESS_THAN_OR_EQUAL'],
            'decimal' => ['GREATER_THAN', 'LESS_THAN'],
            'date' => ['ON', 'BEFORE', 'AFTER', 'BETWEEN'],
            'time' => ['BEFORE', 'AFTER', 'BETWEEN'],
            'select' => ['IN', 'NOT_IN'],
            'radio' => ['EQUALS', 'NOT_EQUALS'],
            'checkbox' => ['IS_SELECTED', 'IS_NOT_SELECTED', 'IS_TRUE', 'IS_FALSE', 'IN', 'NOT_IN'],
        ];

        foreach ($expectedOperators as $type => $operators) {
            $field = new RequestFormField([
                'field_type' => $type,
                'source' => 'INPUT',
                'is_conditionable' => true,
            ]);
            $registered = $registry->operatorsForField($field);
            foreach ($operators as $operator) {
                $this->assertArrayHasKey($operator, $registered, "{$type} must support {$operator}.");
            }
        }
    }

    public function test_selection_membership_uses_active_stored_option_values(): void
    {
        $inRule = $this->createRule(1, 2);
        $inGroup = $this->createGroup($inRule, 1);
        $this->createCondition(
            $inRule,
            $inGroup,
            'category',
            'IN',
            '',
            values: ['software']
        );

        $notInRule = $this->createRule(2, 3);
        $notInGroup = $this->createGroup($notInRule, 1);
        $this->createCondition(
            $notInRule,
            $notInGroup,
            'category',
            'NOT_IN',
            '',
            values: ['software']
        );

        $this->assertSame(
            2,
            (int) $this->evaluator()->resolveApprovalRoute(
                $this->request(['category' => 'software']),
                $this->workflowVersion()
            )->id
        );
        $this->assertSame(
            3,
            (int) $this->evaluator()->resolveApprovalRoute(
                $this->request(['category' => 'hardware']),
                $this->workflowVersion()
            )->id
        );
        $this->assertSame(
            1,
            (int) $this->evaluator()->resolveApprovalRoute(
                $this->request(['category' => 'retired']),
                $this->workflowVersion()
            )->id
        );
    }

    public function test_dynamic_travel_conditions_use_and_groups_with_or_alternatives(): void
    {
        DB::table('request_types')
            ->where('id', 1)
            ->update(['type_name' => 'Travel Request']);
        foreach ([
            ['destination', 'Destination', 'text'],
            ['travel_date', 'Travel Date', 'date'],
            ['request_reason', 'Request Reason', 'select'],
            ['estimated_cost', 'Estimated Cost', 'decimal'],
            ['purpose', 'Purpose', 'textarea'],
        ] as $index => [$key, $label, $type]) {
            DB::table('request_form_fields')->insert([
                'request_form_schema_version_id' => 1,
                'field_key' => $key,
                'label' => $label,
                'field_type' => $type,
                'sort_order' => $index + 7,
                'is_required' => true,
                'is_conditionable' => true,
                'source' => 'INPUT',
            ]);
        }

        $reasonId = DB::table('request_form_fields')
            ->where('field_key', 'request_reason')
            ->value('id');
        foreach ([
            ['normal', 'Normal'],
            ['urgent', 'Urgent'],
            ['emergency', 'Emergency'],
            ['other', 'Other'],
        ] as $index => [$value, $label]) {
            DB::table('request_form_field_options')->insert([
                'request_form_field_id' => $reasonId,
                'option_value' => $value,
                'label' => $label,
                'sort_order' => $index + 1,
                'is_active' => true,
            ]);
        }

        $rule = $this->createRule(1, 2);
        $andGroup = $this->createGroup($rule, 1);
        $this->createCondition($rule, $andGroup, 'request_reason', 'EQUALS', 'emergency');
        $this->createCondition($rule, $andGroup, 'estimated_cost', 'GREATER_THAN', '100000');

        $orGroup = $this->createGroup($rule, 2);
        $this->createCondition($rule, $orGroup, 'request_reason', 'EQUALS', 'urgent');

        $matchingEmergency = $this->evaluator()->resolveApprovalRoute(
            $this->request([
                'request_reason' => 'emergency',
                'estimated_cost' => '100001',
            ]),
            $this->workflowVersion()
        );
        $nonmatchingEmergency = $this->evaluator()->resolveApprovalRoute(
            $this->request([
                'request_reason' => 'emergency',
                'estimated_cost' => '100000',
            ]),
            $this->workflowVersion()
        );
        $matchingUrgentAlternative = $this->evaluator()->resolveApprovalRoute(
            $this->request([
                'request_reason' => 'urgent',
                'estimated_cost' => '50000',
            ]),
            $this->workflowVersion()
        );

        $this->assertSame(2, (int) $matchingEmergency->id);
        $this->assertSame(1, (int) $nonmatchingEmergency->id);
        $this->assertSame(2, (int) $matchingUrgentAlternative->id);
    }

    public function test_travel_type_equals_conditions_select_domestic_international_and_other_routes(): void
    {
        DB::table('request_types')
            ->where('id', 1)
            ->update(['type_name' => 'Travel Request']);
        $fieldId = DB::table('request_form_fields')->insertGetId([
            'request_form_schema_version_id' => 1,
            'field_key' => 'travel_type',
            'label' => 'Travel Type',
            'field_type' => 'select',
            'sort_order' => 7,
            'is_required' => true,
            'is_conditionable' => true,
            'source' => 'INPUT',
        ]);
        DB::table('request_form_field_options')->insert([
            [
                'request_form_field_id' => $fieldId,
                'option_value' => 'domestic',
                'label' => 'Domestic',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'request_form_field_id' => $fieldId,
                'option_value' => 'international',
                'label' => 'International',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'request_form_field_id' => $fieldId,
                'option_value' => 'other',
                'label' => 'Other',
                'sort_order' => 3,
                'is_active' => true,
            ],
        ]);
        $otherRouteId = (int) DB::table('approval_routes')->insertGetId([
            'workflow_version_id' => 1,
            'route_key' => 'other-travel',
            'route_name' => 'Other Travel',
            'is_default' => false,
            'is_active' => true,
        ]);

        foreach ([
            [1, 2, 'domestic'],
            [2, 3, 'international'],
            [3, $otherRouteId, 'other'],
        ] as [$priority, $routeId, $value]) {
            $ruleId = $this->createRule($priority, $routeId);
            $groupId = $this->createGroup($ruleId, 1);
            $this->createCondition(
                $ruleId,
                $groupId,
                'travel_type',
                'EQUALS',
                $value
            );
        }

        foreach ([
            ['domestic', 2],
            ['international', 3],
            ['other', $otherRouteId],
            ['unlisted', 1],
        ] as [$value, $expectedRouteId]) {
            $route = $this->evaluator()->resolveApprovalRoute(
                $this->request(['travel_type' => $value]),
                $this->workflowVersion()
            );
            $this->assertSame((int) $expectedRouteId, (int) $route->id);
        }
    }

    public function test_empty_and_not_contains_operators_handle_missing_values_safely(): void
    {
        $textRule = $this->createRule(1, 2);
        $textGroup = $this->createGroup($textRule, 1);
        $this->createCondition($textRule, $textGroup, 'title', 'NOT_CONTAINS', 'urgent');

        $emptyRule = $this->createRule(2, 3);
        $emptyGroup = $this->createGroup($emptyRule, 1);
        $this->createCondition($emptyRule, $emptyGroup, 'title', 'IS_EMPTY', '');

        $this->assertSame(
            2,
            (int) $this->evaluator()->resolveApprovalRoute(
                $this->request(['title' => 'Routine travel']),
                $this->workflowVersion()
            )->id
        );
        $this->assertSame(
            3,
            (int) $this->evaluator()->resolveApprovalRoute(
                $this->request([]),
                $this->workflowVersion()
            )->id
        );
        $this->assertSame(
            1,
            (int) $this->evaluator()->resolveApprovalRoute(
                $this->request(['title' => 'Urgent travel']),
                $this->workflowVersion()
            )->id
        );
    }

    public function test_condition_value_validation_rejects_incompatible_operators_and_inactive_options(): void
    {
        $selectField = RequestFormField::query()
            ->where('field_key', 'category')
            ->with('options')
            ->firstOrFail();
        $validator = app(WorkflowConditionDefinitionValidator::class);

        $validated = $validator->validate($selectField, [
            'operator' => 'IN',
            'condition_values' => ['hardware', 'software'],
        ]);
        $this->assertSame(['hardware', 'software'], $validated['condition_values']);

        try {
            $validator->validate($selectField, [
                'operator' => 'IN',
                'condition_values' => ['retired'],
            ]);
            $this->fail('An inactive option was accepted as a condition value.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('condition_values.0', $exception->errors());
        }

        try {
            $validator->validate($selectField, [
                'operator' => 'GREATER_THAN',
                'condition_value' => '100',
            ]);
            $this->fail('An incompatible operator was accepted.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('operator', $exception->errors());
        }
    }

    public function test_false_checkbox_and_canonical_active_option_values_are_supported(): void
    {
        $rule = $this->createRule(1, 2);
        $group = $this->createGroup($rule, 1);
        $this->createCondition($rule, $group, 'consent', 'EQUALS', 'false');
        $this->createCondition($rule, $group, 'category', 'EQUALS', 'software');

        $route = $this->evaluator()->resolveApprovalRoute(
            $this->request([
                'consent' => false,
                'category' => 'software',
            ]),
            $this->workflowVersion()
        );
        $this->assertSame(2, (int) $route->id);

        $routeForInactiveOption = $this->evaluator()->resolveApprovalRoute(
            $this->request([
                'consent' => false,
                'category' => 'retired',
            ]),
            $this->workflowVersion()
        );
        $this->assertSame(1, (int) $routeForInactiveOption->id);
    }

    public function test_configured_computed_date_duration_routes_at_the_five_day_boundary(): void
    {
        foreach ([
            ['start_date', 'Start date', 'date', 7, 'INPUT', null],
            ['end_date', 'End date', 'date', 8, 'INPUT', null],
            [
                'leave_duration_days',
                'Leave duration',
                'integer',
                9,
                'COMPUTED',
                json_encode([
                    'start_field' => 'start_date',
                    'end_field' => 'end_date',
                ]),
            ],
        ] as [$key, $label, $type, $order, $source, $configuration]) {
            DB::table('request_form_fields')->insert([
                'request_form_schema_version_id' => 1,
                'field_key' => $key,
                'label' => $label,
                'field_type' => $type,
                'sort_order' => $order,
                'is_required' => false,
                'is_conditionable' => $source === 'COMPUTED',
                'source' => $source,
                'calculator_key' => $source === 'COMPUTED'
                    ? 'date_duration_days'
                    : null,
                'validation_config' => $configuration,
            ]);
        }

        $withinLimitRule = $this->createRule(1, 2);
        $withinLimitGroup = $this->createGroup($withinLimitRule, 1);
        $this->createCondition(
            $withinLimitRule,
            $withinLimitGroup,
            'leave_duration_days',
            'LESS_THAN_OR_EQUAL',
            '5'
        );

        $overLimitRule = $this->createRule(2, 3);
        $overLimitGroup = $this->createGroup($overLimitRule, 1);
        $this->createCondition(
            $overLimitRule,
            $overLimitGroup,
            'leave_duration_days',
            'GREATER_THAN',
            '5'
        );

        $withinLimitRoute = $this->evaluator()->resolveApprovalRoute(
            $this->request([
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-05',
            ]),
            $this->workflowVersion()
        );
        $overLimitRoute = $this->evaluator()->resolveApprovalRoute(
            $this->request([
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-06',
            ]),
            $this->workflowVersion()
        );

        $this->assertSame(2, (int) $withinLimitRoute->id);
        $this->assertSame(3, (int) $overLimitRoute->id);
    }

    public function test_admin_configured_short_and_long_leave_rules_use_the_default_fallback(): void
    {
        foreach ([
            ['start_date', 'Start date', 'date', 7, 'INPUT', null],
            ['end_date', 'End date', 'date', 8, 'INPUT', null],
            [
                'duration_days',
                'Duration',
                'integer',
                9,
                'COMPUTED',
                json_encode([
                    'start_field' => 'start_date',
                    'end_field' => 'end_date',
                ]),
            ],
        ] as [$key, $label, $type, $order, $source, $configuration]) {
            DB::table('request_form_fields')->insert([
                'request_form_schema_version_id' => 1,
                'field_key' => $key,
                'label' => $label,
                'field_type' => $type,
                'sort_order' => $order,
                'is_required' => false,
                'is_conditionable' => $source === 'COMPUTED',
                'source' => $source,
                'calculator_key' => $source === 'COMPUTED'
                    ? 'date_duration_days'
                    : null,
                'validation_config' => $configuration,
            ]);
        }

        $shortRouteId = (int) DB::table('approval_routes')->insertGetId([
            'workflow_version_id' => 1,
            'route_key' => 'short_leave',
            'route_name' => 'Short Leave Route',
            'is_default' => false,
            'is_active' => true,
        ]);
        $shortLeaveRule = $this->createRule(1, $shortRouteId);
        $shortLeaveGroup = $this->createGroup($shortLeaveRule, 1);
        $this->createCondition(
            $shortLeaveRule,
            $shortLeaveGroup,
            'duration_days',
            'LESS_THAN_OR_EQUAL',
            '2'
        );

        $longLeaveRule = $this->createRule(2, 1);
        $longLeaveGroup = $this->createGroup($longLeaveRule, 1);
        $this->createCondition(
            $longLeaveRule,
            $longLeaveGroup,
            'duration_days',
            'GREATER_THAN',
            '2'
        );

        $shortLeaveRoute = $this->evaluator()->resolveApprovalRoute(
            $this->request([
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]),
            $this->workflowVersion()
        );
        $longLeaveRoute = $this->evaluator()->resolveApprovalRoute(
            $this->request([
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-03',
            ]),
            $this->workflowVersion()
        );
        $fallbackRoute = $this->evaluator()->resolveApprovalRoute(
            $this->request([]),
            $this->workflowVersion()
        );

        $this->assertSame($shortRouteId, (int) $shortLeaveRoute->id);
        $this->assertSame(1, (int) $longLeaveRoute->id);
        $this->assertSame(1, (int) $fallbackRoute->id);
    }

    public function test_computed_field_condition_submission_persists_its_validated_operator(): void
    {
        $fieldId = DB::table('request_form_fields')->insertGetId([
            'request_form_schema_version_id' => 1,
            'field_key' => 'duration_days',
            'label' => 'Duration Days',
            'field_type' => 'integer',
            'sort_order' => 7,
            'is_required' => false,
            'is_conditionable' => true,
            'source' => 'COMPUTED',
            'calculator_key' => 'date_duration_days',
            'validation_config' => json_encode([
                'start_field' => 'start_date',
                'end_field' => 'end_date',
            ]),
        ]);
        DB::table('request_form_fields')->insert([
            [
                'request_form_schema_version_id' => 1,
                'field_key' => 'start_date',
                'label' => 'Start Date',
                'field_type' => 'date',
                'sort_order' => 8,
                'is_required' => true,
                'is_conditionable' => true,
                'source' => 'INPUT',
            ],
            [
                'request_form_schema_version_id' => 1,
                'field_key' => 'end_date',
                'label' => 'End Date',
                'field_type' => 'date',
                'sort_order' => 9,
                'is_required' => true,
                'is_conditionable' => true,
                'source' => 'INPUT',
            ],
        ]);

        $version = $this->createDraftWorkflowVersion(1);
        $ruleId = DB::table('workflow_rules')->insertGetId([
            'workflow_version_id' => $version->id,
            'rule_name' => 'Short leave',
            'priority' => 1,
            'is_active' => true,
            'target_approval_route_id' => null,
        ]);
        $workflow = Workflow::query()->findOrFail(1);
        $rule = \App\Models\WorkflowRule::query()->findOrFail($ruleId);
        $this->authenticateWorkflowAdmin();

        $this->post(route('workflows.versions.rules.conditions.store', [
            $workflow,
            $version,
            $rule,
        ]), [
            'field_key' => 'duration_days',
            'operator' => 'LESS_THAN',
            'condition_value' => '3',
        ])
            ->assertRedirect(route('workflows.versions.rules.conditions.index', [
                $workflow,
                $version,
                $rule,
            ]))
            ->assertSessionHas('success', 'Condition created successfully.');

        $this->assertDatabaseHas('workflow_rule_conditions', [
            'workflow_rule_id' => $ruleId,
            'request_form_field_id' => $fieldId,
            'field_key' => 'duration_days',
            'operator' => 'LESS_THAN',
            'condition_value' => '3',
        ]);
    }

    public function test_active_workflow_release_keeps_its_pinned_schema_when_a_newer_schema_is_published(): void
    {
        DB::table('request_form_schema_versions')->insert([
            'id' => 2,
            'request_form_schema_id' => 1,
            'version_number' => 2,
            'status' => 'PUBLISHED',
            'published_at' => now(),
        ]);
        DB::table('workflow_rule_sets')->insert([
            'request_type_id' => 1,
            'default_workflow_version_id' => 1,
            'is_active' => true,
        ]);

        $schemaVersion = (new WorkflowReleaseResolver())
            ->publishedFormSchemaVersionFor(RequestType::query()->findOrFail(1));

        $this->assertNotNull($schemaVersion);
        $this->assertSame(1, (int) $schemaVersion->id);
    }

    public function test_release_fails_safely_for_missing_or_not_yet_published_schema_pins(): void
    {
        DB::table('workflow_versions')
            ->where('id', 1)
            ->update(['request_form_schema_version_id' => null]);

        $resolver = new WorkflowReleaseResolver;
        $this->assertNull(
            $resolver->publishedFormSchemaVersionFor(
                RequestType::query()->findOrFail(1)
            )
        );

        DB::table('workflow_versions')
            ->where('id', 1)
            ->update(['request_form_schema_version_id' => 1]);
        DB::table('request_form_schema_versions')
            ->where('id', 1)
            ->update(['published_at' => now()->addDay()]);

        $this->assertNull(
            $resolver->publishedFormSchemaVersionFor(
                RequestType::query()->findOrFail(1)
            )
        );
    }

    public function test_published_workflow_version_schema_pin_is_immutable(): void
    {
        $version = $this->workflowVersion();
        $version->request_form_schema_version_id = 999;

        try {
            $version->save();
            $this->fail('A published Workflow Version schema pin must not be changed.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        $this->assertSame(
            1,
            (int) DB::table('workflow_versions')
                ->where('id', 1)
                ->value('request_form_schema_version_id')
        );
    }

    public function test_new_workflow_version_initializes_with_the_latest_usable_published_schema(): void
    {
        DB::table('request_types')
            ->where('id', 1)
            ->update(['type_name' => 'Travel Request']);
        DB::table('request_form_schema_versions')->insert([
            'id' => 2,
            'request_form_schema_id' => 1,
            'version_number' => 7,
            'status' => 'PUBLISHED',
            'published_at' => now(),
        ]);
        $fieldId = DB::table('request_form_fields')->insertGetId([
            'request_form_schema_version_id' => 2,
            'field_key' => 'travel_type',
            'label' => 'Travel Type',
            'field_type' => 'select',
            'sort_order' => 1,
            'is_required' => true,
            'is_conditionable' => true,
            'source' => 'INPUT',
        ]);
        DB::table('request_form_field_options')->insert([
            [
                'request_form_field_id' => $fieldId,
                'option_value' => 'domestic',
                'label' => 'Domestic',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'request_form_field_id' => $fieldId,
                'option_value' => 'international',
                'label' => 'International',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'request_form_field_id' => $fieldId,
                'option_value' => 'other',
                'label' => 'Other',
                'sort_order' => 3,
                'is_active' => true,
            ],
        ]);
        DB::table('users')->insert(['id' => 1, 'name' => 'Administrator']);
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->boolean('is_active');
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('user_id');
            $table->timestamp('assigned_at')->nullable();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name');
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
        });
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'System Administrator', 'is_active' => true],
            ['id' => 2, 'role_name' => 'Department Manager', 'is_active' => true],
            ['id' => 3, 'role_name' => 'HR Officer', 'is_active' => true],
            ['id' => 4, 'role_name' => 'Final Approver', 'is_active' => true],
        ]);
        DB::table('role_user')->insert([
            'role_id' => 1,
            'user_id' => 1,
            'assigned_at' => now(),
        ]);
        DB::table('permissions')->insert([
            'id' => 1,
            'permission_name' => 'workflows.update',
        ]);
        DB::table('permission_role')->insert([
            'role_id' => 1,
            'permission_id' => 1,
        ]);

        $workflow = Workflow::query()->findOrFail(1);
        $this->actingAs(User::query()->findOrFail(1))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('workflows.versions.store', $workflow))
            ->assertRedirect(route('workflows.versions.index', $workflow));

        $version = WorkflowVersion::query()
            ->where('workflow_id', $workflow->id)
            ->orderByDesc('version_number')
            ->firstOrFail();

        $this->assertSame(
            2,
            (int) $version->request_form_schema_version_id
        );
        $this->assertSame(2, (int) $version->requestFormSchemaVersion->id);
        $this->assertSame(7, (int) $version->requestFormSchemaVersion->version_number);

        $ruleId = DB::table('workflow_rules')->insertGetId([
            'workflow_version_id' => $version->id,
            'rule_name' => 'Travel Type',
            'priority' => 1,
            'is_active' => true,
            'target_approval_route_id' => 2,
        ]);

        $response = $this->actingAs(User::query()->findOrFail(1))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->get(route('workflows.versions.rules.conditions.create', [
                Workflow::query()->findOrFail(1),
                $version,
                \App\Models\WorkflowRule::query()->findOrFail($ruleId),
            ]));

        $response->assertOk()
            ->assertSee('value="travel_type"', false)
            ->assertSee('domestic')
            ->assertSee('international')
            ->assertSee('other');
    }

    public function test_workflow_version_page_lists_only_usable_published_schemas_for_its_request_type(): void
    {
        $this->addSchemaVersion(2, 1, 1, 2);
        $this->addSchemaVersion(3, 2, 2, 7);
        $this->addSchemaVersion(4, 1, 1, 8, 'DRAFT');
        $version = $this->createDraftWorkflowVersion(2);
        $this->authenticateWorkflowAdmin();

        $this->get(route('workflows.versions.index', Workflow::query()->findOrFail(1)))
            ->assertOk()
            ->assertSee('Pinned Form Schema:')
            ->assertSee('Form Schema v2')
            ->assertSee('value="2"', false)
            ->assertDontSee('Form Schema v7')
            ->assertDontSee('Form Schema v8')
            ->assertSee('selected', false);

        $this->assertSame(2, (int) $version->fresh()->request_form_schema_version_id);
    }

    public function test_admin_can_pin_a_published_schema_without_changing_routes_or_steps(): void
    {
        $this->addSchemaVersion(2, 1, 1, 2);
        $version = $this->createDraftWorkflowVersion();
        $this->createVersionRoutesAndSteps((int) $version->id);
        $routesBefore = $this->versionRouteSnapshot((int) $version->id);
        $stepsBefore = $this->versionStepSnapshot((int) $version->id);
        $workflow = Workflow::query()->findOrFail(1);
        $this->authenticateWorkflowAdmin();

        $this->put(route('workflows.versions.schema-pin.update', [$workflow, $version]), [
            'request_form_schema_version_id' => 2,
        ])
            ->assertRedirect(route('workflows.versions.index', $workflow))
            ->assertSessionHas('success', 'Published Form Schema Version pinned successfully.');

        $this->assertSame(2, (int) $version->fresh()->request_form_schema_version_id);
        $this->assertSame($routesBefore, $this->versionRouteSnapshot((int) $version->id));
        $this->assertSame($stepsBefore, $this->versionStepSnapshot((int) $version->id));
        $this->assertSame(
            'UPDATE',
            DB::table('audit_logs')->where('target_id', $version->id)->value('action')
        );
    }

    public function test_admin_cannot_pin_an_unpublished_schema(): void
    {
        $this->addSchemaVersion(2, 1, 1, 2, 'DRAFT');
        $version = $this->createDraftWorkflowVersion();
        $this->authenticateWorkflowAdmin();

        $this->put(route('workflows.versions.schema-pin.update', [
            Workflow::query()->findOrFail(1),
            $version,
        ]), [
            'request_form_schema_version_id' => 2,
        ])->assertSessionHasErrors('request_form_schema_version_id');

        $this->assertNull($version->fresh()->request_form_schema_version_id);
    }

    public function test_admin_cannot_pin_a_schema_from_another_request_type(): void
    {
        $this->addSchemaVersion(2, 2, 2, 1);
        $version = $this->createDraftWorkflowVersion();
        $this->authenticateWorkflowAdmin();

        $this->put(route('workflows.versions.schema-pin.update', [
            Workflow::query()->findOrFail(1),
            $version,
        ]), [
            'request_form_schema_version_id' => 2,
        ])->assertSessionHasErrors('request_form_schema_version_id');

        $this->assertNull($version->fresh()->request_form_schema_version_id);
    }

    public function test_published_or_used_workflow_versions_cannot_change_their_schema_pin(): void
    {
        $this->addSchemaVersion(2, 1, 1, 2);
        $draftVersion = $this->createDraftWorkflowVersion();
        $workflow = Workflow::query()->findOrFail(1);
        $this->authenticateWorkflowAdmin();

        $this->put(route('workflows.versions.schema-pin.update', [
            $workflow,
            $this->workflowVersion(),
        ]), [
            'request_form_schema_version_id' => 2,
        ])->assertSessionHasErrors('version');

        DB::table('workflow_instances')->insert([
            'workflow_version_id' => $draftVersion->id,
            'request_id' => 1,
        ]);

        $this->put(route('workflows.versions.schema-pin.update', [
            $workflow,
            $draftVersion,
        ]), [
            'request_form_schema_version_id' => 2,
        ])->assertSessionHasErrors('version');

        $this->assertNull($draftVersion->fresh()->request_form_schema_version_id);
    }

    public function test_steps_can_be_managed_independently_for_each_active_route(): void
    {
        $version = $this->createDraftWorkflowVersion(1);
        $routes = $this->createVersionRoutesAndSteps((int) $version->id, true);
        $foreignVersion = $this->createDraftWorkflowVersion(1);
        $foreignRoutes = $this->createVersionRoutesAndSteps(
            (int) $foreignVersion->id,
            true
        );
        $actor = $this->authenticateWorkflowAdmin();
        $workflow = Workflow::query()->findOrFail(1);

        $indexResponse = $this->get(route(
            'workflows.versions.steps.index',
            [$workflow, $version]
        ))->assertOk()
            ->assertSee('Add Step to Default Route')
            ->assertSee('Add Step to Short Leave Route');

        $shortCreateUrl = route('workflows.versions.steps.create', [
            'workflow' => $workflow,
            'version' => $version,
            'approval_route_id' => $routes['short'],
        ]);
        $this->assertStringContainsString(
            'approval_route_id='.$routes['short'],
            $indexResponse->getContent()
        );
        $this->get($shortCreateUrl)
            ->assertOk()
            ->assertSee('Approval Route: Short Leave Route')
            ->assertSee(
                '<option value="'.$routes['short'].'" selected>',
                false
            );

        $service = app(WorkflowStepServiceInterface::class);
        $shortManager = $service->createStep(
            $version,
            $this->roleStepData($routes['short'], 'Short Leave Manager', 2),
            $actor,
            '127.0.0.1'
        );
        $shortHr = $service->createStep(
            $version,
            $this->roleStepData($routes['short'], 'Short Leave HR Officer', 3),
            $actor,
            '127.0.0.1'
        );
        $defaultExtra = $service->createStep(
            $version,
            $this->roleStepData($routes['default'], 'Default Route Extra', 3),
            $actor,
            '127.0.0.1'
        );

        $this->assertSame(1, (int) $shortManager->route_step_order);
        $this->assertSame(2, (int) $shortHr->route_step_order);
        $this->assertSame(4, (int) $defaultExtra->route_step_order);
        $this->assertSame(
            $routes['default'],
            (int) $defaultExtra->approval_route_id
        );

        $service->updateStep(
            $version,
            $shortManager,
            $this->roleStepData($routes['short'], 'Short Leave Manager Review', 2),
            $actor,
            '127.0.0.1'
        );
        $service->deleteStep(
            $version,
            $shortHr,
            $actor,
            '127.0.0.1'
        );

        $this->assertSame(
            ['Department Manager', 'HR Officer', 'Final Approver', 'Default Route Extra'],
            DB::table('workflow_steps')
                ->where('approval_route_id', $routes['default'])
                ->orderBy('route_step_order')
                ->pluck('step_name')
                ->all()
        );
        $this->assertSame(
            [['Short Leave Manager Review', 1]],
            DB::table('workflow_steps')
                ->where('approval_route_id', $routes['short'])
                ->orderBy('route_step_order')
                ->get(['step_name', 'route_step_order'])
                ->map(fn ($step): array => [$step->step_name, (int) $step->route_step_order])
                ->all()
        );

        try {
            $service->createStep(
                $version,
                $this->roleStepData($foreignRoutes['short'], 'Invalid Foreign Route Step', 2),
                $actor,
                '127.0.0.1'
            );
            $this->fail('A route from another Workflow Version must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('approval_route_id', $exception->errors());
        }

        $this->assertSame(
            4,
            DB::table('workflow_steps')
                ->where('workflow_version_id', $version->id)
                ->where('approval_route_id', $routes['default'])
                ->count()
        );
    }

    public function test_only_active_routes_require_steps_and_used_draft_versions_are_locked(): void
    {
        $actor = $this->authenticateWorkflowAdmin();
        $version = $this->createDraftWorkflowVersion(1);
        $routes = $this->createVersionRoutesAndSteps((int) $version->id);
        $workflow = Workflow::query()->findOrFail(1);
        $service = app(WorkflowVersionServiceInterface::class);
        $requestType = RequestType::query()->findOrFail(1);

        $this->assertSame(
            [],
            $service->preflightPublishReadiness($workflow, $version, $requestType)
        );

        DB::table('approval_routes')
            ->where('id', $routes['short'])
            ->update(['is_active' => true]);
        $activeRouteErrors = $service->preflightPublishReadiness(
            $workflow,
            $version,
            $requestType
        );
        $this->assertStringContainsString(
            'Active Approval Route [Short Leave Route] must contain at least one Workflow Step',
            implode(' ', $activeRouteErrors)
        );

        $stepService = app(WorkflowStepServiceInterface::class);
        $stepService->createStep(
            $version,
            $this->roleStepData($routes['short'], 'Short Leave Manager', 2),
            $actor,
            '127.0.0.1'
        );
        $stepService->createStep(
            $version,
            $this->roleStepData($routes['short'], 'Short Leave HR Officer', 3),
            $actor,
            '127.0.0.1'
        );
        $this->assertSame(
            [],
            $service->preflightPublishReadiness(
                $workflow,
                $version->fresh(),
                $requestType
            )
        );

        DB::table('approval_routes')
            ->where('id', $routes['short'])
            ->update(['is_active' => false]);
        $this->assertSame(
            [],
            $service->preflightPublishReadiness(
                $workflow,
                $version->fresh(),
                $requestType
            )
        );

        $publishedVersion = $this->createDraftWorkflowVersion(1);
        $publishedRoutes = $this->createVersionRoutesAndSteps(
            (int) $publishedVersion->id
        );
        DB::table('workflow_versions')
            ->where('id', $publishedVersion->id)
            ->update(['status_id' => 1]);
        try {
            $stepService->createStep(
                $publishedVersion->fresh(),
                $this->roleStepData(
                    $publishedRoutes['default'],
                    'Blocked Published Step',
                    2
                ),
                $actor,
                '127.0.0.1'
            );
            $this->fail('A published Workflow Version must be configuration-locked.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(
                'Only Draft workflow versions can be modified.',
                implode(' ', $exception->errors()['workflow_step'] ?? [])
            );
        }

        DB::table('workflow_instances')->insert([
            'workflow_version_id' => $version->id,
            'request_id' => null,
        ]);
        $this->get(route('workflows.versions.steps.create', [
            'workflow' => $workflow,
            'version' => $version,
            'approval_route_id' => $routes['default'],
        ]))->assertForbidden();

        $this->expectException(ValidationException::class);
        $stepService->createStep(
            $version,
            $this->roleStepData($routes['default'], 'Blocked New Step', 2),
            $actor,
            '127.0.0.1'
        );
    }

    public function test_publication_requires_a_valid_schema_pin_and_default_route_steps(): void
    {
        $actor = $this->authenticateWorkflowAdmin();
        DB::table('lookup_values')->insert([
            'id' => 4,
            'category_id' => 1,
            'value_code' => 'SUPERSEDED',
            'is_active' => true,
        ]);
        $version = $this->createDraftWorkflowVersion();

        $this->assertPublicationBlocked(
            $version,
            $actor,
            'No Form Schema Version is pinned'
        );

        $this->addSchemaVersion(2, 1, 1, 2, 'DRAFT');
        DB::table('workflow_versions')
            ->where('id', $version->id)
            ->update(['request_form_schema_version_id' => 2]);
        $this->assertPublicationBlocked(
            $version->fresh(),
            $actor,
            'is not currently Published'
        );

        $this->addSchemaVersion(3, 2, 2, 1);
        DB::table('workflow_versions')
            ->where('id', $version->id)
            ->update(['request_form_schema_version_id' => 3]);
        $this->assertPublicationBlocked(
            $version->fresh(),
            $actor,
            'belongs to a different Request Type'
        );

        $this->addSchemaVersion(4, 1, 1, 3);
        DB::table('workflow_versions')
            ->where('id', $version->id)
            ->update(['request_form_schema_version_id' => 4]);
        $this->assertPublicationBlocked(
            $version->fresh(),
            $actor,
            'Exactly one active default Approval Route is required'
        );

        $defaultRouteId = DB::table('approval_routes')->insertGetId([
            'workflow_version_id' => $version->id,
            'route_key' => 'default',
            'route_name' => 'Default Route',
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertPublicationBlocked(
            $version->fresh(),
            $actor,
            'must contain at least one Workflow Step'
        );

        $this->assertSame(
            1,
            DB::table('approval_routes')->where('id', $defaultRouteId)->count()
        );
        $this->assertSame('DRAFT', $version->fresh()->status->value_code);
    }

    private function evaluator(): WorkflowRuleEvaluatorService
    {
        return new WorkflowRuleEvaluatorService(new WorkflowConditionFieldRegistry());
    }

    private function addSchemaVersion(
        int $versionId,
        int $schemaId,
        int $requestTypeId,
        int $versionNumber,
        string $status = 'PUBLISHED'
    ): void {
        if (! DB::table('request_types')->where('id', $requestTypeId)->exists()) {
            DB::table('request_types')->insert([
                'id' => $requestTypeId,
                'type_name' => 'Request Type '.$requestTypeId,
            ]);
        }

        if (! DB::table('request_form_schemas')->where('id', $schemaId)->exists()) {
            DB::table('request_form_schemas')->insert([
                'id' => $schemaId,
                'request_type_id' => $requestTypeId,
            ]);
        }

        DB::table('request_form_schema_versions')->insert([
            'id' => $versionId,
            'request_form_schema_id' => $schemaId,
            'version_number' => $versionNumber,
            'status' => $status,
            'published_at' => $status === 'PUBLISHED' ? now() : null,
        ]);

        DB::table('request_form_fields')->insert([
            'request_form_schema_version_id' => $versionId,
            'field_key' => 'schema_field_'.$versionId,
            'label' => 'Schema Field '.$versionId,
            'field_type' => 'text',
            'sort_order' => 1,
            'is_required' => true,
            'is_conditionable' => false,
            'source' => 'INPUT',
        ]);
    }

    private function createDraftWorkflowVersion(?int $schemaVersionId = null): WorkflowVersion
    {
        $versionId = (int) DB::table('workflow_versions')->max('id') + 1;
        DB::table('workflow_versions')->insert([
            'id' => $versionId,
            'workflow_id' => 1,
            'request_form_schema_version_id' => $schemaVersionId,
            'status_id' => 3,
            'version_number' => $versionId,
            'created_by' => null,
        ]);

        return WorkflowVersion::query()->findOrFail($versionId);
    }

    private function roleStepData(
        int $routeId,
        string $stepName,
        int $roleId
    ): array {
        return [
            'approval_route_id' => $routeId,
            'step_name' => $stepName,
            'assignee_type' => 'ROLE',
            'assigned_role_id' => $roleId,
            'assigned_user_id' => null,
            'eligibility_role_id' => null,
            'eligibility_department_id' => null,
        ];
    }

    private function authenticateWorkflowAdmin(): User
    {
        DB::table('users')->insert([
            'id' => 1,
            'name' => 'Administrator',
        ]);
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->boolean('is_active');
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('user_id');
            $table->timestamp('assigned_at')->nullable();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name');
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
        });

        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'System Administrator', 'is_active' => true],
            ['id' => 2, 'role_name' => 'Department Manager', 'is_active' => true],
            ['id' => 3, 'role_name' => 'HR Officer', 'is_active' => true],
            ['id' => 4, 'role_name' => 'Final Approver', 'is_active' => true],
        ]);
        DB::table('role_user')->insert([
            'role_id' => 1,
            'user_id' => 1,
            'assigned_at' => now(),
        ]);
        foreach (['workflows.view', 'workflows.update'] as $permissionName) {
            $permissionId = DB::table('permissions')->insertGetId([
                'permission_name' => $permissionName,
            ]);
            DB::table('permission_role')->insert([
                'role_id' => 1,
                'permission_id' => $permissionId,
            ]);
        }

        $user = User::query()->findOrFail(1);
        $this->actingAs($user)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1]);

        return $user;
    }

    private function createVersionRoutesAndSteps(
        int $versionId,
        bool $shortRouteActive = false
    ): array
    {
        $defaultRouteId = DB::table('approval_routes')->insertGetId([
            'workflow_version_id' => $versionId,
            'route_key' => 'default',
            'route_name' => 'Default Route',
            'is_default' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('approval_routes')->insert([
            'workflow_version_id' => $versionId,
            'route_key' => 'short_leave',
            'route_name' => 'Short Leave Route',
            'is_default' => false,
            'is_active' => $shortRouteActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([
            ['Department Manager', 2],
            ['HR Officer', 3],
            ['Final Approver', 4],
        ] as $index => [$stepName, $roleId]) {
            DB::table('workflow_steps')->insert([
                'workflow_version_id' => $versionId,
                'approval_route_id' => $defaultRouteId,
                'route_step_order' => $index + 1,
                'step_order' => $index + 1,
                'step_name' => $stepName,
                'assignee_type' => 'ROLE',
                'assigned_role_id' => $roleId,
                'assigned_user_id' => null,
                'eligibility_role_id' => null,
                'eligibility_department_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [
            'default' => (int) $defaultRouteId,
            'short' => (int) DB::table('approval_routes')
                ->where('workflow_version_id', $versionId)
                ->where('route_key', 'short_leave')
                ->value('id'),
        ];
    }

    private function versionRouteSnapshot(int $versionId): array
    {
        return DB::table('approval_routes')
            ->where('workflow_version_id', $versionId)
            ->orderBy('id')
            ->get(['id', 'route_key', 'route_name', 'is_default', 'is_active'])
            ->map(fn ($route): array => (array) $route)
            ->all();
    }

    private function versionStepSnapshot(int $versionId): array
    {
        return DB::table('workflow_steps')
            ->where('workflow_version_id', $versionId)
            ->orderBy('id')
            ->get([
                'id',
                'approval_route_id',
                'route_step_order',
                'step_order',
                'step_name',
            ])
            ->map(fn ($step): array => (array) $step)
            ->all();
    }

    private function assertPublicationBlocked(
        WorkflowVersion $version,
        User $actor,
        string $expectedMessage
    ): void {
        try {
            app(WorkflowVersionServiceInterface::class)
                ->publishVersion($version, $actor);
            $this->fail('Workflow publication unexpectedly succeeded.');
        } catch (ValidationException $exception) {
            $messages = collect($exception->errors())->flatten()->implode(' ');
            $this->assertStringContainsString($expectedMessage, $messages);
        }
    }

    private function workflowVersion(): \App\Models\WorkflowVersion
    {
        return \App\Models\WorkflowVersion::query()->findOrFail(1);
    }

    private function request(array $data, ?int $submittedRoleId = null): EmployeeRequest
    {
        $request = new EmployeeRequest();
        $request->request_type_id = 1;
        $request->request_form_schema_version_id = 1;
        $request->submitted_role_id = $submittedRoleId;
        $request->request_data = $data;
        $request->save();

        return $request;
    }

    private function createRule(int $priority, int $routeId): int
    {
        return (int) DB::table('workflow_rules')->insertGetId([
            'workflow_version_id' => 1,
            'rule_name' => 'Rule '.$priority,
            'priority' => $priority,
            'is_active' => true,
            'target_approval_route_id' => $routeId,
        ]);
    }

    private function createGroup(int $ruleId, int $order): int
    {
        return (int) DB::table('workflow_condition_groups')->insertGetId([
            'workflow_rule_id' => $ruleId,
            'group_order' => $order,
        ]);
    }

    private function createCondition(
        int $ruleId,
        int $groupId,
        string $fieldKey,
        string $operator,
        string $value = '',
        ?string $valueTo = null,
        ?array $values = null
    ): void {
        $fieldId = DB::table('request_form_fields')
            ->where('field_key', $fieldKey)
            ->value('id');
        $conditionOrder = (int) DB::table('workflow_rule_conditions')
            ->where('condition_group_id', $groupId)
            ->max('condition_order') + 1;

        DB::table('workflow_rule_conditions')->insert([
            'workflow_rule_id' => $ruleId,
            'condition_group_id' => $groupId,
            'request_form_field_id' => $fieldId,
            'condition_order' => $conditionOrder,
            'field_key' => $fieldKey,
            'operator' => $operator,
            'condition_value' => $value,
            'condition_value_to' => $valueTo,
            'condition_values' => $values === null ? null : json_encode($values),
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('request_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
        });
        Schema::create('workflows', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id');
            $table->unsignedInteger('status_id');
        });
        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_id');
            $table->unsignedInteger('request_form_schema_version_id')->nullable();
            $table->unsignedInteger('status_id');
            $table->unsignedInteger('version_number')->default(1);
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('source_workflow_version_id')->nullable();
            $table->timestamps();
        });
        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('approval_route_id')->nullable();
            $table->unsignedInteger('route_step_order')->nullable();
            $table->unsignedInteger('step_order');
            $table->string('step_name');
            $table->string('assignee_type');
            $table->unsignedInteger('assigned_role_id')->nullable();
            $table->unsignedInteger('assigned_user_id')->nullable();
            $table->unsignedInteger('eligibility_role_id')->nullable();
            $table->unsignedInteger('eligibility_department_id')->nullable();
            $table->timestamps();
        });
        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('category_code');
            $table->boolean('is_active');
        });
        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->string('label')->nullable();
            $table->boolean('is_active');
        });
        Schema::create('workflow_rule_sets', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id');
            $table->unsignedInteger('default_workflow_version_id')->nullable();
            $table->boolean('is_active');
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->string('action');
            $table->string('module');
            $table->text('description');
            $table->string('target_type')->nullable();
            $table->unsignedInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('approval_routes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->string('route_key');
            $table->string('route_name');
            $table->boolean('is_default');
            $table->boolean('is_active');
            $table->timestamps();
        });
        Schema::create('workflow_rules', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_rule_set_id')->nullable();
            $table->unsignedInteger('workflow_version_id');
            $table->string('rule_name');
            $table->unsignedInteger('priority');
            $table->boolean('is_active');
            $table->unsignedInteger('target_approval_route_id')->nullable();
        });
        Schema::create('workflow_condition_groups', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_rule_id');
            $table->unsignedInteger('group_order');
            $table->timestamps();
        });
        Schema::create('workflow_rule_conditions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_rule_id');
            $table->unsignedInteger('condition_group_id')->nullable();
            $table->unsignedInteger('request_form_field_id')->nullable();
            $table->unsignedInteger('condition_order');
            $table->string('field_key');
            $table->string('operator');
            $table->text('condition_value');
            $table->text('condition_value_to')->nullable();
            $table->json('condition_values')->nullable();
            $table->timestamps();
        });
        Schema::create('request_form_schemas', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id');
        });
        Schema::create('request_form_schema_versions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_form_schema_id');
            $table->unsignedInteger('version_number');
            $table->string('status');
            $table->timestamp('published_at')->nullable();
        });
        Schema::create('request_form_fields', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_form_schema_version_id');
            $table->string('field_key');
            $table->string('label');
            $table->string('field_type');
            $table->unsignedInteger('sort_order');
            $table->boolean('is_required');
            $table->boolean('is_conditionable');
            $table->string('source');
            $table->string('calculator_key')->nullable();
            $table->text('validation_config')->nullable();
        });
        Schema::create('request_form_field_options', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_form_field_id');
            $table->string('option_value');
            $table->string('label');
            $table->unsignedInteger('sort_order');
            $table->boolean('is_active');
        });
        Schema::create('requests', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id');
            $table->unsignedInteger('request_form_schema_version_id');
            $table->unsignedInteger('submitted_role_id')->nullable();
            $table->text('request_data')->nullable();
            $table->timestamps();
        });
        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('request_id')->nullable();
            $table->unsignedInteger('current_step_id')->nullable();
        });
        Schema::create('workflow_instance_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('from_step_id')->nullable();
            $table->unsignedInteger('to_step_id')->nullable();
        });
        Schema::create('approval_actions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_step_id')->nullable();
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_step_id')->nullable();
        });
    }

    private function seedBaseRecords(): void
    {
        DB::table('request_types')->insert([
            'id' => 1,
            'type_name' => 'Route Evaluation',
        ]);
        DB::table('request_form_schemas')->insert([
            'id' => 1,
            'request_type_id' => 1,
        ]);
        DB::table('request_form_schema_versions')->insert([
            'id' => 1,
            'request_form_schema_id' => 1,
            'version_number' => 1,
            'status' => 'PUBLISHED',
            'published_at' => now(),
        ]);
        DB::table('lookup_categories')->insert([
            ['id' => 1, 'category_code' => 'WORKFLOW_VERSION_STATUS', 'is_active' => true],
            ['id' => 2, 'category_code' => 'WORKFLOW_STATUS', 'is_active' => true],
        ]);
        DB::table('lookup_values')->insert([
            ['id' => 1, 'category_id' => 1, 'value_code' => 'PUBLISHED', 'is_active' => true],
            ['id' => 2, 'category_id' => 2, 'value_code' => 'ACTIVE', 'is_active' => true],
            ['id' => 3, 'category_id' => 1, 'value_code' => 'DRAFT', 'is_active' => true],
        ]);
        DB::table('workflows')->insert([
            'id' => 1,
            'request_type_id' => 1,
            'status_id' => 2,
        ]);
        DB::table('workflow_versions')->insert([
            'id' => 1,
            'workflow_id' => 1,
            'request_form_schema_version_id' => 1,
            'status_id' => 1,
        ]);

        foreach ([
            ['title', 'text'],
            ['amount', 'decimal'],
            ['date', 'date'],
            ['time', 'time'],
            ['category', 'select'],
            ['consent', 'checkbox'],
        ] as $index => [$key, $type]) {
            DB::table('request_form_fields')->insert([
                'request_form_schema_version_id' => 1,
                'field_key' => $key,
                'label' => ucfirst($key),
                'field_type' => $type,
                'sort_order' => $index + 1,
                'is_required' => false,
                'is_conditionable' => true,
                'source' => 'INPUT',
            ]);
        }

        $categoryId = DB::table('request_form_fields')
            ->where('field_key', 'category')
            ->value('id');
        DB::table('request_form_field_options')->insert([
            [
                'request_form_field_id' => $categoryId,
                'option_value' => 'hardware',
                'label' => 'Hardware',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'request_form_field_id' => $categoryId,
                'option_value' => 'software',
                'label' => 'Software',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'request_form_field_id' => $categoryId,
                'option_value' => 'retired',
                'label' => 'Retired',
                'sort_order' => 3,
                'is_active' => false,
            ],
        ]);

        DB::table('approval_routes')->insert([
            [
                'id' => 1,
                'workflow_version_id' => 1,
                'route_key' => 'default',
                'route_name' => 'Default',
                'is_default' => true,
                'is_active' => true,
            ],
            [
                'id' => 2,
                'workflow_version_id' => 1,
                'route_key' => 'special',
                'route_name' => 'Special',
                'is_default' => false,
                'is_active' => true,
            ],
            [
                'id' => 3,
                'workflow_version_id' => 1,
                'route_key' => 'later',
                'route_name' => 'Later',
                'is_default' => false,
                'is_active' => true,
            ],
        ]);
    }
}
