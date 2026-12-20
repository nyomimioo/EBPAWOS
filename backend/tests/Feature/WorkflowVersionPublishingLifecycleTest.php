<?php

namespace Tests\Feature;

use App\Contracts\WorkflowVersionRepositoryInterface;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\WorkflowVersionService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkflowVersionPublishingLifecycleTest extends TestCase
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

    public function test_v1_publishes_and_updates_the_default_without_stage_b(): void
    {
        [$workflow, $version, $ruleSetId] = $this->createWorkflow(
            'Leave Request',
            'Leave Workflow',
            withRule: true
        );

        $this->assertFalse(Schema::hasTable('workflow_publications'));

        $published = $this->versionService()->publishVersion(
            $version,
            $this->actor(),
            '127.0.0.1'
        );

        $this->assertSame('PUBLISHED', $published->status->value_code);
        $this->assertNotNull($published->activated_at);
        $this->assertSame(1, (int) $published->published_by);
        $this->assertNotNull($published->configuration_locked_at);
        $this->assertSame(
            $version->id,
            DB::table('workflow_rule_sets')
                ->where('id', $ruleSetId)
                ->value('default_workflow_version_id')
        );
        $this->assertSame('PUBLISH', DB::table('audit_logs')->value('action'));
        $this->assertSame(1, DB::table('audit_logs')->value('user_id'));
    }

    public function test_publishing_v2_supersedes_v1_and_preserves_existing_request_pins(): void
    {
        [$workflow, $version1, $ruleSetId, $requestTypeId] = $this->createWorkflow(
            'Leave Request',
            'Leave Workflow',
            withRule: true
        );
        $this->versionService()->publishVersion($version1, $this->actor());
        $version2 = $this->createVersion($workflow->id, 2, $ruleSetId, true);
        $this->addExistingRequestAndWorkflowActivity($requestTypeId, $version1->id);

        $this->versionService()->publishVersion($version2, $this->actor());

        $this->assertSame(
            'SUPERSEDED',
            $version1->fresh()->status->value_code
        );
        $this->assertSame('PUBLISHED', $version2->fresh()->status->value_code);
        $this->assertSame(
            $version2->id,
            DB::table('workflow_rule_sets')
                ->where('id', $ruleSetId)
                ->value('default_workflow_version_id')
        );
        $this->assertSame(
            [$version1->id],
            DB::table('workflow_instances')->pluck('workflow_version_id')->all()
        );
        $this->assertSame(
            [$version1->id],
            DB::table('tasks')->pluck('workflow_version_id')->all()
        );
        $this->assertSame(
            [$version1->id],
            DB::table('approval_actions')->pluck('workflow_version_id')->all()
        );
        $this->assertSame(1, DB::table('requests')->count());
    }

    public function test_stage_b_publication_history_is_updated_only_when_the_table_exists(): void
    {
        $this->createPublicationTable();
        [$workflow, $version1, $ruleSetId] = $this->createWorkflow(
            'Leave Request',
            'Leave Workflow'
        );
        $this->versionService()->publishVersion($version1, $this->actor());
        $version2 = $this->createVersion($workflow->id, 2, $ruleSetId);

        $this->versionService()->publishVersion($version2, $this->actor());

        $publications = DB::table('workflow_publications')->orderBy('id')->get();
        $this->assertCount(2, $publications);
        $this->assertNotNull($publications[0]->superseded_at);
        $this->assertNull($publications[1]->superseded_at);
        $this->assertSame(
            $version2->id,
            (int) $publications[1]->workflow_version_id
        );
        $this->assertSame(1, (int) $publications[1]->published_by);
        $this->assertSame(
            (int) $publications[1]->request_type_id,
            (int) $publications[1]->active_request_type_id
        );
    }

    public function test_stale_active_publication_blocks_publishing_without_partial_changes(): void
    {
        $this->createPublicationTable();
        [$workflow, $version, $ruleSetId, $requestTypeId] = $this->createWorkflow(
            'Leave Request',
            'Stale Publication Workflow'
        );
        $conflictingDraft = $this->createVersion($workflow->id, 2, $ruleSetId);
        DB::table('workflow_publications')->insert([
            'request_type_id' => $requestTypeId,
            'workflow_id' => $workflow->id,
            'workflow_version_id' => $conflictingDraft->id,
            'published_by' => 1,
            'published_at' => now(),
            'superseded_at' => null,
        ]);

        try {
            $this->versionService()->publishVersion($version, $this->actor());
            $this->fail('A stale active publication must block a competing publish.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(
                'active publication',
                strtolower(implode(' ', $exception->errors()['version']))
            );
        }

        $this->assertSame('DRAFT', $version->fresh()->status->value_code);
        $this->assertSame('DRAFT', $conflictingDraft->fresh()->status->value_code);
        $this->assertNull(
            DB::table('workflow_rule_sets')
                ->where('id', $ruleSetId)
                ->value('default_workflow_version_id')
        );
        $this->assertSame(1, DB::table('workflow_publications')->count());
        $this->assertNull(
            DB::table('workflow_publications')->value('superseded_at')
        );
        $this->assertSame(
            0,
            DB::table('audit_logs')->where('action', 'PUBLISH')->count()
        );
    }

    public function test_failed_publishing_rolls_back_versions_default_and_publication_history(): void
    {
        $this->createPublicationTable();
        [$workflow, $version1, $ruleSetId, $requestTypeId] = $this->createWorkflow(
            'Leave Request',
            'Leave Workflow',
            withRule: true
        );
        $this->versionService()->publishVersion($version1, $this->actor());
        $version2 = $this->createVersion($workflow->id, 2, $ruleSetId, true);
        $this->addExistingRequestAndWorkflowActivity($requestTypeId, $version1->id);
        DB::unprepared(
            "CREATE TRIGGER reject_publish_audit
            BEFORE INSERT ON audit_logs
            WHEN NEW.action = 'PUBLISH'
            BEGIN
                SELECT RAISE(ABORT, 'simulated audit failure');
            END"
        );

        try {
            $this->versionService()->publishVersion($version2, $this->actor());
            $this->fail('The simulated audit failure should abort publishing.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('simulated audit failure', $exception->getMessage());
        }

        $this->assertSame('PUBLISHED', $version1->fresh()->status->value_code);
        $this->assertSame('DRAFT', $version2->fresh()->status->value_code);
        $this->assertSame(
            $version1->id,
            DB::table('workflow_rule_sets')
                ->where('id', $ruleSetId)
                ->value('default_workflow_version_id')
        );
        $this->assertSame(1, DB::table('workflow_publications')->count());
        $this->assertNull(
            DB::table('workflow_publications')->value('superseded_at')
        );
        $this->assertSame(
            [$version1->id],
            DB::table('workflow_instances')->pluck('workflow_version_id')->all()
        );
        $this->assertSame(1, DB::table('audit_logs')->count());
    }

    public function test_invalid_steps_and_rules_block_publishing(): void
    {
        [, $stepVersion] = $this->createWorkflow(
            'Leave Request',
            'Invalid Step Workflow'
        );
        DB::table('workflow_steps')->where(
            'workflow_version_id',
            $stepVersion->id
        )->update(['assigned_role_id' => null]);

        try {
            $this->versionService()->publishVersion($stepVersion, $this->actor());
            $this->fail('An approval step without an assignee must not publish.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('version', $exception->errors());
        }

        [, $ruleVersion, $ruleSetId] = $this->createWorkflow(
            'Leave Request',
            'Invalid Rule Workflow',
            withRule: true
        );
        DB::table('workflow_rule_conditions')
            ->whereIn(
                'workflow_rule_id',
                DB::table('workflow_rules')
                    ->select('id')
                    ->where('workflow_version_id', $ruleVersion->id)
            )
            ->update(['field_key' => 'unknown_field']);

        try {
            $this->versionService()->publishVersion($ruleVersion, $this->actor());
            $this->fail('An active rule with an unsupported condition must not publish.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('version', $exception->errors());
        }

        $this->assertSame('DRAFT', $stepVersion->fresh()->status->value_code);
        $this->assertSame('DRAFT', $ruleVersion->fresh()->status->value_code);
        $this->assertNull(
            DB::table('workflow_rule_sets')
                ->where('id', $ruleSetId)
                ->value('default_workflow_version_id')
        );
    }

    public function test_direct_user_step_without_saved_eligibility_cannot_be_published(): void
    {
        [, $version] = $this->createWorkflow(
            'Leave Request',
            'Legacy Direct User Workflow'
        );
        DB::table('workflow_steps')
            ->where('workflow_version_id', $version->id)
            ->update([
                'assignee_type' => 'USER',
                'assigned_role_id' => null,
                'assigned_user_id' => 1,
            ]);

        try {
            $this->versionService()->publishVersion($version, $this->actor());
            $this->fail('A direct-user step without saved eligibility must not publish.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('version', $exception->errors());
        }

        $this->assertSame('DRAFT', $version->fresh()->status->value_code);
    }

    public function test_published_and_superseded_versions_cannot_be_republished(): void
    {
        [, $version, $ruleSetId] = $this->createWorkflow(
            'Leave Request',
            'Immutable Workflow'
        );
        $service = $this->versionService();
        $service->publishVersion($version, $this->actor());

        try {
            $service->publishVersion($version, $this->actor());
            $this->fail('A Published version must not be republished.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('version', $exception->errors());
        }

        $version->update(['status_id' => $this->statusId('SUPERSEDED')]);

        try {
            $service->publishVersion($version, $this->actor());
            $this->fail('A Superseded version must not be republished.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('version', $exception->errors());
        }

        $this->assertSame(
            $version->id,
            DB::table('workflow_rule_sets')
                ->where('id', $ruleSetId)
                ->value('default_workflow_version_id')
        );
    }

    public function test_archived_workflow_and_inactive_rule_set_block_publication(): void
    {
        [$workflow, $archivedVersion] = $this->createWorkflow(
            'Leave Request',
            'Archived Workflow'
        );
        DB::table('workflows')
            ->where('id', $workflow->id)
            ->update(['status_id' => $this->statusId('ARCHIVED', 'WORKFLOW_STATUS')]);

        try {
            $this->versionService()->publishVersion($archivedVersion, $this->actor());
            $this->fail('An archived Workflow must not be published.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }

        [, $inactiveRuleSetVersion, $ruleSetId] = $this->createWorkflow(
            'Salary Advance',
            'Inactive Rule Set Workflow'
        );
        DB::table('workflow_rule_sets')
            ->where('id', $ruleSetId)
            ->update(['is_active' => false]);

        try {
            $this->versionService()->publishVersion(
                $inactiveRuleSetVersion,
                $this->actor()
            );
            $this->fail('A Workflow without an active Rule Set must not be published.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('version', $exception->errors());
        }

        $this->assertSame('DRAFT', $archivedVersion->fresh()->status->value_code);
        $this->assertSame('DRAFT', $inactiveRuleSetVersion->fresh()->status->value_code);
    }

    public function test_publishing_one_workflow_does_not_change_another_workflow(): void
    {
        [$workflow1, $version1, $ruleSet1] = $this->createWorkflow(
            'Leave Request',
            'First Workflow'
        );
        [$workflow2, $version2, $ruleSet2] = $this->createWorkflow(
            'Salary Advance',
            'Second Workflow'
        );
        $service = $this->versionService();
        $service->publishVersion($version1, $this->actor());
        $service->publishVersion($version2, $this->actor());
        $version1b = $this->createVersion($workflow1->id, 2, $ruleSet1);

        $service->publishVersion($version1b, $this->actor());

        $this->assertSame('SUPERSEDED', $version1->fresh()->status->value_code);
        $this->assertSame('PUBLISHED', $version1b->fresh()->status->value_code);
        $this->assertSame('PUBLISHED', $version2->fresh()->status->value_code);
        $this->assertSame(
            $version2->id,
            DB::table('workflow_rule_sets')
                ->where('id', $ruleSet2)
                ->value('default_workflow_version_id')
        );
    }

    public function test_publishing_does_not_take_over_a_different_workflow_for_the_same_request_type(): void
    {
        [$workflow1, $version1] = $this->createWorkflow(
            'Leave Request',
            'Current Workflow'
        );
        $requestTypeId = $workflow1->request_type_id;
        $this->versionService()->publishVersion($version1, $this->actor());
        [$workflow2, $otherVersion] = $this->createWorkflow(
            'Leave Request',
            'Other Workflow',
            requestTypeId: $requestTypeId
        );

        try {
            $this->versionService()->publishVersion($otherVersion, $this->actor());
            $this->fail('A second Workflow for the same Request Type must not take over its publication.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('version', $exception->errors());
        }

        $this->assertSame('PUBLISHED', $version1->fresh()->status->value_code);
        $this->assertSame('DRAFT', $otherVersion->fresh()->status->value_code);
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
            $table->boolean('is_active')->default(true);
        });

        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedBigInteger('user_id');
        });

        Schema::create('request_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('workflows', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id');
            $table->string('workflow_name', 150);
            $table->text('description')->nullable();
            $table->unsignedInteger('status_id');
            $table->timestamps();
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
            ]);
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
        });

        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_id')->unique();
            $table->unsignedInteger('workflow_version_id')->nullable();
        });

        foreach (['tasks', 'approval_actions', 'notifications'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('workflow_version_id')->nullable();
            });
        }
    }

    public function test_publishing_rejects_an_inactive_approver_role_without_partial_state(): void
    {
        [, $version, $ruleSetId] = $this->createWorkflow(
            'Leave Request',
            'Inactive Role Workflow'
        );
        DB::table('roles')->where('id', 1)->update(['is_active' => false]);

        try {
            $this->versionService()->publishVersion($version, $this->actor());
            $this->fail('A workflow with an inactive approver role must not publish.');
        } catch (ValidationException) {
        }

        $this->assertSame('DRAFT', $version->fresh()->status->value_code);
        $this->assertNull(
            DB::table('workflow_rule_sets')
                ->where('id', $ruleSetId)
                ->value('default_workflow_version_id')
        );
        $this->assertSame(
            0,
            DB::table('audit_logs')->where('action', 'PUBLISH')->count()
        );
    }

    private function createPublicationTable(): void
    {
        Schema::create('workflow_publications', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id');
            $table->unsignedInteger('workflow_id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamp('published_at');
            $table->timestamp('superseded_at')->nullable();
            $table->unsignedInteger('active_request_type_id')
                ->nullable()
                ->storedAs('CASE WHEN superseded_at IS NULL THEN request_type_id ELSE NULL END');
            $table->unique(
                'active_request_type_id',
                'workflow_publications_active_request_type_unique'
            );
        });
    }

    private function seedStatuses(): void
    {
        $workflowCategoryId = DB::table('lookup_categories')->insertGetId([
            'category_code' => 'WORKFLOW_STATUS',
        ]);
        $versionCategoryId = DB::table('lookup_categories')->insertGetId([
            'category_code' => 'WORKFLOW_VERSION_STATUS',
        ]);

        foreach (['DRAFT', 'ACTIVE', 'INACTIVE', 'ARCHIVED'] as $code) {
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

        DB::table('users')->insert(['id' => 1, 'name' => 'Approver']);
        DB::table('roles')->insert(['id' => 1, 'role_name' => 'Department Manager']);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
    }

    private function createWorkflow(
        string $requestTypeName,
        string $workflowName,
        bool $withRule = false,
        ?int $requestTypeId = null
    ): array {
        $requestTypeId ??= DB::table('request_types')->insertGetId([
            'type_name' => $requestTypeName,
            'is_active' => true,
        ]);
        $workflowId = DB::table('workflows')->insertGetId([
            'request_type_id' => $requestTypeId,
            'workflow_name' => $workflowName,
            'description' => $workflowName,
            'status_id' => $this->statusId('ACTIVE', 'WORKFLOW_STATUS'),
        ]);
        $ruleSet = DB::table('workflow_rule_sets')
            ->where('request_type_id', $requestTypeId)
            ->first();

        if (! $ruleSet) {
            $ruleSetId = DB::table('workflow_rule_sets')->insertGetId([
                'request_type_id' => $requestTypeId,
                'is_active' => true,
                'created_by' => 1,
            ]);
        } else {
            $ruleSetId = (int) $ruleSet->id;
        }

        $version = $this->createVersion($workflowId, 1, $ruleSetId, $withRule);

        return [
            Workflow::query()->findOrFail($workflowId),
            $version,
            $ruleSetId,
            $requestTypeId,
        ];
    }

    private function createVersion(
        int $workflowId,
        int $number,
        ?int $ruleSetId,
        bool $withRule = false
    ): WorkflowVersion {
        $versionId = DB::table('workflow_versions')->insertGetId([
            'workflow_id' => $workflowId,
            'version_number' => $number,
            'status_id' => $this->statusId('DRAFT'),
            'created_by' => 1,
        ]);
        DB::table('workflow_steps')->insert([
            'workflow_version_id' => $versionId,
            'step_order' => 1,
            'step_name' => 'Manager approval',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 1,
        ]);

        if ($withRule && $ruleSetId !== null) {
            $ruleId = DB::table('workflow_rules')->insertGetId([
                'workflow_rule_set_id' => $ruleSetId,
                'workflow_version_id' => $versionId,
                'rule_name' => 'Annual leave',
                'priority' => 1,
                'is_active' => true,
                'created_by' => 1,
            ]);
            DB::table('workflow_rule_conditions')->insert([
                'workflow_rule_id' => $ruleId,
                'condition_order' => 1,
                'field_key' => 'leave_type',
                'operator' => 'EQUALS',
                'condition_value' => 'Annual',
            ]);
        }

        return WorkflowVersion::query()->findOrFail($versionId);
    }

    private function addExistingRequestAndWorkflowActivity(
        int $requestTypeId,
        int $versionId
    ): void {
        DB::table('requests')->insert([
            'id' => 1,
            'request_type_id' => $requestTypeId,
        ]);
        DB::table('workflow_instances')->insert([
            'id' => 1,
            'request_id' => 1,
            'workflow_version_id' => $versionId,
        ]);
        DB::table('tasks')->insert(['workflow_version_id' => $versionId]);
        DB::table('approval_actions')->insert(['workflow_version_id' => $versionId]);
        DB::table('notifications')->insert(['workflow_version_id' => $versionId]);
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

    private function statusId(
        string $valueCode,
        string $categoryCode = 'WORKFLOW_VERSION_STATUS'
    ): int {
        return (int) DB::table('lookup_values')
            ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
            ->where('lookup_categories.category_code', $categoryCode)
            ->where('lookup_values.value_code', $valueCode)
            ->value('lookup_values.id');
    }
}
