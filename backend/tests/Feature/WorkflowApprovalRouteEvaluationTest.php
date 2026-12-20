<?php

namespace Tests\Feature;

use App\Models\Request as EmployeeRequest;
use App\Models\RequestType;
use App\Models\User;
use App\Models\Workflow;
use App\Contracts\WorkflowVersionRepositoryInterface;
use App\Services\WorkflowRuleEvaluatorService;
use App\Services\WorkflowReleaseResolver;
use App\Services\WorkflowVersionService;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WorkflowApprovalRouteEvaluationTest extends TestCase
{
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
        DB::table('request_form_schema_versions')->insert([
            'id' => 2,
            'request_form_schema_id' => 1,
            'version_number' => 2,
            'status' => 'PUBLISHED',
            'published_at' => now(),
        ]);
        DB::table('request_form_fields')->insert([
            'request_form_schema_version_id' => 2,
            'field_key' => 'new_field',
            'label' => 'New field',
            'field_type' => 'text',
            'sort_order' => 1,
            'is_required' => false,
            'is_conditionable' => true,
            'source' => 'INPUT',
        ]);
        DB::table('users')->insert(['id' => 1, 'name' => 'Administrator']);

        $service = new WorkflowVersionService(
            $this->createMock(WorkflowVersionRepositoryInterface::class)
        );
        $version = $service->createVersion(
            Workflow::query()->findOrFail(1),
            User::query()->findOrFail(1)
        );

        $this->assertSame(2, (int) $version->request_form_schema_version_id);
        $this->assertSame(2, (int) $version->requestFormSchemaVersion->id);
    }

    private function evaluator(): WorkflowRuleEvaluatorService
    {
        return new WorkflowRuleEvaluatorService(new WorkflowConditionFieldRegistry());
    }

    private function workflowVersion(): \App\Models\WorkflowVersion
    {
        return \App\Models\WorkflowVersion::query()->findOrFail(1);
    }

    private function request(array $data): EmployeeRequest
    {
        $request = new EmployeeRequest();
        $request->request_type_id = 1;
        $request->request_form_schema_version_id = 1;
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
        string $value,
        ?string $valueTo = null
    ): void {
        $fieldId = DB::table('request_form_fields')
            ->where('field_key', $fieldKey)
            ->value('id');

        DB::table('workflow_rule_conditions')->insert([
            'workflow_rule_id' => $ruleId,
            'condition_group_id' => $groupId,
            'request_form_field_id' => $fieldId,
            'condition_order' => 1,
            'field_key' => $fieldKey,
            'operator' => $operator,
            'condition_value' => $value,
            'condition_value_to' => $valueTo,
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
            $table->text('request_data')->nullable();
            $table->timestamps();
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
