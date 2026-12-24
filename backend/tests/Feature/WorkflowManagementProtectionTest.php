<?php

namespace Tests\Feature;

use App\Contracts\WorkflowRuleRepositoryInterface;
use App\Contracts\WorkflowStepRepositoryInterface;
use App\Contracts\WorkflowRepositoryInterface;
use App\Models\Workflow;
use App\Models\User;
use App\Models\WorkflowRule;
use App\Models\WorkflowStep;
use App\Models\WorkflowVersion;
use App\Services\WorkflowRuleService;
use App\Services\WorkflowStepService;
use App\Services\WorkflowService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkflowManagementProtectionTest extends TestCase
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

        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('category_code');
        });

        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id')->nullable();
            $table->string('value_code');
        });

        Schema::create('workflows', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id')->nullable();
            $table->unsignedInteger('status_id')->nullable();
            $table->string('workflow_name')->nullable();
        });

        Schema::create('request_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('workflow_versions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_id');
            $table->unsignedInteger('status_id');
            $table->unsignedInteger('version_number')->default(1);
        });

        Schema::create('workflow_steps', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->integer('step_order');
            $table->string('step_name');
            $table->timestamps();
            $table->unique(['workflow_version_id', 'step_order']);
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
    }

    public function test_draft_steps_can_move_up_and_down_in_approval_order(): void
    {
        $version = $this->createVersion('DRAFT');
        $steps = collect(['First', 'Second', 'Third'])->map(
            fn (string $name, int $index): WorkflowStep => WorkflowStep::query()->create([
                'workflow_version_id' => $version->id,
                'step_order' => $index + 1,
                'step_name' => $name,
            ])
        );
        $service = new WorkflowStepService(
            $this->createMock(WorkflowStepRepositoryInterface::class)
        );
        $actor = new User;
        $actor->id = 10;

        $service->moveStep($version, $steps[1], 'up', $actor, '127.0.0.1');

        $this->assertSame(
            ['Second', 'First', 'Third'],
            WorkflowStep::query()
                ->where('workflow_version_id', $version->id)
                ->orderBy('step_order')
                ->pluck('step_name')
                ->all()
        );

        $service->moveStep($version, $steps[1], 'down', $actor, '127.0.0.1');

        $this->assertSame(
            ['First', 'Second', 'Third'],
            WorkflowStep::query()
                ->where('workflow_version_id', $version->id)
                ->orderBy('step_order')
                ->pluck('step_name')
                ->all()
        );
        $this->assertSame(2, DB::table('audit_logs')->count());
    }

    public function test_published_steps_cannot_be_reordered(): void
    {
        $version = $this->createVersion('PUBLISHED');
        $step = WorkflowStep::query()->create([
            'workflow_version_id' => $version->id,
            'step_order' => 1,
            'step_name' => 'Approval',
        ]);
        $service = new WorkflowStepService(
            $this->createMock(WorkflowStepRepositoryInterface::class)
        );

        $this->expectException(ValidationException::class);

        $service->moveStep($version, $step, 'down', new User, '127.0.0.1');
    }

    public function test_published_rules_cannot_be_activated_or_deactivated(): void
    {
        $version = $this->createVersion('PUBLISHED');
        $rule = new WorkflowRule([
            'workflow_version_id' => $version->id,
            'is_active' => true,
        ]);
        $service = new WorkflowRuleService(
            $this->createMock(WorkflowRuleRepositoryInterface::class)
        );

        $this->expectException(ValidationException::class);

        $service->deactivateRule($version, $rule, new User, '127.0.0.1');
    }

    public function test_workflow_request_type_cannot_change_after_versions_exist(): void
    {
        $this->createVersion('DRAFT');
        DB::table('request_types')->insert([
            ['id' => 1, 'type_name' => 'Original', 'is_active' => true],
            ['id' => 2, 'type_name' => 'Replacement', 'is_active' => true],
        ]);
        $service = new WorkflowService(
            $this->createMock(WorkflowRepositoryInterface::class)
        );

        $this->expectException(ValidationException::class);

        $service->updateWorkflow(
            \App\Models\Workflow::query()->findOrFail(1),
            [
                'request_type_id' => 2,
                'workflow_name' => 'Workflow',
                'description' => null,
            ],
            new User,
            '127.0.0.1'
        );
    }

    public function test_unused_draft_workflow_can_be_deleted_with_an_audit_record(): void
    {
        $categoryId = DB::table('lookup_categories')->insertGetId([
            'category_code' => 'WORKFLOW_STATUS',
        ]);
        $statusId = DB::table('lookup_values')->insertGetId([
            'category_id' => $categoryId,
            'value_code' => 'DRAFT',
        ]);
        DB::table('workflows')->insert([
            'id' => 1,
            'request_type_id' => 1,
            'status_id' => $statusId,
            'workflow_name' => 'Unused draft',
        ]);

        $workflow = Workflow::query()->findOrFail(1);
        $actor = new User;
        $actor->id = 10;
        $service = new WorkflowService(
            $this->createMock(WorkflowRepositoryInterface::class)
        );

        $service->deleteUnusedDraftWorkflow($workflow, $actor, '127.0.0.1');

        $this->assertDatabaseMissing('workflows', ['id' => $workflow->id]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $actor->id,
            'action' => 'WORKFLOW_DELETED',
            'target_type' => Workflow::class,
            'target_id' => $workflow->id,
        ]);
    }

    public function test_workflow_with_versions_cannot_be_deleted(): void
    {
        $version = $this->createVersion('DRAFT');
        $workflow = Workflow::query()->findOrFail($version->workflow_id);
        $actor = new User;
        $actor->id = 10;
        $service = new WorkflowService(
            $this->createMock(WorkflowRepositoryInterface::class)
        );

        try {
            $service->deleteUnusedDraftWorkflow($workflow, $actor, '127.0.0.1');
            $this->fail('A workflow with versions was deleted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }

        $this->assertDatabaseHas('workflows', ['id' => $workflow->id]);
        $this->assertDatabaseHas('workflow_versions', ['id' => $version->id]);
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    private function createVersion(string $statusCode): WorkflowVersion
    {
        $categoryId = DB::table('lookup_categories')->insertGetId([
            'category_code' => 'WORKFLOW_STATUS',
        ]);

        $statusId = DB::table('lookup_values')->insertGetId([
            'category_id' => $categoryId,
            'value_code' => $statusCode,
        ]);

        DB::table('workflows')->insert([
            'id' => 1,
            'request_type_id' => 1,
            'status_id' => $statusId,
        ]);

        $versionId = DB::table('workflow_versions')->insertGetId([
            'workflow_id' => 1,
            'status_id' => $statusId,
        ]);

        return WorkflowVersion::query()->findOrFail($versionId);
    }
}
