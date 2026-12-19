<?php

namespace Tests\Feature;

use App\Contracts\WorkflowVersionRepositoryInterface;
use App\Models\Request as EmployeeRequest;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowRule;
use App\Models\WorkflowRuleCondition;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use App\Repositories\WorkflowRuleConditionRepository;
use App\Repositories\WorkflowRuleRepository;
use App\Repositories\WorkflowStepRepository;
use App\Services\WorkflowRuleConditionService;
use App\Services\WorkflowRuleEvaluatorService;
use App\Services\WorkflowRuleService;
use App\Services\WorkflowStepService;
use App\Services\WorkflowVersionService;
use App\Support\Workflow\WorkflowConditionFieldRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WorkflowVersionDeepCopyTest extends TestCase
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
        $this->seedStatuses();
    }

    public function test_new_draft_copies_steps_rules_conditions_and_supported_configuration(): void
    {
        [$workflow, $source, $ruleSetId] = $this->createPublishedWorkflow();
        $this->addRuntimeRecords($source->id);
        $runtimeCounts = $this->runtimeRecordCounts();

        $version = $this->versionService()->createVersion(
            $workflow,
            $this->actor(),
            '127.0.0.1'
        );

        $this->assertSame(2, $version->version_number);
        $this->assertSame('DRAFT', $version->status->value_code);
        $this->assertSame($source->id, $version->source_workflow_version_id);

        $steps = $version->steps()->orderBy('step_order')->get();
        $this->assertSame(
            [
                ['Approval 1', 'ROLE', 7, null, null, null],
                ['Approval 2', 'USER', null, 2, 9, 4],
            ],
            $steps->map(fn (WorkflowStep $step): array => [
                $step->step_name,
                $step->assignee_type,
                $step->assigned_role_id,
                $step->assigned_user_id,
                $step->eligibility_role_id,
                $step->eligibility_department_id,
            ])->all()
        );

        $rules = $version->rules()->orderBy('priority')->get();
        $this->assertCount(2, $rules);
        $this->assertSame([1, 4], $rules->pluck('priority')->all());
        $this->assertSame([true, false], $rules->pluck('is_active')->all());
        $this->assertSame(
            [$ruleSetId, $ruleSetId],
            $rules->pluck('workflow_rule_set_id')->all()
        );
        $this->assertSame(
            [$version->id, null],
            $rules->pluck('target_workflow_version_id')->all()
        );
        $this->assertSame(
            $source->id,
            DB::table('workflow_rules')
                ->where('workflow_version_id', $source->id)
                ->where('priority', 1)
                ->value('target_workflow_version_id')
        );
        $this->assertSame(
            2,
            DB::table('workflow_rules')
                ->where('workflow_version_id', $source->id)
                ->where('priority', 1)
                ->value('created_by')
        );
        $this->assertSame([1, 1], $rules->pluck('created_by')->all());
        $this->assertNotSame(
            DB::table('workflow_rules')->where('workflow_version_id', $source->id)->value('id'),
            $rules->first()->id
        );

        $conditions = $rules->first()->conditions()->orderBy('condition_order')->get();
        $this->assertSame(
            [
                ['leave_type', 'EQUALS', 'Annual', null],
                ['start_date', 'BETWEEN', '2026-01-01', '2026-12-31'],
            ],
            $conditions->map(fn (WorkflowRuleCondition $condition): array => [
                $condition->field_key,
                $condition->operator,
                $condition->condition_value,
                $condition->condition_value_to,
            ])->all()
        );
        $this->assertSame(
            $runtimeCounts,
            $this->runtimeRecordCounts()
        );
        $this->assertSame(1, DB::table('audit_logs')->count());
        $this->assertSame(
            $version->id,
            DB::table('audit_logs')->value('target_id')
        );
        $this->assertSame('CREATE', DB::table('audit_logs')->value('action'));
    }

    public function test_editing_v2_configuration_does_not_change_v1(): void
    {
        [$workflow, $source] = $this->createPublishedWorkflow();
        $version = $this->versionService()->createVersion(
            $workflow,
            $this->actor(),
            '127.0.0.1'
        );
        $sourceStep = $source->steps()->where('step_order', 1)->firstOrFail();
        $sourceRule = $source->rules()->where('priority', 1)->firstOrFail();
        $sourceCondition = $sourceRule->conditions()->where('condition_order', 1)->firstOrFail();
        $copiedStep = $version->steps()->where('step_order', 1)->firstOrFail();
        $copiedRule = $version->rules()->where('priority', 1)->firstOrFail();
        $copiedCondition = $copiedRule->conditions()->where('condition_order', 1)->firstOrFail();

        $stepService = new WorkflowStepService(
            new WorkflowStepRepository(new WorkflowStep)
        );
        $ruleService = new WorkflowRuleService(
            new WorkflowRuleRepository(new WorkflowRule)
        );
        $conditionService = new WorkflowRuleConditionService(
            new WorkflowRuleConditionRepository(new WorkflowRuleCondition),
            new WorkflowConditionFieldRegistry
        );

        $stepService->updateStep(
            $version,
            $copiedStep,
            ['step_name' => 'V2 edited'],
            $this->actor(),
            '127.0.0.1'
        );
        $ruleService->updateRule(
            $version,
            $copiedRule,
            ['rule_name' => 'V2 rule edited', 'priority' => 1],
            $this->actor(),
            '127.0.0.1'
        );
        $conditionService->updateCondition(
            $copiedRule,
            $copiedCondition,
            [
                'field_key' => 'leave_type',
                'operator' => 'EQUALS',
                'condition_value' => 'Special Leave',
            ],
            $this->actor(),
            '127.0.0.1'
        );

        $this->assertSame('Approval 1', $sourceStep->fresh()->step_name);
        $this->assertSame('Annual Leave', $sourceRule->fresh()->rule_name);
        $this->assertSame('Annual', $sourceCondition->fresh()->condition_value);
        $this->assertSame('V2 edited', $copiedStep->fresh()->step_name);
        $this->assertSame('V2 rule edited', $copiedRule->fresh()->rule_name);
        $this->assertSame('Special Leave', $copiedCondition->fresh()->condition_value);
    }

    public function test_v3_copies_the_latest_published_version(): void
    {
        [$workflow, $source] = $this->createPublishedWorkflow();
        $version2 = $this->versionService()->createVersion(
            $workflow,
            $this->actor(),
            '127.0.0.1'
        );
        $version2->steps()->where('step_order', 1)->update([
            'step_name' => 'V2 approved step',
        ]);
        $version2->rules()->where('priority', 1)->update([
            'rule_name' => 'V2 approved rule',
        ]);
        $version2->update(['status_id' => $this->statusId('PUBLISHED')]);

        $version3 = $this->versionService()->createVersion(
            $workflow,
            $this->actor(),
            '127.0.0.1'
        );

        $this->assertSame(3, $version3->version_number);
        $this->assertSame($version2->id, $version3->source_workflow_version_id);
        $this->assertSame(
            'V2 approved step',
            $version3->steps()->where('step_order', 1)->value('step_name')
        );
        $this->assertSame(
            'V2 approved rule',
            $version3->rules()->where('priority', 1)->value('rule_name')
        );
        $this->assertSame('DRAFT', $version3->status->value_code);
        $this->assertSame('Approval 1', $source->steps()->where('step_order', 1)->value('step_name'));
    }

    public function test_failed_copy_rolls_back_the_new_version_and_all_copied_rows(): void
    {
        [$workflow, $source] = $this->createPublishedWorkflow();

        DB::unprepared(
            "CREATE TRIGGER reject_copied_condition
            BEFORE INSERT ON workflow_rule_conditions
            WHEN (
                SELECT workflow_version_id
                FROM workflow_rules
                WHERE id = NEW.workflow_rule_id
            ) != {$source->id}
            BEGIN
                SELECT RAISE(ABORT, 'simulated condition copy failure');
            END"
        );

        try {
            $this->versionService()->createVersion(
                $workflow,
                $this->actor(),
                '127.0.0.1'
            );
            $this->fail('The simulated condition insert should fail.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'simulated condition copy failure',
                $exception->getMessage()
            );
            $this->assertSame(1, WorkflowVersion::query()->count());
            $this->assertSame(2, WorkflowStep::query()->count());
            $this->assertSame(2, WorkflowRule::query()->count());
            $this->assertSame(3, WorkflowRuleCondition::query()->count());
            $this->assertSame(0, DB::table('audit_logs')->count());
            $this->assertSame(
                'PUBLISHED',
                $source->fresh()->status->value_code
            );
        }
    }

    public function test_rule_copy_requires_version_scoped_priorities_before_creating_a_version(): void
    {
        [$workflow, $source] = $this->createPublishedWorkflow();
        Schema::table('workflow_rules', function (Blueprint $table): void {
            $table->dropUnique('workflow_rules_rule_set_version_priority_unique');
        });
        Schema::table('workflow_rules', function (Blueprint $table): void {
            $table->unique(
                ['workflow_rule_set_id', 'priority'],
                'workflow_rules_rule_set_priority_unique'
            );
        });

        try {
            $this->versionService()->createVersion(
                $workflow,
                $this->actor(),
                '127.0.0.1'
            );
            $this->fail('Rule copying should require the version-scoped priority index.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Workflow rules cannot be copied until version-scoped rule priorities are enabled.',
                $exception->errors()['version'][0]
            );
        }

        $this->assertSame(1, WorkflowVersion::query()->count());
        $this->assertSame(2, WorkflowStep::query()->count());
        $this->assertSame(2, WorkflowRule::query()->count());
        $this->assertSame('PUBLISHED', $source->fresh()->status->value_code);
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_draft_rule_copies_do_not_intercept_published_request_routing(): void
    {
        [$workflow, $source] = $this->createPublishedWorkflow();
        $version2 = $this->versionService()->createVersion(
            $workflow,
            $this->actor(),
            '127.0.0.1'
        );
        $version2->rules()->where('priority', 1)->update(['priority' => 0]);

        DB::table('requests')->insert([
            'id' => 1,
            'request_type_id' => 1,
            'request_data' => json_encode(['leave_type' => 'Annual']),
        ]);
        $request = EmployeeRequest::query()->findOrFail(1);

        $selectedVersion = (new WorkflowRuleEvaluatorService(
            new WorkflowConditionFieldRegistry
        ))->resolveWorkflowVersion($request);

        $this->assertSame($source->id, $selectedVersion->id);
    }

    public function test_published_and_superseded_versions_cannot_be_edited(): void
    {
        [, $version] = $this->createPublishedWorkflow();
        $step = $version->steps()->where('step_order', 1)->firstOrFail();
        $rule = $version->rules()->where('priority', 1)->firstOrFail();
        $condition = $rule->conditions()->where('condition_order', 1)->firstOrFail();
        $stepService = new WorkflowStepService(
            new WorkflowStepRepository(new WorkflowStep)
        );
        $ruleService = new WorkflowRuleService(
            new WorkflowRuleRepository(new WorkflowRule)
        );
        $conditionService = new WorkflowRuleConditionService(
            new WorkflowRuleConditionRepository(new WorkflowRuleCondition),
            new WorkflowConditionFieldRegistry
        );

        foreach (['PUBLISHED', 'SUPERSEDED'] as $status) {
            $version->update(['status_id' => $this->statusId($status)]);

            try {
                $stepService->updateStep(
                    $version,
                    $step,
                    ['step_name' => 'Not allowed'],
                    $this->actor(),
                    '127.0.0.1'
                );
                $this->fail("A {$status} version accepted a step edit.");
            } catch (ValidationException) {
                $this->assertTrue(true);
            }

            try {
                $ruleService->updateRule(
                    $version,
                    $rule,
                    ['rule_name' => 'Not allowed', 'priority' => 1],
                    $this->actor(),
                    '127.0.0.1'
                );
                $this->fail("A {$status} version accepted a rule edit.");
            } catch (ValidationException) {
                $this->assertTrue(true);
            }

            try {
                $conditionService->updateCondition(
                    $rule,
                    $condition,
                    [
                        'field_key' => 'leave_type',
                        'operator' => 'EQUALS',
                        'condition_value' => 'Not allowed',
                    ],
                    $this->actor(),
                    '127.0.0.1'
                );
                $this->fail("A {$status} version accepted a condition edit.");
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
    }

    private function createSchema(): void
    {
        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('category_code');
        });

        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name')->nullable();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->text('description')->nullable();
        });

        Schema::create('request_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('workflows', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id');
            $table->string('workflow_name');
            $table->text('description')->nullable();
            $table->unsignedInteger('status_id');
        });

        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_id');
            $table->integer('version_number');
            $table->unsignedInteger('status_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->unsignedInteger('source_workflow_version_id')->nullable();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamp('configuration_locked_at')->nullable();
            $table->timestamps();
            $table->unique(['workflow_id', 'version_number']);
        });

        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->integer('step_order');
            $table->string('step_name', 150);
            $table->string('assignee_type', 50);
            $table->unsignedInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->unsignedInteger('eligibility_role_id')->nullable();
            $table->unsignedBigInteger('eligibility_department_id')->nullable();
            $table->timestamps();
            $table->unique(['workflow_version_id', 'step_order']);
        });

        Schema::create('workflow_rule_sets', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id')->unique();
            $table->unsignedInteger('default_workflow_version_id')->nullable();
            $table->unsignedInteger('workflow_version_id')->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_rules', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_rule_set_id');
            $table->unsignedInteger('workflow_version_id');
            $table->string('rule_name', 150);
            $table->integer('priority');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedInteger('target_workflow_version_id')->nullable();
            $table->timestamps();
            $table->unique([
                'workflow_rule_set_id',
                'workflow_version_id',
                'priority',
            ], 'workflow_rules_rule_set_version_priority_unique');
        });

        Schema::create('workflow_rule_conditions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_rule_id');
            $table->integer('condition_order');
            $table->string('field_key', 100);
            $table->string('operator', 30);
            $table->string('condition_value', 255);
            $table->string('condition_value_to', 255)->nullable();
            $table->timestamps();
            $table->unique(['workflow_rule_id', 'condition_order']);
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('module')->nullable();
            $table->text('description');
            $table->string('target_type')->nullable();
            $table->unsignedInteger('target_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('requests', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id');
            $table->text('request_data')->nullable();
        });

        foreach (['workflow_instances', 'tasks', 'approval_actions', 'notifications'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('workflow_version_id')->nullable();
            });
        }
    }

    private function seedStatuses(): void
    {
        $workflowCategoryId = DB::table('lookup_categories')->insertGetId([
            'category_code' => 'WORKFLOW_STATUS',
        ]);
        $versionCategoryId = DB::table('lookup_categories')->insertGetId([
            'category_code' => 'WORKFLOW_VERSION_STATUS',
        ]);

        foreach (['ACTIVE'] as $code) {
            DB::table('lookup_values')->insert([
                'category_id' => $workflowCategoryId,
                'value_code' => $code,
                'is_active' => true,
            ]);
        }

        foreach (['DRAFT', 'PUBLISHED', 'SUPERSEDED'] as $code) {
            DB::table('lookup_values')->insert([
                'category_id' => $versionCategoryId,
                'value_code' => $code,
                'is_active' => true,
            ]);
        }

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Workflow Admin'],
            ['id' => 2, 'name' => 'Assigned Approver'],
        ]);
        DB::table('roles')->insert([
            'id' => 7,
            'role_name' => 'Department Manager',
        ]);
    }

    private function createPublishedWorkflow(): array
    {
        $requestTypeId = DB::table('request_types')->insertGetId([
            'type_name' => 'Leave Request',
            'is_active' => true,
        ]);
        $workflowId = DB::table('workflows')->insertGetId([
            'request_type_id' => $requestTypeId,
            'workflow_name' => 'Leave Approval',
            'description' => 'Leave requests',
            'status_id' => $this->statusId('ACTIVE', 'WORKFLOW_STATUS'),
        ]);
        $ruleSetId = DB::table('workflow_rule_sets')->insertGetId([
            'request_type_id' => $requestTypeId,
            'is_active' => true,
            'created_by' => 1,
        ]);
        $sourceId = DB::table('workflow_versions')->insertGetId([
            'workflow_id' => $workflowId,
            'version_number' => 1,
            'status_id' => $this->statusId('PUBLISHED'),
            'created_by' => 1,
        ]);
        DB::table('workflow_rule_sets')->where('id', $ruleSetId)->update([
            'default_workflow_version_id' => $sourceId,
        ]);

        foreach ([
            [
                'step_order' => 1,
                'step_name' => 'Approval 1',
                'assignee_type' => 'ROLE',
                'assigned_role_id' => 7,
                'assigned_user_id' => null,
                'eligibility_role_id' => null,
                'eligibility_department_id' => null,
            ],
            [
                'step_order' => 2,
                'step_name' => 'Approval 2',
                'assignee_type' => 'USER',
                'assigned_role_id' => null,
                'assigned_user_id' => 2,
                'eligibility_role_id' => 9,
                'eligibility_department_id' => 4,
            ],
        ] as $step) {
            DB::table('workflow_steps')->insert([
                ...$step,
                'workflow_version_id' => $sourceId,
            ]);
        }

        $matchingRuleId = DB::table('workflow_rules')->insertGetId([
            'workflow_rule_set_id' => $ruleSetId,
            'workflow_version_id' => $sourceId,
            'rule_name' => 'Annual Leave',
            'priority' => 1,
            'is_active' => true,
            'created_by' => 2,
            'target_workflow_version_id' => $sourceId,
        ]);
        DB::table('workflow_rules')->insert([
            'workflow_rule_set_id' => $ruleSetId,
            'workflow_version_id' => $sourceId,
            'rule_name' => 'Inactive rule',
            'priority' => 4,
            'is_active' => false,
            'created_by' => 2,
        ]);
        DB::table('workflow_rule_conditions')->insert([
            [
                'workflow_rule_id' => $matchingRuleId,
                'condition_order' => 1,
                'field_key' => 'leave_type',
                'operator' => 'EQUALS',
                'condition_value' => 'Annual',
                'condition_value_to' => null,
            ],
            [
                'workflow_rule_id' => $matchingRuleId,
                'condition_order' => 2,
                'field_key' => 'start_date',
                'operator' => 'BETWEEN',
                'condition_value' => '2026-01-01',
                'condition_value_to' => '2026-12-31',
            ],
            [
                'workflow_rule_id' => DB::table('workflow_rules')
                    ->where('workflow_rule_set_id', $ruleSetId)
                    ->where('priority', 4)
                    ->value('id'),
                'condition_order' => 1,
                'field_key' => 'leave_type',
                'operator' => 'EQUALS',
                'condition_value' => 'Special',
                'condition_value_to' => null,
            ],
        ]);

        return [
            Workflow::query()->findOrFail($workflowId),
            WorkflowVersion::query()->findOrFail($sourceId),
            $ruleSetId,
        ];
    }

    private function addRuntimeRecords(int $sourceVersionId): void
    {
        DB::table('requests')->insert([
            'id' => 1,
            'request_type_id' => 1,
            'request_data' => json_encode(['leave_type' => 'Annual']),
        ]);

        foreach (['workflow_instances', 'tasks', 'approval_actions', 'notifications'] as $tableName) {
            DB::table($tableName)->insert([
                'workflow_version_id' => $sourceVersionId,
            ]);
        }
    }

    private function runtimeRecordCounts(): array
    {
        return [
            'requests' => DB::table('requests')->count(),
            'workflow_instances' => DB::table('workflow_instances')->count(),
            'tasks' => DB::table('tasks')->count(),
            'approval_actions' => DB::table('approval_actions')->count(),
            'notifications' => DB::table('notifications')->count(),
        ];
    }

    private function versionService(): WorkflowVersionService
    {
        return new WorkflowVersionService(
            $this->createMock(WorkflowVersionRepositoryInterface::class)
        );
    }

    private function actor(): User
    {
        return User::query()->findOrFail(1);
    }

    private function statusId(string $valueCode, string $category = 'WORKFLOW_VERSION_STATUS'): int
    {
        return (int) DB::table('lookup_values')
            ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
            ->where('lookup_categories.category_code', $category)
            ->where('lookup_values.value_code', $valueCode)
            ->value('lookup_values.id');
    }
}
