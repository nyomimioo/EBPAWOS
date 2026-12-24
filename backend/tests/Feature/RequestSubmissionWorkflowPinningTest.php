<?php

namespace Tests\Feature;

use App\Contracts\WorkflowVersionRepositoryInterface;
use App\Models\Request as EmployeeRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\RequestSubmissionService;
use App\Services\WorkflowVersionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSystemMessageFixtures;
use Tests\TestCase;

class RequestSubmissionWorkflowPinningTest extends TestCase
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

    public function test_submission_creates_instance_and_first_task_pinned_to_published_v1(): void
    {
        [$workflow, $version] = $this->createPublishedWorkflow();

        $response = $this->actingAs($this->employee())
            ->post(route('requests.store'), $this->submissionData());

        $request = EmployeeRequest::query()->firstOrFail();
        $instance = $request->workflowInstance()->firstOrFail();
        $task = $request->tasks()->firstOrFail();
        $schemaVersionId = (int) DB::table('request_form_schema_versions')
            ->where('request_form_schema_id', 1)
            ->where('version_number', 1)
            ->value('id');

        $response->assertRedirect(route('requests.show', $request));
        $this->assertSame($schemaVersionId, (int) $request->request_form_schema_version_id);
        $this->assertSame($version->id, $instance->workflow_version_id);
        $this->assertSame($version->id, $task->workflow_version_id);
        $this->assertSame($instance->id, $task->workflow_instance_id);
        $this->assertFalse(Schema::hasTable('approval_routes'));
        $this->assertNull($instance->approval_route_id);
        $this->assertSame(1, $task->workflow_step_id);
        $this->assertSame(2, $task->assigned_to);
        $this->assertSame($request->id, $task->request_id);
        $this->assertSame(0, DB::table('workflow_instance_histories')->count());
        $this->assertSame(1, DB::table('request_status_histories')->count());
    }

    public function test_annual_balance_uses_only_approved_annual_leave_and_resets_after_the_wait(): void
    {
        $this->createWorkflowWithoutPublishedVersion();
        DB::table('annual_leave_policies')->insert([
            'effective_year' => 2026,
            'effective_date' => '2026-01-01',
            'entitlement_days' => 20,
            'waiting_period_months' => 3,
            'is_active' => true,
        ]);

        $approved = $this->statusId('APPROVED', 'REQUEST_STATUS');
        $submitted = $this->statusId('SUBMITTED', 'REQUEST_STATUS');
        foreach ([
            [
                'leave_type' => 'Annual',
                'start_date' => '2026-01-05',
                'end_date' => '2026-01-16',
                'status_id' => $approved,
            ],
            [
                'leave_type' => 'Annual',
                'start_date' => '2026-01-20',
                'end_date' => '2026-01-27',
                'status_id' => $approved,
            ],
            [
                'leave_type' => 'Annual',
                'start_date' => '2026-02-02',
                'end_date' => '2026-02-06',
                'status_id' => $submitted,
            ],
            [
                'leave_type' => 'Sick',
                'start_date' => '2026-02-09',
                'end_date' => '2026-02-18',
                'status_id' => $approved,
            ],
        ] as $index => $leave) {
            DB::table('requests')->insert([
                'reference_number' => 'REQ-ANNUAL-BALANCE-'.$index,
                'user_id' => 1,
                'submitted_role_id' => 2,
                'request_type_id' => 1,
                'department_id' => 1,
                'title' => 'Annual balance fixture',
                'request_data' => json_encode([
                    'leave_type' => $leave['leave_type'],
                    'start_date' => $leave['start_date'],
                    'end_date' => $leave['end_date'],
                ]),
                'status_id' => $leave['status_id'],
                'submitted_at' => now(),
            ]);
        }

        $balanceService = app(\App\Services\AnnualLeaveBalanceService::class);
        $beforeReset = $balanceService->balanceFor(
            $this->employee(),
            Carbon::parse('2026-04-26')
        );
        $this->assertSame(0, $beforeReset['remaining_days']);
        $this->assertSame('2026-04-27', $beforeReset['eligible_again_at']?->toDateString());

        $afterReset = $balanceService->balanceFor(
            $this->employee(),
            Carbon::parse('2026-04-27')
        );
        $this->assertSame(20, $afterReset['remaining_days']);
        $this->assertNull($afterReset['eligible_again_at']);
    }

    public function test_exhaustion_wait_period_carries_over_into_the_next_policy_year(): void
    {
        $this->createWorkflowWithoutPublishedVersion();
        DB::table('annual_leave_policies')->insert([
            'effective_year' => 2026,
            'effective_date' => '2026-01-01',
            'entitlement_days' => 20,
            'waiting_period_months' => 3,
            'is_active' => true,
        ]);
        DB::table('requests')->insert([
            'reference_number' => 'REQ-ANNUAL-CROSS-YEAR',
            'user_id' => 1,
            'submitted_role_id' => 2,
            'request_type_id' => 1,
            'department_id' => 1,
            'title' => 'Annual Leave exhausting entitlement',
            'request_data' => json_encode([
                'leave_type' => 'Annual',
                'start_date' => '2026-12-12',
                'end_date' => '2026-12-31',
            ]),
            'status_id' => $this->statusId('APPROVED', 'REQUEST_STATUS'),
            'submitted_at' => now(),
        ]);

        $balanceService = app(\App\Services\AnnualLeaveBalanceService::class);
        $duringWait = $balanceService->balanceFor(
            $this->employee(),
            Carbon::parse('2027-01-31')
        );
        $this->assertSame(0, $duringWait['remaining_days']);
        $this->assertSame('2027-03-31', $duringWait['eligible_again_at']?->toDateString());

        $afterWait = $balanceService->balanceFor(
            $this->employee(),
            Carbon::parse('2027-03-31')
        );
        $this->assertSame(20, $afterWait['remaining_days']);
        $this->assertNull($afterWait['eligible_again_at']);
    }

    public function test_submission_is_rejected_when_annual_leave_exceeds_remaining_balance(): void
    {
        $this->createPublishedWorkflow();
        DB::table('annual_leave_policies')->insert([
            'effective_year' => 2026,
            'effective_date' => '2026-01-01',
            'entitlement_days' => 20,
            'waiting_period_months' => 12,
            'is_active' => true,
        ]);
        DB::table('requests')->insert([
            'reference_number' => 'REQ-ANNUAL-BALANCE-USED',
            'user_id' => 1,
            'submitted_role_id' => 2,
            'request_type_id' => 1,
            'department_id' => 1,
            'title' => 'Previously approved Annual Leave',
            'request_data' => json_encode([
                'leave_type' => 'Annual',
                'start_date' => '2026-01-05',
                'end_date' => '2026-01-16',
            ]),
            'status_id' => $this->statusId('APPROVED', 'REQUEST_STATUS'),
            'submitted_at' => now(),
        ]);

        $data = $this->submissionData();
        $data['request_data']['start_date'] = '2026-12-20';
        $data['request_data']['end_date'] = '2026-12-28';

        $this->actingAs($this->employee())
            ->get(route('requests.create', ['request_type_id' => 1]))
            ->assertOk()
            ->assertSee('Annual Leave balance: 8 of 20 day(s) remaining');

        $this->actingAs($this->employee())
            ->from(route('requests.create', ['request_type_id' => 1]))
            ->post(route('requests.store'), $data)
            ->assertSessionHasErrors('request_data.end_date');

        $this->assertSame(1, DB::table('requests')->count());
        $this->assertSame(0, DB::table('workflow_instances')->count());
    }

    public function test_approval_is_rejected_if_approved_leave_consumes_the_remaining_balance(): void
    {
        $this->createPublishedWorkflow();
        DB::table('annual_leave_policies')->insert([
            'effective_year' => 2026,
            'effective_date' => '2026-01-01',
            'entitlement_days' => 20,
            'waiting_period_months' => 12,
            'is_active' => true,
        ]);
        $data = $this->submissionData();
        $data['request_data']['start_date'] = '2026-12-20';
        $data['request_data']['end_date'] = '2026-12-27';
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $data)
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');

        DB::table('requests')->insert([
            'reference_number' => 'REQ-ANNUAL-BALANCE-APPROVAL',
            'user_id' => 1,
            'submitted_role_id' => 2,
            'request_type_id' => 1,
            'department_id' => 1,
            'title' => 'Previously approved Annual Leave',
            'request_data' => json_encode([
                'leave_type' => 'Annual',
                'start_date' => '2026-01-05',
                'end_date' => '2026-01-17',
            ]),
            'status_id' => $this->statusId('APPROVED', 'REQUEST_STATUS'),
            'submitted_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail(2))
            ->from(route('tasks.show', $taskId))
            ->post(route('tasks.approve', $taskId), ['comments' => 'Approve Annual Leave.'])
            ->assertSessionHasErrors('request_data.end_date');

        $this->assertSame(0, DB::table('approval_actions')->count());
        $this->assertSame('SUBMITTED', $this->lookupCode(
            'REQUEST_STATUS',
            DB::table('requests')->where('reference_number', '!=', 'REQ-ANNUAL-BALANCE-APPROVAL')->value('status_id')
        ));
    }

    public function test_requesters_cannot_forge_a_request_form_schema_version_id(): void
    {
        $this->createPublishedWorkflow();
        $data = $this->submissionData();
        $data['request_form_schema_version_id'] = 999;

        $this->actingAs($this->employee())
            ->from(route('requests.create', ['request_type_id' => 1]))
            ->post(route('requests.store'), $data)
            ->assertSessionHasErrors('request_form_schema_version_id');

        $this->assertNoSubmissionArtifacts();
    }

    public function test_request_index_and_details_respect_selected_role_department_scope(): void
    {
        $typeId = DB::table('request_types')->insertGetId([
            'type_name' => 'Leave Request',
            'is_active' => true,
        ]);
        $otherRequesterId = DB::table('users')->insertGetId([
            'name' => 'Other department requester',
            'department_id' => 2,
            'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
            'password' => 'password',
        ]);
        DB::table('permission_role')->insert([
            'role_id' => 1,
            'permission_id' => 2,
        ]);
        DB::table('requests')->insertGetId([
            'reference_number' => 'REQ-SCOPE-INSIDE',
            'user_id' => 1,
            'request_type_id' => $typeId,
            'department_id' => 1,
            'title' => 'Department one request',
            'description' => 'Visible to the assigned manager.',
            'request_data' => json_encode([]),
            'status_id' => $this->statusId('SUBMITTED', 'REQUEST_STATUS'),
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $outsideRequestId = DB::table('requests')->insertGetId([
            'reference_number' => 'REQ-SCOPE-OUTSIDE',
            'user_id' => $otherRequesterId,
            'request_type_id' => $typeId,
            'department_id' => 2,
            'title' => 'Department two request',
            'description' => 'Not visible to the assigned manager.',
            'request_data' => json_encode([]),
            'status_id' => $this->statusId('SUBMITTED', 'REQUEST_STATUS'),
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $manager = User::query()->findOrFail(2);
        $this->actingAs($manager)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->get(route('requests.index', ['search' => 'REQ-SCOPE']))
            ->assertOk()
            ->assertSee('REQ-SCOPE-INSIDE')
            ->assertDontSee('REQ-SCOPE-OUTSIDE');

        $this->actingAs($manager)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->get(route('requests.index', ['department_id' => 2]))
            ->assertSessionHasErrors('department_id');

        $this->actingAs($manager)
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->get(route('requests.show', $outsideRequestId))
            ->assertNotFound();
    }

    public function test_returned_request_form_keeps_rendering_its_pinned_version_after_a_new_publication(): void
    {
        $this->createPublishedWorkflow();
        $request = $this->submitRequest($this->submissionData());
        $this->createFormSchemaVersion(1, 2, 'PUBLISHED', [[
            'field_key' => 'new_version_only',
            'label' => 'New version only',
            'field_type' => 'text',
            'is_required' => true,
        ]]);
        $this->returnRequest($request);

        $this->actingAs($this->employee())
            ->get(route('requests.show', $request))
            ->assertOk()
            ->assertSee('name="request_data[leave_type]"', false)
            ->assertSee('name="request_data[start_date]"', false)
            ->assertDontSee('name="request_data[new_version_only]"', false)
            ->assertDontSee('New version only');

        $this->assertSame(
            1,
            (int) $request->fresh()->request_form_schema_version_id
        );
    }

    public function test_returned_request_validation_uses_the_pinned_version_not_a_newer_schema(): void
    {
        $this->createPublishedWorkflow();
        $request = $this->submitRequest($this->submissionData());
        $pinnedVersionId = (int) $request->request_form_schema_version_id;
        $this->createFormSchemaVersion(1, 2, 'PUBLISHED', [[
            'field_key' => 'new_version_required',
            'label' => 'New version required',
            'field_type' => 'text',
            'is_required' => true,
        ]]);
        $this->returnRequest($request);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.resubmit', $request), [
                'request_type_id' => 1,
                'title' => 'Corrected request',
                'description' => 'Corrected using the original form.',
                'request_data' => $this->submissionData()['request_data'],
            ])
            ->assertRedirect(route('requests.show', $request))
            ->assertSessionHasNoErrors();

        $this->assertSame($pinnedVersionId, (int) $request->fresh()->request_form_schema_version_id);
        $this->assertSame(1, DB::table('requests')->count());
        $this->assertSame(1, DB::table('workflow_instances')->count());
        $this->assertSame(2, DB::table('tasks')->count());
        $this->assertSame(1, DB::table('approval_actions')->count());
    }

    public function test_failed_pinned_resubmission_creates_no_duplicate_or_workflow_records(): void
    {
        $this->createPublishedWorkflowForFormSchema('General Request', [[
            'field_key' => 'required_value',
            'label' => 'Required value',
            'field_type' => 'text',
            'is_required' => true,
        ]]);
        $request = $this->submitRequest([
            'request_type_id' => 1,
            'title' => 'Initial request',
            'request_data' => ['required_value' => 'Original value'],
        ]);
        $this->returnRequest($request);
        $originalRequestData = $request->fresh()->request_data;

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->from(route('requests.show', $request))
            ->post(route('requests.resubmit', $request), [
                'request_type_id' => 1,
                'title' => 'Invalid correction',
                'request_data' => [],
            ])
            ->assertSessionHasErrors('request_data.required_value');

        $this->assertSame($originalRequestData, $request->fresh()->request_data);
        $this->assertSame(1, DB::table('requests')->count());
        $this->assertSame(1, DB::table('workflow_instances')->count());
        $this->assertSame(1, DB::table('tasks')->count());
        $this->assertSame(1, DB::table('approval_actions')->count());
    }

    public function test_legacy_returned_requests_use_only_safe_registry_fields(): void
    {
        $this->createPublishedWorkflow();
        $request = $this->submitRequest($this->submissionData());
        $this->returnRequest($request);
        DB::table('requests')
            ->where('id', $request->id)
            ->update(['request_form_schema_version_id' => null]);

        $this->actingAs($this->employee())
            ->get(route('requests.show', $request))
            ->assertOk()
            ->assertSee('name="request_data[leave_type]"', false)
            ->assertSee('name="request_data[reason]"', false)
            ->assertDontSee('cannot be safely resubmitted');

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.resubmit', $request), [
                'request_type_id' => 1,
                'title' => 'Corrected legacy request',
                'request_data' => $this->submissionData()['request_data'],
            ])
            ->assertRedirect(route('requests.show', $request))
            ->assertSessionHasNoErrors();

        $this->assertNull($request->fresh()->request_form_schema_version_id);
        $this->assertSame(1, DB::table('requests')->count());
        $this->assertSame(1, DB::table('workflow_instances')->count());
        $this->assertSame(2, DB::table('tasks')->count());
        $this->assertSame(1, DB::table('approval_actions')->count());
    }

    public function test_unsafe_legacy_data_and_cross_request_type_pins_fail_without_workflow_changes(): void
    {
        $this->createPublishedWorkflow();
        $request = $this->submitRequest($this->submissionData());
        $this->returnRequest($request);
        $otherTypeId = (int) DB::table('request_types')->insertGetId([
            'type_name' => 'Other Request',
            'is_active' => true,
        ]);
        $otherVersionId = $this->createFormSchemaVersion($otherTypeId, 1, 'PUBLISHED', [[
            'field_key' => 'other_value',
            'label' => 'Other value',
            'field_type' => 'text',
        ]]);

        DB::table('requests')->where('id', $request->id)->update([
            'request_form_schema_version_id' => null,
            'request_data' => json_encode([
                ...$this->submissionData()['request_data'],
                'legacy_custom_key' => 'cannot be reconstructed',
            ]),
        ]);
        $this->actingAs($this->employee())
            ->get(route('requests.show', $request))
            ->assertOk()
            ->assertSee('cannot be safely resubmitted');
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.resubmit', $request), [
                'request_type_id' => 1,
                'title' => 'Unsafe legacy request',
                'request_data' => $this->submissionData()['request_data'],
            ])
            ->assertSessionHasErrors('request');

        DB::table('requests')->where('id', $request->id)->update([
            'request_form_schema_version_id' => $otherVersionId,
            'request_data' => json_encode($this->submissionData()['request_data']),
        ]);
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.resubmit', $request), [
                'request_type_id' => 1,
                'title' => 'Wrong schema type',
                'request_data' => $this->submissionData()['request_data'],
            ])
            ->assertSessionHasErrors('request');

        $futureVersionId = $this->createFormSchemaVersion(1, 2, 'PUBLISHED', [[
            'field_key' => 'future_value',
            'label' => 'Future value',
            'field_type' => 'text',
        ]]);
        DB::table('request_form_schema_versions')
            ->where('id', $futureVersionId)
            ->update(['published_at' => now()->addDay()]);
        DB::table('requests')->where('id', $request->id)->update([
            'request_form_schema_version_id' => $futureVersionId,
        ]);
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.resubmit', $request), [
                'request_type_id' => 1,
                'title' => 'Future schema pin',
                'request_data' => ['future_value' => 'Not valid'],
            ])
            ->assertSessionHasErrors('request');

        $this->assertSame(1, DB::table('requests')->count());
        $this->assertSame(1, DB::table('workflow_instances')->count());
        $this->assertSame(1, DB::table('tasks')->count());
        $this->assertSame(1, DB::table('approval_actions')->count());
    }

    public function test_request_form_renders_only_ordered_published_fields(): void
    {
        $this->createPublishedWorkflow();
        $this->createFormSchemaVersion(1, 2, 'DRAFT', [[
            'field_key' => 'draft_only',
            'label' => 'Draft only field',
            'field_type' => 'text',
        ]]);

        $response = $this->actingAs($this->employee())
            ->get(route('requests.create', ['request_type_id' => 1]))
            ->assertOk()
            ->assertSee('Leave type')
            ->assertSee('name="request_data[leave_type]"', false)
            ->assertSee('name="request_data[start_date]"', false)
            ->assertSee('name="request_data[reason]"', false)
            ->assertSee('Annual leave')
            ->assertDontSee('Draft only field');

        $html = $response->getContent();
        $this->assertLessThan(
            strpos($html, 'name="request_data[reason]"'),
            strpos($html, 'name="request_data[start_date]"')
        );
    }

    public function test_request_type_catalog_shows_only_ready_types_and_supports_search(): void
    {
        $this->createPublishedWorkflowForFormSchema('Equipment Request', [[
            'field_key' => 'purpose',
            'label' => 'Purpose',
            'field_type' => 'text',
            'is_required' => true,
        ]]);
        DB::table('request_types')->where('id', 1)->update([
            'description' => 'Request equipment for work.',
        ]);
        DB::table('request_types')->insert([
            'type_name' => 'Draft-only Request',
            'description' => 'This type has no published workflow.',
            'is_active' => true,
        ]);
        DB::table('request_types')->insert([
            'type_name' => 'Inactive Request',
            'description' => 'This type is inactive.',
            'is_active' => false,
        ]);

        $this->actingAs($this->employee())
            ->get(route('requests.create'))
            ->assertOk()
            ->assertSee('Equipment Request')
            ->assertSee('Request equipment for work.')
            ->assertDontSee('Draft-only Request')
            ->assertDontSee('Inactive Request');

        $this->actingAs($this->employee())
            ->get(route('requests.create', ['search' => 'Draft-only']))
            ->assertOk()
            ->assertSee('No available Request Types match your search.')
            ->assertDontSee('Draft-only Request');

        $this->actingAs($this->employee())
            ->get(route('requests.create', ['search' => 'Equipment']))
            ->assertOk()
            ->assertSee('Equipment Request')
            ->assertDontSee('Draft-only Request');
    }

    public function test_incomplete_active_approval_route_hides_type_and_blocks_submission(): void
    {
        [, $version] = $this->createPublishedWorkflow();
        Schema::table('workflow_rules', function (Blueprint $table): void {
            $table->unsignedInteger('target_approval_route_id')->nullable();
        });
        Schema::create('approval_routes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->string('route_key', 80);
            $table->string('route_name', 150);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        $defaultRouteId = DB::table('approval_routes')->insertGetId([
            'workflow_version_id' => $version->id,
            'route_key' => 'default',
            'route_name' => 'Default Route',
            'is_default' => true,
            'is_active' => true,
        ]);
        DB::table('workflow_steps')
            ->where('workflow_version_id', $version->id)
            ->update([
                'approval_route_id' => $defaultRouteId,
                'route_step_order' => 1,
            ]);

        $this->actingAs($this->employee())
            ->get(route('requests.create'))
            ->assertOk()
            ->assertSee('Leave Request');

        DB::table('approval_routes')->insert([
            'workflow_version_id' => $version->id,
            'route_key' => 'incomplete',
            'route_name' => 'Incomplete Route',
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->actingAs($this->employee())
            ->get(route('requests.create'))
            ->assertOk()
            ->assertDontSee('Leave Request');

        $this->actingAs($this->employee())
            ->from(route('requests.create', ['request_type_id' => 1]))
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasErrors('request_type_id');

        $this->assertNoSubmissionArtifacts();
    }

    public function test_inactive_request_types_and_types_without_published_forms_are_unavailable(): void
    {
        $this->createWorkflowWithoutPublishedVersion();
        DB::table('request_types')->where('id', 1)->update(['is_active' => false]);
        DB::table('request_types')->insert([
            'id' => 2,
            'type_name' => 'No Published Form',
            'is_active' => true,
        ]);

        $this->actingAs($this->employee())
            ->get(route('requests.create', ['request_type_id' => 1]))
            ->assertOk()
            ->assertDontSee('Leave Request')
            ->assertDontSee('name="request_data[start_date]"', false);

        $this->actingAs($this->employee())
            ->get(route('requests.create', ['request_type_id' => 2]))
            ->assertOk()
            ->assertSee('This Request Type is not available for submission.')
            ->assertDontSee('No Published Form')
            ->assertDontSee('name="title"', false);

        $this->actingAs($this->employee())
            ->from(route('requests.create', ['request_type_id' => 2]))
            ->post(route('requests.store'), [
                'request_type_id' => 2,
                'title' => 'No schema',
            ])
            ->assertSessionHasErrors('request_type_id');

        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), [
                'request_type_id' => 1,
                'title' => 'Inactive type',
            ])
            ->assertSessionHasErrors('request_type_id');

        $this->assertNoSubmissionArtifacts();
    }

    public function test_requesters_cannot_supply_workflow_route_or_approver_identifiers(): void
    {
        $this->createPublishedWorkflow();

        $this->actingAs($this->employee())
            ->from(route('requests.create', ['request_type_id' => 1]))
            ->post(route('requests.store'), array_merge(
                $this->submissionData(),
                [
                    'workflow_id' => 1,
                    'workflow_version_id' => 1,
                    'approval_route_id' => 1,
                    'approver_id' => 2,
                ]
            ))
            ->assertSessionHasErrors([
                'workflow_id',
                'workflow_version_id',
                'approval_route_id',
                'approver_id',
            ]);

        $this->assertNoSubmissionArtifacts();
    }

    public function test_required_fields_are_enforced_and_optional_fields_may_be_omitted(): void
    {
        $this->createPublishedWorkflowForFormSchema('General Request', [
            [
                'field_key' => 'purpose',
                'label' => 'Purpose',
                'field_type' => 'text',
                'is_required' => true,
            ],
            [
                'field_key' => 'details',
                'label' => 'Optional details',
                'field_type' => 'textarea',
            ],
        ]);

        $this->actingAs($this->employee())
            ->from(route('requests.create', ['request_type_id' => 1]))
            ->post(route('requests.store'), [
                'request_type_id' => 1,
                'title' => 'Missing purpose',
                'request_data' => [],
            ])
            ->assertSessionHasErrors('request_data.purpose');
        $this->assertNoSubmissionArtifacts();

        $this->actingAs($this->employee())
            ->post(route('requests.store'), [
                'request_type_id' => 1,
                'title' => 'Optional omitted',
                'description' => 'Existing request description',
                'request_data' => ['purpose' => 'Equipment purchase'],
            ])
            ->assertSessionHasNoErrors();

        $request = EmployeeRequest::query()->firstOrFail();
        $this->assertSame(['purpose' => 'Equipment purchase'], $request->request_data);
        $this->assertSame('Existing request description', $request->description);
        $this->assertSame(1, DB::table('workflow_instances')->count());
        $this->assertSame(1, DB::table('tasks')->count());
        $this->assertSame(1, DB::table('notifications')->count());
    }

    public function test_all_registered_input_types_render_and_submit_using_request_data_keys(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Equipment Request',
            $this->allInputTypeFields()
        );

        $this->actingAs($this->employee())
            ->get(route('requests.create', ['request_type_id' => 1]))
            ->assertOk()
            ->assertSee('name="request_data[short_text]"', false)
            ->assertSee('name="request_data[long_text]"', false)
            ->assertSee('name="request_data[whole_number]"', false)
            ->assertSee('name="request_data[amount]"', false)
            ->assertSee('name="request_data[requested_date]"', false)
            ->assertSee('name="request_data[requested_time]"', false)
            ->assertSee('name="request_data[location]"', false)
            ->assertSee('name="request_data[delivery]"', false)
            ->assertSee('name="request_data[confirmed]"', false)
            ->assertSee('On site')
            ->assertDontSee('Inactive option');

        $data = [
            'request_type_id' => 1,
            'title' => 'Equipment request',
            'description' => 'Request a work device.',
            'request_data' => [
                'short_text' => 'Laptop',
                'long_text' => 'A laptop for field work.',
                'whole_number' => '4',
                'amount' => '2.25',
                'requested_date' => '2026-12-01',
                'requested_time' => '09:30',
                'location' => 'onsite',
                'delivery' => 'remote',
                'confirmed' => '1',
            ],
        ];

        $this->actingAs($this->employee())
            ->post(route('requests.store'), $data)
            ->assertSessionHasNoErrors();

        $request = EmployeeRequest::query()->firstOrFail();
        $this->assertSame($data['request_data'], $request->request_data);
        $this->assertSame(1, DB::table('workflow_instances')->count());
        $this->assertSame(1, DB::table('tasks')->count());
    }

    public function test_each_field_type_enforces_its_server_side_validation(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Equipment Request',
            $this->allInputTypeFields()
        );
        config(['request_form_schemas.numeric.max_decimal_places' => 2]);

        $validData = [
            'request_type_id' => 1,
            'title' => 'Equipment request',
            'request_data' => [
                'short_text' => 'Laptop',
                'long_text' => 'A laptop for field work.',
                'whole_number' => '4',
                'amount' => '2.25',
                'requested_date' => '2026-12-01',
                'requested_time' => '09:30',
                'location' => 'onsite',
                'delivery' => 'remote',
                'confirmed' => '1',
            ],
        ];

        $invalidValues = [
            ['short_text', 'x'],
            ['long_text', 'abc'],
            ['whole_number', '1.2'],
            ['amount', '1e2'],
            ['amount', '0.49'],
            ['amount', '2.51'],
            ['amount', '1.234'],
            ['requested_date', '2026-02-30'],
            ['requested_time', '26:00'],
            ['location', 'inactive'],
            ['location', 'remote'],
            ['confirmed', '0'],
        ];

        foreach ($invalidValues as [$key, $value]) {
            $data = $validData;
            $data['request_data'][$key] = $value;
            $this->actingAs($this->employee())
                ->from(route('requests.create', ['request_type_id' => 1]))
                ->post(route('requests.store'), $data)
                ->assertSessionHasErrors("request_data.$key");
            $this->assertNoSubmissionArtifacts();
        }
    }

    public function test_unknown_and_computed_fields_are_rejected_before_submission(): void
    {
        $this->createPublishedWorkflowForFormSchema('Equipment Request', [
            [
                'field_key' => 'description',
                'label' => 'Request description',
                'field_type' => 'text',
            ],
            [
                'field_key' => 'start_date',
                'label' => 'Start date',
                'field_type' => 'date',
            ],
            [
                'field_key' => 'end_date',
                'label' => 'End date',
                'field_type' => 'date',
            ],
            [
                'field_key' => 'computed_total',
                'label' => 'Computed total',
                'field_type' => 'decimal',
                'source' => 'COMPUTED',
                'calculator_key' => 'date_duration_days',
                'validation_config' => [
                    'start_field' => 'start_date',
                    'end_field' => 'end_date',
                ],
            ],
        ]);

        foreach ([
            ['unknown_key' => 'tampered'],
            ['computed_total' => '10'],
        ] as $extra) {
            $this->actingAs($this->employee())
                ->from(route('requests.create', ['request_type_id' => 1]))
                ->post(route('requests.store'), [
                    'request_type_id' => 1,
                    'title' => 'Computed fields',
                    'request_data' => ['description' => 'Work device', ...$extra],
                ])
                ->assertSessionHasErrors(array_key_first($extra) === 'computed_total'
                    ? 'request_data.computed_total'
                    : 'request_data.unknown_key');
            $this->assertNoSubmissionArtifacts();
        }

        $this->actingAs($this->employee())
            ->from(route('requests.create', ['request_type_id' => 1]))
            ->post(route('requests.store'), [
                'request_type_id' => 1,
                'title' => 'Identifier tampering',
                'request_form_schema_id' => 999,
                'request_form_schema_version_id' => 999,
                'request_form_field_id' => 999,
                'request_form_field_option_id' => 999,
                'request_data' => ['description' => 'Work device'],
            ])
            ->assertSessionHasErrors([
                'request_form_schema_id',
                'request_form_schema_version_id',
                'request_form_field_id',
                'request_form_field_option_id',
            ]);
        $this->assertNoSubmissionArtifacts();
    }

    public function test_submission_keeps_workflow_pinned_schema_when_a_newer_form_is_published(): void
    {
        $this->createPublishedWorkflow();
        $versionOneId = (int) DB::table('request_form_schema_versions')
            ->where('request_form_schema_id', 1)
            ->where('version_number', 1)
            ->value('id');
        $this->createFormSchemaVersion(1, 2, 'PUBLISHED', $this->defaultLeaveFormFields());

        $request = app(RequestSubmissionService::class)->submit(
            $this->submissionData(),
            $this->employee(),
            Role::query()->findOrFail(2),
            '127.0.0.1',
            $versionOneId
        );

        $this->assertSame(
            $versionOneId,
            (int) $request->request_form_schema_version_id
        );
        $this->assertSame(1, DB::table('workflow_instances')->count());
    }

    public function test_manager_cannot_submit_leave_under_the_employee_role(): void
    {
        $this->createPublishedWorkflow();
        DB::table('role_user')->insert([
            'user_id' => 1,
            'role_id' => 1,
        ]);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasErrors('request_type_id');

        $this->assertNoSubmissionArtifacts();
    }

    public function test_request_submission_migration_grants_view_and_submit_to_manager_and_officer_roles(): void
    {
        $migration = require database_path(
            'migrations/2026_12_23_040000_grant_request_submission_to_officer_roles.php'
        );
        $migration->up();

        foreach ([1, 3, 4, 5] as $roleId) {
            foreach (['requests.view', 'requests.submit'] as $permissionName) {
                $permissionId = DB::table('permissions')
                    ->where('permission_name', $permissionName)
                    ->value('id');

                $this->assertDatabaseHas('permission_role', [
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }

    public function test_manager_and_officer_roles_can_submit_leave_requests_in_their_selected_role(): void
    {
        $this->createPublishedWorkflow();
        $migration = require database_path(
            'migrations/2026_12_23_040000_grant_request_submission_to_officer_roles.php'
        );
        $migration->up();

        foreach ([1, 3, 4, 5] as $roleId) {
            DB::table('role_user')->insert([
                'user_id' => 1,
                'role_id' => $roleId,
                'assigned_at' => now(),
            ]);

            $this->actingAs($this->employee())
                ->withSession([User::SELECTED_ROLE_SESSION_KEY => $roleId])
                ->get(route('requests.create'))
                ->assertOk()
                ->assertSee('Submit a Request');

            $this->actingAs($this->employee())
                ->withSession([User::SELECTED_ROLE_SESSION_KEY => $roleId])
                ->post(route('requests.store'), $this->submissionData('Officer leave'))
                ->assertRedirect();

            $this->assertDatabaseHas('requests', [
                'user_id' => 1,
                'submitted_role_id' => $roleId,
                'request_type_id' => 1,
            ]);
        }
    }

    public function test_finance_and_it_officers_can_submit_non_leave_requests(): void
    {
        $this->createPublishedWorkflowForFormSchema('Department Change', [[
            'field_key' => 'details',
            'label' => 'Details',
            'field_type' => 'textarea',
            'is_required' => true,
            'is_conditionable' => false,
            'source' => 'INPUT',
        ]]);
        $migration = require database_path(
            'migrations/2026_12_23_040000_grant_request_submission_to_officer_roles.php'
        );
        $migration->up();

        foreach ([4, 5] as $roleId) {
            DB::table('role_user')->insert([
                'user_id' => 1,
                'role_id' => $roleId,
                'assigned_at' => now(),
            ]);

            $this->actingAs($this->employee())
                ->withSession([User::SELECTED_ROLE_SESSION_KEY => $roleId])
                ->post(route('requests.store'), [
                    'request_type_id' => 1,
                    'title' => 'Department change',
                    'request_data' => ['details' => 'Please review this request.'],
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('requests', [
                'user_id' => 1,
                'submitted_role_id' => $roleId,
                'request_type_id' => 1,
            ]);
        }
    }

    public function test_publication_rejects_missing_draft_cross_type_and_future_schema_pins(): void
    {
        [$workflow, $ruleSetId] = $this->createWorkflowWithoutPublishedVersion();
        $version = $this->createVersion($workflow->id, 1, 'DRAFT');
        $service = $this->versionService();
        $publishedSchemaId = (int) DB::table('request_form_schema_versions')
            ->where('request_form_schema_id', 1)
            ->where('version_number', 1)
            ->value('id');

        $assertRejected = function () use ($service, $version, $ruleSetId): void {
            try {
                $service->publishVersion($version, $this->employee());
                $this->fail('A Workflow Version with an invalid schema pin must not publish.');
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
        };

        DB::table('workflow_versions')
            ->where('id', $version->id)
            ->update(['request_form_schema_version_id' => null]);
        $assertRejected();

        $draftSchemaId = $this->createFormSchemaVersion(
            1,
            2,
            'DRAFT',
            [[
                'field_key' => 'draft_only',
                'label' => 'Draft only',
                'field_type' => 'text',
            ]]
        );
        DB::table('workflow_versions')
            ->where('id', $version->id)
            ->update(['request_form_schema_version_id' => $draftSchemaId]);
        $assertRejected();

        $otherTypeId = (int) DB::table('request_types')->insertGetId([
            'type_name' => 'Other Request',
            'is_active' => true,
        ]);
        $crossTypeSchemaId = $this->createFormSchemaVersion(
            $otherTypeId,
            1,
            'PUBLISHED',
            [[
                'field_key' => 'other_value',
                'label' => 'Other value',
                'field_type' => 'text',
            ]]
        );
        DB::table('workflow_versions')
            ->where('id', $version->id)
            ->update(['request_form_schema_version_id' => $crossTypeSchemaId]);
        $assertRejected();

        $futureSchemaId = $this->createFormSchemaVersion(
            1,
            3,
            'PUBLISHED',
            [[
                'field_key' => 'future_value',
                'label' => 'Future value',
                'field_type' => 'text',
            ]]
        );
        DB::table('request_form_schema_versions')
            ->where('id', $futureSchemaId)
            ->update(['published_at' => now()->addDay()]);
        DB::table('workflow_versions')
            ->where('id', $version->id)
            ->update(['request_form_schema_version_id' => $futureSchemaId]);
        $assertRejected();

        DB::table('workflow_versions')
            ->where('id', $version->id)
            ->update(['request_form_schema_version_id' => $publishedSchemaId]);
        $published = $service->publishVersion($version, $this->employee());

        $this->assertSame($publishedSchemaId, (int) $published->request_form_schema_version_id);
        $this->assertSame(
            $version->id,
            (int) DB::table('workflow_rule_sets')
                ->where('id', $ruleSetId)
                ->value('default_workflow_version_id')
        );
    }

    public function test_request_schema_administration_does_not_grant_submission_permission(): void
    {
        $this->createPublishedWorkflow();
        $adminRoleId = DB::table('roles')->insertGetId([
            'role_name' => 'Form Administrator',
            'is_active' => true,
        ]);
        $schemaPermissionId = DB::table('permissions')->insertGetId([
            'permission_name' => 'request-types.view',
        ]);
        DB::table('permission_role')->insert([
            'role_id' => $adminRoleId,
            'permission_id' => $schemaPermissionId,
        ]);
        DB::table('users')->insert([
            'id' => 3,
            'name' => 'Form Administrator',
            'department_id' => 1,
            'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
        ]);
        DB::table('role_user')->insert(['user_id' => 3, 'role_id' => $adminRoleId]);

        $admin = User::query()->findOrFail(3);
        $this->actingAs($admin)
            ->get(route('requests.create', ['request_type_id' => 1]))
            ->assertForbidden();
        $this->actingAs($admin)
            ->post(route('requests.store'), $this->submissionData())
            ->assertForbidden();

        $this->assertNoSubmissionArtifacts();
    }

    public function test_leave_duration_above_maximum_creates_no_submission_artifacts(): void
    {
        $this->createPublishedWorkflow();
        $data = $this->submissionData();
        $data['request_data']['start_date'] = '2026-12-20';
        $data['request_data']['end_date'] = '2027-01-09';

        $this->actingAs($this->employee())
            ->post(route('requests.store'), $data)
            ->assertSessionHasErrors('request_data.end_date');

        $this->assertSame(0, EmployeeRequest::query()->count());
        $this->assertSame(0, DB::table('workflow_instances')->count());
        $this->assertSame(0, DB::table('tasks')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_leave_duration_setting_change_immediately_allows_larger_request(): void
    {
        $this->createPublishedWorkflow();
        DB::table('annual_leave_policies')->insert([
            'effective_year' => 2026,
            'effective_date' => '2026-01-01',
            'entitlement_days' => 365,
            'waiting_period_months' => 12,
            'is_active' => true,
        ]);
        DB::table('system_settings')
            ->where('setting_key', 'leave.maximum_duration_days')
            ->update(['value' => '30']);
        $data = $this->submissionData();
        $data['request_data']['start_date'] = '2026-12-20';
        $data['request_data']['end_date'] = '2027-01-18';

        $this->actingAs($this->employee())
            ->post(route('requests.store'), $data)
            ->assertSessionHasNoErrors();

        $this->assertSame(1, EmployeeRequest::query()->count());
        $this->assertSame(1, DB::table('notifications')->count());
        $this->assertSame(
            'TASK_ASSIGNED',
            DB::table('lookup_values')
                ->where('id', DB::table('notifications')->value('notification_type_id'))
                ->value('value_code')
        );
    }

    public function test_submissions_after_v2_publication_use_v2_without_moving_existing_v1_instances(): void
    {
        [$workflow, $version1, $ruleSetId] = $this->createPublishedWorkflow();
        $firstResponse = $this->actingAs($this->employee())
            ->post(route('requests.store'), $this->submissionData());
        $firstResponse->assertSessionHasNoErrors();
        $firstRequestId = EmployeeRequest::query()->value('id');
        $version2 = $this->createVersion($workflow->id, 2, 'DRAFT');

        $this->versionService()->publishVersion($version2, $this->employee());

        $secondResponse = $this->actingAs($this->employee())
            ->post(route('requests.store'), $this->submissionData('Second request'));
        $secondResponse->assertSessionHasNoErrors();

        $this->assertSame(
            $version1->id,
            DB::table('workflow_instances')
                ->where('request_id', $firstRequestId)
                ->value('workflow_version_id')
        );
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
            [$version1->id, $version2->id],
            DB::table('workflow_instances')
                ->orderBy('request_id')
                ->pluck('workflow_version_id')
                ->all()
        );
        $this->assertSame(
            [$version1->id, $version2->id],
            DB::table('tasks')
                ->orderBy('request_id')
                ->pluck('workflow_version_id')
                ->all()
        );
    }

    public function test_draft_and_superseded_default_versions_are_rejected(): void
    {
        [$workflow, $version, $ruleSetId] = $this->createPublishedWorkflow();
        $draft = $this->createVersion($workflow->id, 2, 'DRAFT');
        DB::table('workflow_rule_sets')
            ->where('id', $ruleSetId)
            ->update(['default_workflow_version_id' => $draft->id]);

        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasErrors('request_type_id');
        $this->assertSame(0, EmployeeRequest::query()->count());

        $draft->update(['status_id' => $this->statusId('SUPERSEDED')]);
        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasErrors('request_type_id');
        $this->assertSame(0, EmployeeRequest::query()->count());
        $this->assertSame('PUBLISHED', $version->fresh()->status->value_code);
    }

    public function test_submission_without_a_valid_published_version_fails_without_persisting_records(): void
    {
        $this->createWorkflowWithoutPublishedVersion();

        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasErrors('request_type_id');

        $this->assertSame(0, EmployeeRequest::query()->count());
        $this->assertSame(0, DB::table('workflow_instances')->count());
        $this->assertSame(0, DB::table('tasks')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_user_cannot_submit_on_behalf_of_another_employee(): void
    {
        $this->createPublishedWorkflow();
        DB::table('users')->insert([
            'id' => 3,
            'name' => 'Other Employee',
            'department_id' => 1,
            'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
        ]);

        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), [
                ...$this->submissionData(),
                'user_id' => 3,
            ])
            ->assertSessionHasErrors('user_id');

        $this->assertSame(0, EmployeeRequest::query()->count());
    }

    public function test_initial_task_never_assigns_the_request_to_its_own_requester(): void
    {
        [, $version] = $this->createPublishedWorkflow('USER', 1);

        $this->actingAs($this->employee())
            ->from(route('requests.create'))
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasErrors('workflow');

        $this->assertSame('PUBLISHED', $version->fresh()->status->value_code);
        $this->assertSame(0, EmployeeRequest::query()->count());
        $this->assertSame(0, DB::table('workflow_instances')->count());
        $this->assertSame(0, DB::table('tasks')->count());
    }

    public function test_notification_failure_rolls_back_request_instance_task_and_history(): void
    {
        $this->createPublishedWorkflow();
        DB::table('lookup_values')
            ->where('value_code', 'TASK_ASSIGNED')
            ->delete();

        try {
            app(RequestSubmissionService::class)->submit(
                $this->submissionData(),
                $this->employee(),
                Role::query()->findOrFail(2),
                '127.0.0.1'
            );
            $this->fail('Missing notification configuration should abort submission.');
        } catch (ModelNotFoundException) {
            $this->assertSame(0, EmployeeRequest::query()->count());
            $this->assertSame(0, DB::table('workflow_instances')->count());
            $this->assertSame(0, DB::table('tasks')->count());
            $this->assertSame(0, DB::table('request_status_histories')->count());
            $this->assertSame(0, DB::table('notifications')->count());
        }
    }

    public function test_only_primary_or_acting_department_managers_are_resolved_as_approvers(): void
    {
        [$workflow] = $this->createWorkflowWithoutPublishedVersion();
        $version = $this->createVersion($workflow->id, 1, 'PUBLISHED');
        DB::table('workflow_rule_sets')->where('request_type_id', 1)->update([
            'default_workflow_version_id' => $version->id,
        ]);

        DB::table('users')->insert([
            'id' => 4,
            'name' => 'Backup Only',
            'department_id' => 1,
            'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
        ]);
        DB::table('role_user')->insert(['user_id' => 4, 'role_id' => 1]);
        DB::table('department_manager_assignments')->insert([
            'department_id' => 1,
            'user_id' => 4,
            'assignment_type' => 'BACKUP',
            'status_id' => $this->statusId('ACTIVE', 'MANAGER_ASSIGNMENT_STATUS'),
        ]);

        DB::table('users')->insert([
            'id' => 5,
            'name' => 'Acting Manager',
            'department_id' => 1,
            'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
        ]);
        DB::table('role_user')->insert(['user_id' => 5, 'role_id' => 1]);
        DB::table('department_manager_assignments')->insert([
            'department_id' => 1,
            'user_id' => 5,
            'assignment_type' => 'ACTING',
            'status_id' => $this->statusId('ACTIVE', 'MANAGER_ASSIGNMENT_STATUS'),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'effective_start_at' => now()->subMinute(),
            'effective_end_at' => now()->addDay(),
        ]);
        DB::table('department_manager_assignments')
            ->where('user_id', 2)
            ->update(['status_id' => $this->statusId('INACTIVE', 'MANAGER_ASSIGNMENT_STATUS')]);

        $response = $this->actingAs($this->employee())
            ->post(route('requests.store'), $this->submissionData());

        $response->assertSessionHasNoErrors();
        $this->assertSame(5, DB::table('tasks')->value('assigned_to'));
    }

    public function test_authorized_department_manager_approval_completes_the_final_workflow_step(): void
    {
        $this->createPublishedWorkflow();
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');

        $this->actingAs(User::query()->findOrFail(2))
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertSee('Manager review');
        $this->actingAs(User::query()->findOrFail(2))
            ->get(route('tasks.show', $taskId))
            ->assertOk()
            ->assertSee('Annual leave');

        $this->actingAs(User::query()->findOrFail(2))
            ->post(route('tasks.approve', $taskId), ['comments' => 'Checked and approved.'])
            ->assertRedirect(route('tasks.index'));

        $this->assertSame('APPROVE', $this->approvalActionCode($taskId));
        $this->assertSame(
            'COMPLETED',
            $this->lookupCode('WORKFLOW_INSTANCE_STATUS', DB::table('workflow_instances')->value('status_id'))
        );
        $this->assertSame(
            'APPROVED',
            $this->lookupCode('REQUEST_STATUS', DB::table('requests')->value('status_id'))
        );
        $this->assertSame(2, DB::table('task_status_histories')->where('task_id', $taskId)->count());
        $this->assertSame(1, DB::table('workflow_instance_histories')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'WORKFLOW_TASK_APPROVE')->count());
        $this->assertSame(1, DB::table('notifications')->where('user_id', 1)->count());
    }

    public function test_approval_moves_to_the_next_pinned_step_and_final_approver_completes_it(): void
    {
        [, $version] = $this->createPublishedWorkflow();
        DB::table('workflow_steps')->insert([
            'workflow_version_id' => $version->id,
            'step_order' => 2,
            'step_name' => 'Final review',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 6,
        ]);
        $this->addUserWithRole(6, 'Final Approver', 6, 1);
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $this->assertNull(DB::table('workflow_instances')->value('approval_route_id'));
        $this->assertSame(1, DB::table('notifications')->count());
        $this->assertSame(0, DB::table('notifications')->where('user_id', 6)->count());
        $firstTask = (int) DB::table('tasks')->value('id');

        $this->actingAs(User::query()->findOrFail(2))
            ->post(route('tasks.approve', $firstTask), ['comments' => 'Department review complete.'])
            ->assertRedirect(route('tasks.index'));

        $this->assertSame(2, DB::table('tasks')->count());
        $this->assertSame(6, DB::table('tasks')->orderByDesc('id')->value('assigned_to'));
        $this->assertSame(2, DB::table('notifications')->count());
        $this->assertSame(1, DB::table('notifications')->where('user_id', 6)->count());
        $this->assertSame(
            'PENDING_FINAL_APPROVAL',
            $this->lookupCode('REQUEST_STATUS', DB::table('requests')->value('status_id'))
        );
        $this->assertNull(DB::table('workflow_instances')->value('approval_route_id'));
        $this->assertSame($version->id, DB::table('tasks')->orderByDesc('id')->value('workflow_version_id'));

        $finalTaskId = (int) DB::table('tasks')->orderByDesc('id')->value('id');
        $this->actingAs(User::query()->findOrFail(6))
            ->post(route('tasks.approve', $finalTaskId), ['comments' => 'Final approval.'])
            ->assertRedirect(route('tasks.index'));

        $this->assertSame(
            'COMPLETED',
            $this->lookupCode('WORKFLOW_INSTANCE_STATUS', DB::table('workflow_instances')->value('status_id'))
        );
        $this->assertNull(DB::table('workflow_instances')->value('approval_route_id'));
        $this->assertSame(2, DB::table('approval_actions')->count());
    }

    public function test_leave_request_completes_manager_hr_and_final_approval_in_order(): void
    {
        [$workflow] = $this->createWorkflowWithoutPublishedVersion();
        $version = $this->createVersion($workflow->id, 1, 'DRAFT');
        $this->addUserWithRole(3, 'Primary HR Officer', 3, 1);
        $this->createOfficerResponsibility(3, 3);
        $this->addUserWithRole(4, 'Final Approver', 6, 1);
        DB::table('workflow_steps')->insert([
            [
                'workflow_version_id' => $version->id,
                'step_order' => 2,
                'step_name' => 'HR review',
                'assignee_type' => 'ROLE',
                'assigned_role_id' => 3,
            ],
            [
                'workflow_version_id' => $version->id,
                'step_order' => 3,
                'step_name' => 'Final review',
                'assignee_type' => 'ROLE',
                'assigned_role_id' => 6,
            ],
        ]);
        $this->versionService()->publishVersion($version, $this->employee());

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();

        $request = EmployeeRequest::query()->firstOrFail();
        $this->assertSame(
            $version->request_form_schema_version_id,
            (int) $request->request_form_schema_version_id
        );
        $this->assertSame(2, (int) DB::table('tasks')->value('assigned_to'));

        $managerTaskId = (int) DB::table('tasks')->value('id');
        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('tasks.approve', $managerTaskId), [
                'comments' => 'Department review complete.',
            ])
            ->assertRedirect(route('tasks.index'));
        $this->assertSame(
            'PENDING_SPECIALIST_REVIEW',
            $this->lookupCode('REQUEST_STATUS', $request->fresh()->status_id)
        );
        $this->assertSame(3, DB::table('tasks')->orderByDesc('id')->value('assigned_to'));

        $hrTaskId = (int) DB::table('tasks')->orderByDesc('id')->value('id');
        $this->actingAs(User::query()->findOrFail(3))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 3])
            ->post(route('tasks.approve', $hrTaskId), [
                'comments' => 'HR review complete.',
            ])
            ->assertRedirect(route('tasks.index'));
        $this->assertSame(
            'PENDING_FINAL_APPROVAL',
            $this->lookupCode('REQUEST_STATUS', $request->fresh()->status_id)
        );
        $this->assertSame(4, DB::table('tasks')->orderByDesc('id')->value('assigned_to'));

        $finalTaskId = (int) DB::table('tasks')->orderByDesc('id')->value('id');
        $this->actingAs(User::query()->findOrFail(4))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 6])
            ->post(route('tasks.approve', $finalTaskId), [
                'comments' => 'Final approval complete.',
            ])
            ->assertRedirect(route('tasks.index'));

        $this->assertSame(
            'APPROVED',
            $this->lookupCode('REQUEST_STATUS', $request->fresh()->status_id)
        );
        $this->assertSame(3, DB::table('approval_actions')->count());
        $this->assertSame(3, DB::table('workflow_instance_histories')->count());
        $this->assertSame(
            3,
            DB::table('audit_logs')->where('action', 'LIKE', 'WORKFLOW_TASK_%')->count()
        );
    }

    public function test_admin_recovers_misrouted_leave_through_manager_hr_and_original_final_task(): void
    {
        Schema::create('task_assignment_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('task_id');
            $table->unsignedBigInteger('previous_assigned_to')->nullable();
            $table->unsignedBigInteger('new_assigned_to');
            $table->unsignedBigInteger('reassigned_by');
            $table->text('reason')->nullable();
            $table->dateTime('assigned_at');
            $table->string('assignment_basis', 32)->nullable();
            $table->json('assignment_snapshot')->nullable();
        });
        Schema::create('hr_registration_owner_assignments', function (Blueprint $table): void {
            $table->increments('id');
        });
        $dynamicAllocationMigration = require database_path(
            'migrations/2026_12_21_160000_add_dynamic_officer_work_allocations.php'
        );
        $dynamicAllocationMigration->up();
        $departmentRoleMigration = require database_path(
            'migrations/2026_12_23_010000_add_officer_role_id_to_departments_table.php'
        );
        $departmentRoleMigration->up();
        $recoveryMigration = require database_path(
            'migrations/2026_12_23_020000_create_workflow_instance_recoveries_table.php'
        );
        $recoveryMigration->up();
        $shortLeaveRecoveryMigration = require database_path(
            'migrations/2026_12_23_050000_expand_workflow_instance_recoveries_for_short_leave.php'
        );
        $shortLeaveRecoveryMigration->up();

        Schema::create('approval_routes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->string('route_key');
            $table->string('route_name');
            $table->boolean('is_default');
            $table->boolean('is_active');
        });

        [$workflow] = $this->createWorkflowWithoutPublishedVersion();
        $version = $this->createVersion($workflow->id, 1, 'DRAFT');
        DB::table('workflow_versions')->where('id', $version->id)->update([
            'status_id' => $this->statusId('PUBLISHED'),
            'configuration_locked_at' => now(),
        ]);
        DB::table('departments')->insert([
            'id' => 3,
            'department_name' => 'Customer Service',
            'is_active' => true,
        ]);
        DB::table('departments')->where('id', 2)->update(['officer_role_id' => 3]);
        $this->addUserWithRole(3, 'HR Officer', 3, 2);
        $this->addUserWithRole(4, 'Final Approver', 6, 1);
        DB::table('roles')->insert([
            'id' => 7,
            'role_name' => 'System Administrator',
            'is_active' => true,
        ]);
        $this->addUserWithRole(5, 'Recovery Administrator', 7, 1);
        DB::table('permissions')->insert([
            'id' => 8,
            'permission_name' => 'workflows.update',
        ]);
        DB::table('permission_role')->insert(['role_id' => 7, 'permission_id' => 8]);

        foreach ([2, 3] as $departmentId) {
            DB::table('department_manager_assignments')->insert([
                'department_id' => $departmentId,
                'user_id' => 2,
                'assignment_type' => 'PRIMARY',
                'status_id' => $this->statusId('ACTIVE', 'MANAGER_ASSIGNMENT_STATUS'),
                'start_date' => now()->toDateString(),
                'effective_start_at' => now()->subMinute(),
            ]);
        }

        $responsibilityId = DB::table('officer_responsibility_definitions')->insertGetId([
            'code' => 'HR_LEAVE',
            'name' => 'Leave Request HR Officer',
            'officer_role_id' => 3,
            'is_active' => true,
            'created_by' => 2,
            'updated_by' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('officer_responsibility_request_types')->insert([
            'responsibility_id' => $responsibilityId,
            'request_type_id' => $workflow->request_type_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $allocationId = DB::table('officer_work_allocations')->insertGetId([
            'responsibility_id' => $responsibilityId,
            'officer_role_id' => 3,
            'officer_user_id' => 3,
            'designation' => 'PRIMARY',
            'status_id' => $this->statusId('ACTIVE', 'MANAGER_ASSIGNMENT_STATUS'),
            'effective_start_at' => now()->subHour(),
            'assigned_by' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('officer_work_allocation_scopes')->insert([
            'allocation_id' => $allocationId,
            'department_id' => 2,
            'request_type_id' => $workflow->request_type_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('approval_routes')->insert([
            [
                'id' => 22,
                'workflow_version_id' => $version->id,
                'route_key' => 'default',
                'route_name' => 'Default Manager HR Final',
                'is_default' => true,
                'is_active' => true,
            ],
            [
                'id' => 24,
                'workflow_version_id' => $version->id,
                'route_key' => 'manager-hr',
                'route_name' => 'Manager then HR',
                'is_default' => false,
                'is_active' => true,
            ],
            [
                'id' => 25,
                'workflow_version_id' => $version->id,
                'route_key' => 'final',
                'route_name' => 'Final Approval',
                'is_default' => true,
                'is_active' => true,
            ],
        ]);
        $managerStepId = (int) DB::table('workflow_steps')->where('workflow_version_id', $version->id)
            ->value('id');
        DB::table('workflow_steps')->where('id', $managerStepId)->update([
            'approval_route_id' => 24,
            'route_step_order' => 1,
        ]);
        $hrStepId = (int) DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => $version->id,
            'step_order' => 2,
            'approval_route_id' => 24,
            'route_step_order' => 2,
            'step_name' => 'HR Leave Review',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 3,
            'officer_responsibility_id' => $responsibilityId,
        ]);
        $finalStepId = (int) DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => $version->id,
            'step_order' => 3,
            'approval_route_id' => 25,
            'route_step_order' => 1,
            'step_name' => 'Final Approval',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 6,
        ]);
        foreach ([
            [4, 'Alternate Manager', 1, null],
            [5, 'Alternate HR', 3, $responsibilityId],
            [6, 'Alternate Final', 6, null],
        ] as [$stepOrder, $stepName, $roleId, $officerResponsibilityId]) {
            DB::table('workflow_steps')->insert([
                'workflow_version_id' => $version->id,
                'step_order' => $stepOrder,
                'approval_route_id' => 22,
                'route_step_order' => $stepOrder - 3,
                'step_name' => $stepName,
                'assignee_type' => 'ROLE',
                'assigned_role_id' => $roleId,
                'officer_responsibility_id' => $officerResponsibilityId,
            ]);
        }
        $schemaVersionId = (int) DB::table('request_form_schema_versions')
            ->where('request_form_schema_id', 1)
            ->where('version_number', 1)
            ->value('id');
        DB::table('request_form_fields')->insert([
            'request_form_schema_version_id' => $schemaVersionId,
            'field_key' => 'duration_days',
            'label' => 'Leave Duration (Days)',
            'field_type' => 'integer',
            'sort_order' => 5,
            'is_required' => false,
            'is_conditionable' => true,
            'source' => 'COMPUTED',
            'calculator_key' => 'date_duration_days',
            'validation_config' => json_encode([
                'start_field' => 'start_date',
                'end_field' => 'end_date',
            ]),
        ]);

        $requestId = (int) DB::table('requests')->insertGetId([
            'reference_number' => 'REQ-RECOVERY-001',
            'user_id' => 1,
            'submitted_role_id' => 2,
            'request_type_id' => $workflow->request_type_id,
            'department_id' => 3,
            'title' => 'Customer Service leave',
            'description' => 'Misrouted leave request.',
            'request_data' => json_encode($this->submissionData()['request_data']),
            'request_form_schema_version_id' => $schemaVersionId,
            'status_id' => $this->statusId('SUBMITTED', 'REQUEST_STATUS'),
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $instanceId = (int) DB::table('workflow_instances')->insertGetId([
            'request_id' => $requestId,
            'workflow_version_id' => $version->id,
            'current_step_id' => $finalStepId,
            'approval_route_id' => 25,
            'status_id' => $this->statusId('IN_PROGRESS', 'WORKFLOW_INSTANCE_STATUS'),
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $finalTaskId = (int) DB::table('tasks')->insertGetId([
            'request_id' => $requestId,
            'assigned_to' => 4,
            'created_by' => 2,
            'workflow_instance_id' => $instanceId,
            'workflow_version_id' => $version->id,
            'workflow_step_id' => $finalStepId,
            'task_title' => 'Final Approval',
            'status_id' => $this->statusId('PENDING', 'TASK_STATUS'),
            'priority_id' => $this->statusId('NORMAL', 'TASK_PRIORITY'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('task_status_histories')->insert([
            'task_id' => $finalTaskId,
            'new_status_id' => $this->statusId('PENDING', 'TASK_STATUS'),
            'changed_by' => 2,
            'comment' => 'Initial final task assignment.',
            'changed_at' => now(),
        ]);
        DB::table('task_assignment_histories')->insert([
            'task_id' => $finalTaskId,
            'new_assigned_to' => 4,
            'reassigned_by' => 2,
            'assigned_at' => now(),
            'reason' => 'Initial final task assignment.',
        ]);

        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('requests.recover-leave-approval-sequence', $requestId), [
                'reason' => 'Unauthorized recovery attempt.',
            ])
            ->assertForbidden();
        $this->assertSame(
            0,
            DB::table('workflow_instance_recoveries')
                ->where('workflow_instance_id', $instanceId)
                ->count()
        );

        $this->actingAs(User::query()->findOrFail(5))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 7])
            ->post(route('requests.recover-leave-approval-sequence', $requestId), [
                'reason' => 'Restore the documented Manager then HR review path.',
            ])
            ->assertRedirect(route('requests.show', $requestId));

        $this->assertSame(25, (int) DB::table('workflow_instances')
            ->where('id', $instanceId)->value('approval_route_id'));
        $this->assertSame((int) $version->id, (int) DB::table('workflow_instances')
            ->where('id', $instanceId)->value('workflow_version_id'));
        $this->assertSame(
            'ON_HOLD',
            $this->lookupCode('TASK_STATUS', (int) DB::table('tasks')
                ->where('id', $finalTaskId)->value('status_id'))
        );
        $managerTaskId = (int) DB::table('workflow_instance_recoveries')
            ->where('workflow_instance_id', $instanceId)->value('manager_task_id');
        $this->assertNotSame($finalTaskId, $managerTaskId);
        $this->assertSame(
            $managerStepId,
            (int) DB::table('tasks')->where('id', $managerTaskId)->value('workflow_step_id')
        );
        $this->assertSame(2, DB::table('tasks')->where('workflow_instance_id', $instanceId)->count());
        $this->assertSame(1, DB::table('notifications')->count());
        $this->actingAs(User::query()->findOrFail(5))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 7])
            ->post(route('requests.recover-leave-approval-sequence', $requestId), [
                'reason' => 'Duplicate recovery attempt.',
            ])
            ->assertSessionHasErrors('request');
        $this->assertSame(2, DB::table('tasks')->where('workflow_instance_id', $instanceId)->count());
        $this->assertSame(1, DB::table('notifications')->count());

        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('tasks.approve', $managerTaskId), [
                'comments' => 'Manager approved.',
            ])
            ->assertRedirect(route('tasks.index'));
        $hrTaskId = (int) DB::table('workflow_instance_recoveries')
            ->where('workflow_instance_id', $instanceId)->value('hr_task_id');
        $this->assertSame(
            $hrStepId,
            (int) DB::table('tasks')->where('id', $hrTaskId)->value('workflow_step_id')
        );

        $this->actingAs(User::query()->findOrFail(3))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 3])
            ->post(route('tasks.approve', $hrTaskId), [
                'comments' => 'HR approved.',
            ])
            ->assertRedirect(route('tasks.index'));

        $this->assertSame($finalTaskId, (int) DB::table('workflow_instance_recoveries')
            ->where('workflow_instance_id', $instanceId)->value('final_task_id'));
        $this->assertSame(
            'PENDING',
            $this->lookupCode('TASK_STATUS', (int) DB::table('tasks')
                ->where('id', $finalTaskId)->value('status_id'))
        );
        $this->assertSame(3, DB::table('tasks')->where('workflow_instance_id', $instanceId)->count());
        $this->assertSame(2, DB::table('notifications')->count());

        $this->actingAs(User::query()->findOrFail(4))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 6])
            ->post(route('tasks.approve', $finalTaskId), [
                'comments' => 'Final approval complete.',
            ])
            ->assertRedirect(route('tasks.index'));

        $this->assertSame(
            'COMPLETED',
            DB::table('workflow_instance_recoveries')
                ->where('workflow_instance_id', $instanceId)->value('status')
        );
        $this->assertSame(3, DB::table('approval_actions')->count());
        $this->assertSame(3, DB::table('tasks')->where('workflow_instance_id', $instanceId)->count());
        $this->assertSame(7, DB::table('workflow_instance_histories')
            ->where('workflow_instance_id', $instanceId)->count());
        $this->assertSame(1, DB::table('workflow_instance_recoveries')
            ->where('workflow_instance_id', $instanceId)->count());

        $shortVersion = $this->createVersion($workflow->id, 2, 'DRAFT');
        DB::table('workflow_versions')->where('id', $shortVersion->id)->update([
            'status_id' => $this->statusId('PUBLISHED'),
            'configuration_locked_at' => now(),
        ]);
        $shortRouteId = (int) DB::table('approval_routes')->insertGetId([
            'workflow_version_id' => $shortVersion->id,
            'route_key' => 'employee-short-leave',
            'route_name' => 'Employee Short Leave',
            'is_default' => false,
            'is_active' => true,
        ]);
        $shortFinalRouteId = (int) DB::table('approval_routes')->insertGetId([
            'workflow_version_id' => $shortVersion->id,
            'route_key' => 'final',
            'route_name' => 'Final Approval',
            'is_default' => false,
            'is_active' => true,
        ]);
        $shortManagerStepId = (int) DB::table('workflow_steps')
            ->where('workflow_version_id', $shortVersion->id)
            ->value('id');
        DB::table('workflow_steps')->where('id', $shortManagerStepId)->update([
            'approval_route_id' => $shortRouteId,
            'route_step_order' => 1,
        ]);
        $shortFinalStepId = (int) DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => $shortVersion->id,
            'step_order' => 2,
            'approval_route_id' => $shortFinalRouteId,
            'route_step_order' => 1,
            'step_name' => 'Final Approval',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 6,
        ]);
        $shortRequestId = (int) DB::table('requests')->insertGetId([
            'reference_number' => 'REQ-RECOVERY-SHORT-001',
            'user_id' => 1,
            'submitted_role_id' => 2,
            'request_type_id' => $workflow->request_type_id,
            'department_id' => 3,
            'title' => 'Customer Service short leave',
            'description' => 'Short Leave Request requiring Manager review.',
            'request_data' => json_encode($this->submissionData()['request_data']),
            'request_form_schema_version_id' => $schemaVersionId,
            'status_id' => $this->statusId('SUBMITTED', 'REQUEST_STATUS'),
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $shortInstanceId = (int) DB::table('workflow_instances')->insertGetId([
            'request_id' => $shortRequestId,
            'workflow_version_id' => $shortVersion->id,
            'current_step_id' => $shortFinalStepId,
            'approval_route_id' => $shortFinalRouteId,
            'status_id' => $this->statusId('IN_PROGRESS', 'WORKFLOW_INSTANCE_STATUS'),
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $shortFinalTaskId = (int) DB::table('tasks')->insertGetId([
            'request_id' => $shortRequestId,
            'assigned_to' => 4,
            'created_by' => 2,
            'workflow_instance_id' => $shortInstanceId,
            'workflow_version_id' => $shortVersion->id,
            'workflow_step_id' => $shortFinalStepId,
            'task_title' => 'Final Approval',
            'status_id' => $this->statusId('PENDING', 'TASK_STATUS'),
            'priority_id' => $this->statusId('NORMAL', 'TASK_PRIORITY'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('task_status_histories')->insert([
            'task_id' => $shortFinalTaskId,
            'new_status_id' => $this->statusId('PENDING', 'TASK_STATUS'),
            'changed_by' => 2,
            'comment' => 'Initial final task assignment.',
            'changed_at' => now(),
        ]);
        DB::table('task_assignment_histories')->insert([
            'task_id' => $shortFinalTaskId,
            'new_assigned_to' => 4,
            'reassigned_by' => 2,
            'assigned_at' => now(),
            'reason' => 'Initial final task assignment.',
        ]);

        $this->actingAs(User::query()->findOrFail(5))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 7])
            ->post(route('requests.recover-leave-approval-sequence', $shortRequestId), [
                'reason' => 'Restore the documented short Leave Manager review.',
            ])
            ->assertRedirect(route('requests.show', $shortRequestId));
        $shortRecovery = DB::table('workflow_instance_recoveries')
            ->where('workflow_instance_id', $shortInstanceId)
            ->first();
        $this->assertSame($shortRouteId, (int) $shortRecovery->recovery_approval_route_id);
        $this->assertSame('MANAGER', $shortRecovery->completion_stage);
        $this->assertNull($shortRecovery->hr_step_id);
        $this->assertSame($shortRouteId, (int) DB::table('workflow_instances')
            ->where('id', $shortInstanceId)->value('approval_route_id'));
        $this->assertSame(
            'ON_HOLD',
            $this->lookupCode('TASK_STATUS', (int) DB::table('tasks')
                ->where('id', $shortFinalTaskId)->value('status_id'))
        );

        $shortManagerTaskId = (int) $shortRecovery->manager_task_id;
        $this->assertSame(
            $shortManagerStepId,
            (int) DB::table('tasks')->where('id', $shortManagerTaskId)->value('workflow_step_id')
        );
        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('tasks.approve', $shortManagerTaskId), [
                'comments' => 'Manager approved short leave.',
            ])
            ->assertRedirect(route('tasks.index'));
        $this->assertSame(
            'APPROVED',
            $this->lookupCode('REQUEST_STATUS', (int) DB::table('requests')
                ->where('id', $shortRequestId)->value('status_id'))
        );
        $this->assertSame(
            'COMPLETED',
            DB::table('workflow_instance_recoveries')
                ->where('workflow_instance_id', $shortInstanceId)->value('status')
        );
        $this->assertSame(
            'ON_HOLD',
            $this->lookupCode('TASK_STATUS', (int) DB::table('tasks')
                ->where('id', $shortFinalTaskId)->value('status_id'))
        );
    }

    public function test_system_administrator_cannot_act_through_an_approver_role(): void
    {
        $this->createPublishedWorkflow();
        DB::table('roles')->insert([
            'id' => 7,
            'role_name' => 'System Administrator',
            'is_active' => true,
        ]);
        DB::table('role_user')->insert([
            'user_id' => 2,
            'role_id' => 7,
        ]);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');

        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 7])
            ->post(route('tasks.approve', $taskId), [
                'comments' => 'Selected System Administrator role.',
            ])
            ->assertForbidden();

        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('tasks.approve', $taskId), [
                'comments' => 'Attempted through a second role.',
            ])
            ->assertForbidden();

        $this->assertSame(0, DB::table('approval_actions')->count());
        $this->assertSame(
            'PENDING',
            $this->lookupCode('TASK_STATUS', DB::table('tasks')->value('status_id'))
        );
    }

    public function test_approval_advances_only_within_the_workflow_instances_selected_route(): void
    {
        Schema::table('workflow_rules', function (Blueprint $table): void {
            $table->unsignedInteger('target_approval_route_id')->nullable();
        });
        Schema::table('workflow_rule_conditions', function (Blueprint $table): void {
            $table->unsignedInteger('condition_group_id')->nullable();
            $table->unsignedInteger('request_form_field_id')->nullable();
        });
        Schema::create('workflow_condition_groups', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_rule_id');
            $table->unsignedInteger('group_order');
            $table->timestamps();
        });
        Schema::create('approval_routes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_version_id');
            $table->string('route_key');
            $table->string('route_name');
            $table->boolean('is_default');
            $table->boolean('is_active');
        });

        [$workflow] = $this->createWorkflowWithoutPublishedVersion();
        $version = $this->createVersion($workflow->id, 1, 'DRAFT');
        DB::table('workflow_versions')
            ->where('id', $version->id)
            ->update(['request_form_schema_version_id' => 1]);
        DB::table('approval_routes')->insert([
            [
                'id' => 10,
                'workflow_version_id' => $version->id,
                'route_key' => 'selected',
                'route_name' => 'Selected Route',
                'is_default' => false,
                'is_active' => true,
            ],
            [
                'id' => 11,
                'workflow_version_id' => $version->id,
                'route_key' => 'other',
                'route_name' => 'Other Route',
                'is_default' => true,
                'is_active' => true,
            ],
        ]);
        DB::table('request_form_fields')
            ->where('request_form_schema_version_id', 1)
            ->where('field_key', 'leave_type')
            ->update(['is_conditionable' => true]);
        $firstStepId = (int) DB::table('workflow_steps')->value('id');
        DB::table('workflow_steps')->where('id', $firstStepId)->update([
            'approval_route_id' => 10,
            'route_step_order' => 1,
        ]);
        $this->addUserWithRole(6, 'Final Approver', 6, 1);
        $otherRouteStepId = (int) DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => $version->id,
            'step_order' => 2,
            'step_name' => 'Unselected route review',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 6,
            'approval_route_id' => 11,
            'route_step_order' => 1,
        ]);
        $selectedRouteStepId = (int) DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => $version->id,
            'step_order' => 3,
            'step_name' => 'Selected route review',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 6,
            'approval_route_id' => 10,
            'route_step_order' => 2,
        ]);

        $ruleSetId = (int) DB::table('workflow_rule_sets')
            ->where('request_type_id', 1)
            ->value('id');
        $fieldId = (int) DB::table('request_form_fields')
            ->where('request_form_schema_version_id', 1)
            ->where('field_key', 'leave_type')
            ->value('id');
        $ruleIds = [];
        foreach ([[1, 10], [2, 11]] as [$priority, $routeId]) {
            $ruleId = (int) DB::table('workflow_rules')->insertGetId([
                'workflow_rule_set_id' => $ruleSetId,
                'workflow_version_id' => $version->id,
                'rule_name' => "Route rule {$priority}",
                'priority' => $priority,
                'is_active' => true,
                'target_approval_route_id' => $routeId,
                'created_by' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $groupId = (int) DB::table('workflow_condition_groups')->insertGetId([
                'workflow_rule_id' => $ruleId,
                'group_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('workflow_rule_conditions')->insert([
                'workflow_rule_id' => $ruleId,
                'condition_group_id' => $groupId,
                'request_form_field_id' => $fieldId,
                'condition_order' => 1,
                'field_key' => 'leave_type',
                'operator' => 'EQUALS',
                'condition_value' => 'Annual',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $ruleIds[] = [$ruleId, $groupId];
        }

        $version->refresh();

        $assertPublicationRejected = function () use ($version, $ruleSetId): void {
            try {
                $this->versionService()->publishVersion($version, $this->employee());
                $this->fail('Invalid workflow configuration must not publish.');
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
        };

        DB::table('approval_routes')->where('id', 11)->update(['is_default' => false]);
        $assertPublicationRejected();
        DB::table('approval_routes')->where('id', 11)->update(['is_default' => true]);

        DB::table('workflow_steps')
            ->where('id', $selectedRouteStepId)
            ->update(['route_step_order' => 3]);
        $assertPublicationRejected();
        DB::table('workflow_steps')
            ->where('id', $selectedRouteStepId)
            ->update(['route_step_order' => 2]);

        DB::table('workflow_rule_conditions')
            ->where('workflow_rule_id', $ruleIds[0][0])
            ->update(['operator' => 'CONTAINS']);
        $assertPublicationRejected();
        DB::table('workflow_rule_conditions')
            ->where('workflow_rule_id', $ruleIds[0][0])
            ->update(['operator' => 'EQUALS']);

        DB::table('workflow_rule_conditions')
            ->where('workflow_rule_id', $ruleIds[0][0])
            ->update(['condition_group_id' => $ruleIds[1][1]]);
        $assertPublicationRejected();
        DB::table('workflow_rule_conditions')
            ->where('workflow_rule_id', $ruleIds[0][0])
            ->update(['condition_group_id' => $ruleIds[0][1]]);

        DB::table('workflow_rule_conditions')
            ->where('workflow_rule_id', $ruleIds[0][0])
            ->update(['condition_value' => 'Unavailable']);
        $assertPublicationRejected();
        DB::table('workflow_rule_conditions')
            ->where('workflow_rule_id', $ruleIds[0][0])
            ->update(['condition_value' => 'Annual']);

        $otherTypeId = (int) DB::table('request_types')->insertGetId([
            'type_name' => 'Other Request',
            'is_active' => true,
        ]);
        $otherSchemaVersionId = $this->createFormSchemaVersion(
            $otherTypeId,
            1,
            'PUBLISHED',
            [[
                'field_key' => 'leave_type',
                'label' => 'Other leave type',
                'field_type' => 'select',
                'is_conditionable' => true,
                'options' => [
                    ['value' => 'Annual', 'label' => 'Annual leave'],
                ],
            ]]
        );
        $otherFieldId = (int) DB::table('request_form_fields')
            ->where('request_form_schema_version_id', $otherSchemaVersionId)
            ->value('id');
        DB::table('workflow_rule_conditions')
            ->where('workflow_rule_id', $ruleIds[0][0])
            ->update(['request_form_field_id' => $otherFieldId]);
        $assertPublicationRejected();
        DB::table('workflow_rule_conditions')
            ->where('workflow_rule_id', $ruleIds[0][0])
            ->update(['request_form_field_id' => $fieldId]);

        DB::table('workflow_rules')
            ->where('id', $ruleIds[0][0])
            ->update(['target_approval_route_id' => null]);
        $assertPublicationRejected();
        DB::table('workflow_rules')
            ->where('id', $ruleIds[0][0])
            ->update(['target_approval_route_id' => 10]);

        DB::table('approval_routes')->where('id', 10)->update(['is_default' => true]);
        $assertPublicationRejected();
        DB::table('approval_routes')->where('id', 10)->update(['is_default' => false]);

        DB::table('approval_routes')->insert([
            'id' => 12,
            'workflow_version_id' => $version->id,
            'route_key' => 'empty',
            'route_name' => 'Empty Route',
            'is_default' => false,
            'is_active' => true,
        ]);
        $assertPublicationRejected();
        DB::table('approval_routes')->where('id', 12)->delete();

        $otherVersion = $this->createVersion($workflow->id, 2, 'DRAFT');
        DB::table('approval_routes')->insert([
            'id' => 13,
            'workflow_version_id' => $otherVersion->id,
            'route_key' => 'foreign',
            'route_name' => 'Foreign Route',
            'is_default' => true,
            'is_active' => true,
        ]);
        DB::table('workflow_rules')
            ->where('id', $ruleIds[0][0])
            ->update(['target_approval_route_id' => 13]);
        $assertPublicationRejected();
        DB::table('workflow_rules')
            ->where('id', $ruleIds[0][0])
            ->update(['target_approval_route_id' => 10]);

        $crossVersionStepId = (int) DB::table('workflow_steps')->insertGetId([
            'workflow_version_id' => $otherVersion->id,
            'step_order' => 2,
            'step_name' => 'Cross-version step',
            'assignee_type' => 'ROLE',
            'assigned_role_id' => 6,
            'approval_route_id' => 10,
            'route_step_order' => 3,
        ]);
        $assertPublicationRejected();
        DB::table('workflow_steps')->where('id', $crossVersionStepId)->delete();

        $this->versionService()->publishVersion($version, $this->employee());

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();

        $request = EmployeeRequest::query()->firstOrFail();
        $taskId = (int) DB::table('tasks')
            ->where('request_id', $request->id)
            ->value('id');
        $this->assertSame(
            10,
            (int) DB::table('workflow_instances')
                ->where('request_id', $request->id)
                ->value('approval_route_id')
        );
        $this->assertSame(
            $firstStepId,
            (int) DB::table('tasks')->where('id', $taskId)->value('workflow_step_id')
        );

        $fallbackData = $this->submissionData('Default route fallback');
        $fallbackData['request_data']['leave_type'] = 'Sick';
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $fallbackData)
            ->assertSessionHasErrors('workflow');
        $this->assertSame(
            0,
            EmployeeRequest::query()
                ->where('title', 'Default route fallback')
                ->count()
        );

        $this->actingAs(User::query()->findOrFail(2))
            ->post(route('tasks.return', $taskId), ['comments' => 'Please correct the request.'])
            ->assertRedirect(route('tasks.index'));

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.resubmit', $request), $this->submissionData('Corrected request'))
            ->assertRedirect(route('requests.show', $request))
            ->assertSessionHasNoErrors();

        $resubmittedTaskId = (int) DB::table('tasks')->orderByDesc('id')->value('id');
        $this->assertSame(
            $firstStepId,
            (int) DB::table('workflow_instances')
                ->where('request_id', $request->id)
                ->value('current_step_id')
        );
        $this->assertSame(
            10,
            (int) DB::table('workflow_instances')
                ->where('request_id', $request->id)
                ->value('approval_route_id')
        );
        $this->actingAs(User::query()->findOrFail(2))
            ->post(route('tasks.approve', $resubmittedTaskId), ['comments' => 'Route review.'])
            ->assertRedirect(route('tasks.index'));

        $nextStepId = (int) DB::table('tasks')->orderByDesc('id')->value('workflow_step_id');
        $this->assertNotSame(
            $otherRouteStepId,
            $nextStepId
        );
        $this->assertSame($selectedRouteStepId, $nextStepId);
        $this->assertSame(
            10,
            (int) DB::table('workflow_instances')
                ->where('request_id', $request->id)
                ->value('approval_route_id')
        );
    }

    public function test_rejection_and_return_require_reasons_and_unauthorized_users_cannot_use_them(): void
    {
        $this->createPublishedWorkflow();
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('tasks.reject', $taskId), ['comments' => 'Unauthorized.'])
            ->assertForbidden();
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('tasks.return', $taskId), ['comments' => 'Unauthorized.'])
            ->assertForbidden();
        $this->actingAs(User::query()->findOrFail(2))
            ->post(route('tasks.reject', $taskId), [])
            ->assertSessionHasErrors('comments');
        $this->assertSame(0, DB::table('approval_actions')->count());
    }

    public function test_authorized_rejection_records_reason_and_notifies_only_the_requester(): void
    {
        $this->createPublishedWorkflow();
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');

        $this->actingAs(User::query()->findOrFail(2))
            ->post(route('tasks.reject', $taskId), ['comments' => 'The dates conflict with policy.'])
            ->assertRedirect(route('tasks.index'));

        $this->assertSame('REJECT', $this->approvalActionCode($taskId));
        $this->assertSame(
            'The dates conflict with policy.',
            DB::table('approval_actions')->where('task_id', $taskId)->value('comments')
        );
        $this->assertSame(
            'REJECTED',
            $this->lookupCode('WORKFLOW_INSTANCE_STATUS', DB::table('workflow_instances')->value('status_id'))
        );
        $this->assertSame(1, DB::table('notifications')->where('user_id', 1)->count());
        $this->assertSame(1, DB::table('notifications')->where('user_id', 2)->count());
    }

    public function test_department_manager_acting_authority_can_execute_the_approval(): void
    {
        $this->createPublishedWorkflow();
        $this->addUserWithRole(5, 'Acting Manager', 1, 1);
        DB::table('department_manager_assignments')->insert([
            'department_id' => 1,
            'user_id' => 5,
            'assignment_type' => 'ACTING',
            'status_id' => $this->statusId('ACTIVE', 'MANAGER_ASSIGNMENT_STATUS'),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'effective_start_at' => now()->subMinute(),
            'effective_end_at' => now()->addDay(),
        ]);
        DB::table('department_manager_assignments')
            ->where('user_id', 2)
            ->update(['status_id' => $this->statusId('INACTIVE', 'MANAGER_ASSIGNMENT_STATUS')]);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');
        $this->assertSame(5, DB::table('tasks')->value('assigned_to'));

        $this->actingAs(User::query()->findOrFail(5))
            ->post(route('tasks.approve', $taskId), ['comments' => 'Acting manager approval.'])
            ->assertRedirect(route('tasks.index'));

        $this->assertSame(5, DB::table('approval_actions')->where('task_id', $taskId)->value('acted_by'));
        $this->assertNotNull(
            DB::table('approval_actions')->where('task_id', $taskId)->value('department_manager_assignment_id')
        );
    }

    public function test_primary_manager_cannot_act_during_acting_and_resumes_after_expiry_or_revocation(): void
    {
        $this->createPublishedWorkflow();
        $this->addUserWithRole(5, 'Acting Manager', 1, 1);
        $assignmentStatusId = $this->statusId(
            'ACTIVE',
            'MANAGER_ASSIGNMENT_STATUS'
        );
        $actingAssignmentId = $this->createActiveDepartmentManagerActingAssignment(
            5,
            $assignmentStatusId
        );

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $activeTaskId = (int) DB::table('tasks')->value('id');

        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('tasks.approve', $activeTaskId), [
                'comments' => 'Primary cannot act during delegation.',
            ])
            ->assertForbidden();

        $this->actingAs(User::query()->findOrFail(5))
            ->post(route('tasks.approve', $activeTaskId), [
                'comments' => 'Acting manager approval.',
            ])
            ->assertRedirect(route('tasks.index'));

        DB::table('department_manager_assignments')
            ->where('id', $actingAssignmentId)
            ->update([
                'effective_end_at' => now()->subMinute(),
                'end_date' => now()->subDay()->toDateString(),
            ]);
        $expiredAssignmentId = $this->createActiveDepartmentManagerActingAssignment(
            5,
            $assignmentStatusId
        );
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData('Expired acting'))
            ->assertSessionHasNoErrors();
        $expiredTaskId = (int) DB::table('tasks')->orderByDesc('id')->value('id');
        DB::table('department_manager_assignments')
            ->where('id', $expiredAssignmentId)
            ->update([
                'effective_end_at' => now()->subMinute(),
                'end_date' => now()->subDay()->toDateString(),
            ]);

        $this->actingAs(User::query()->findOrFail(5))
            ->post(route('tasks.approve', $expiredTaskId), [
                'comments' => 'Expired acting authority.',
            ])
            ->assertForbidden();
        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('tasks.approve', $expiredTaskId), [
                'comments' => 'Primary resumes after expiry.',
            ])
            ->assertRedirect(route('tasks.index'));

        $revokedAssignmentId = $this->createActiveDepartmentManagerActingAssignment(
            5,
            $assignmentStatusId
        );
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData('Revoked acting'))
            ->assertSessionHasNoErrors();
        $revokedTaskId = (int) DB::table('tasks')->orderByDesc('id')->value('id');
        DB::table('department_manager_assignments')
            ->where('id', $revokedAssignmentId)
            ->update([
                'status_id' => $this->statusId(
                    'INACTIVE',
                    'MANAGER_ASSIGNMENT_STATUS'
                ),
            ]);

        $this->actingAs(User::query()->findOrFail(5))
            ->post(route('tasks.approve', $revokedTaskId), [
                'comments' => 'Revoked acting authority.',
            ])
            ->assertForbidden();
        $this->actingAs(User::query()->findOrFail(2))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('tasks.approve', $revokedTaskId), [
                'comments' => 'Primary resumes after revocation.',
            ])
            ->assertRedirect(route('tasks.index'));
    }

    public function test_returned_request_can_be_resubmitted_to_the_same_pinned_step(): void
    {
        [, $version] = $this->createPublishedWorkflow();
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');

        $this->actingAs(User::query()->findOrFail(2))
            ->post(route('tasks.return', $taskId), ['comments' => 'Please correct the dates.'])
            ->assertRedirect(route('tasks.index'));

        $this->assertSame(
            'WAITING_FOR_REQUESTER',
            $this->lookupCode('WORKFLOW_INSTANCE_STATUS', DB::table('workflow_instances')->value('status_id'))
        );
        $request = EmployeeRequest::query()->firstOrFail();
        $resubmit = $this->submissionData('Corrected leave');
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.resubmit', $request), $resubmit)
            ->assertRedirect(route('requests.show', $request));

        $this->assertSame(2, DB::table('tasks')->count());
        $this->assertSame(
            $version->id,
            DB::table('tasks')->orderByDesc('id')->value('workflow_version_id')
        );
        $this->assertSame(1, DB::table('tasks')->orderByDesc('id')->value('workflow_step_id'));
        $this->assertSame(
            'PENDING_DEPARTMENT_REVIEW',
            $this->lookupCode('REQUEST_STATUS', $request->fresh()->status_id)
        );
        $this->assertSame(1, DB::table('approval_actions')->where('task_id', $taskId)->count());
    }

    public function test_primary_and_acting_officers_can_approve_but_backup_only_users_cannot(): void
    {
        $this->addUserWithRole(3, 'Primary HR Officer', 3, 1);
        $this->addUserWithRole(4, 'Backup HR Officer', 3, 1);
        $this->addUserWithRole(5, 'Acting HR Officer', 3, 1);
        $this->createOfficerResponsibility(3, 3, 4);
        $this->createPublishedWorkflowForRole(3);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');
        $this->assertSame(3, DB::table('tasks')->value('assigned_to'));

        $this->actingAs(User::query()->findOrFail(4))
            ->post(route('tasks.approve', $taskId), ['comments' => 'Backup only.'])
            ->assertForbidden();
        $this->assertSame(0, DB::table('approval_actions')->count());

        $this->actingAs(User::query()->findOrFail(3))
            ->post(route('tasks.approve', $taskId), ['comments' => 'Primary approval.'])
            ->assertRedirect(route('tasks.index'));
        $this->assertSame('APPROVE', $this->approvalActionCode($taskId));
    }

    public function test_current_acting_officer_can_approve_and_takes_precedence(): void
    {
        $this->addUserWithRole(3, 'Primary HR Officer', 3, 1);
        $this->addUserWithRole(5, 'Acting HR Officer', 3, 1);
        $this->createOfficerResponsibility(3, 3);
        $this->createOfficerActingAssignment(3, 3, 5, true);
        $this->createPublishedWorkflowForRole(3);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');
        $this->assertSame(5, DB::table('tasks')->value('assigned_to'));

        $this->actingAs(User::query()->findOrFail(5))
            ->post(route('tasks.approve', $taskId), ['comments' => 'Acting approval.'])
            ->assertRedirect(route('tasks.index'));

        $this->assertSame(5, DB::table('approval_actions')->where('task_id', $taskId)->value('acted_by'));
    }

    public function test_missing_primary_officer_mapping_fails_safely_at_approval_time(): void
    {
        $this->addUserWithRole(3, 'Primary HR Officer', 3, 1);
        $this->createOfficerResponsibility(3, 3);
        $this->createPublishedWorkflowForRole(3);
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');
        DB::table('officer_responsibilities')->where('officer_role_id', 3)->delete();

        $this->actingAs(User::query()->findOrFail(3))
            ->post(route('tasks.approve', $taskId), ['comments' => 'Missing responsibility.'])
            ->assertSessionHasErrors('workflow');

        $this->assertSame(0, DB::table('approval_actions')->count());
    }

    public function test_expired_or_revoked_acting_officer_is_denied_and_primary_authority_resumes(): void
    {
        $this->addUserWithRole(3, 'Primary HR Officer', 3, 1);
        $this->addUserWithRole(5, 'Acting HR Officer', 3, 1);
        $this->createOfficerResponsibility(3, 3);
        $assignmentId = $this->createOfficerActingAssignment(3, 3, 5, true);
        $this->createPublishedWorkflowForRole(3);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $expiredTaskId = (int) DB::table('tasks')->value('id');
        DB::table('officer_acting_assignments')->where('id', $assignmentId)->update([
            'effective_end_at' => now()->subMinute(),
        ]);

        $this->actingAs(User::query()->findOrFail(5))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 3])
            ->post(route('tasks.approve', $expiredTaskId), ['comments' => 'Expired authority.'])
            ->assertForbidden();
        $this->assertSame(
            0,
            DB::table('approval_actions')->where('task_id', $expiredTaskId)->count()
        );
        $this->actingAs(User::query()->findOrFail(3))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 3])
            ->post(route('tasks.approve', $expiredTaskId), ['comments' => 'Primary resumes.'])
            ->assertRedirect(route('tasks.index'));
        $this->assertSame(3, DB::table('approval_actions')->where('task_id', $expiredTaskId)->value('acted_by'));
        $expiredInstanceId = DB::table('tasks')
            ->where('id', $expiredTaskId)
            ->value('workflow_instance_id');
        $this->assertSame(
            'COMPLETED',
            $this->lookupCode(
                'WORKFLOW_INSTANCE_STATUS',
                DB::table('workflow_instances')->where('id', $expiredInstanceId)->value('status_id')
            )
        );

        $revokedAssignmentId = $this->createOfficerActingAssignment(3, 3, 5, true);
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData('Second leave'))
            ->assertSessionHasNoErrors();
        $revokedTaskId = (int) DB::table('tasks')->orderByDesc('id')->value('id');
        $this->revokeOfficerActingAssignment($revokedAssignmentId, 'Revoked for test.');

        $this->actingAs(User::query()->findOrFail(5))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 3])
            ->post(route('tasks.approve', $revokedTaskId), ['comments' => 'Revoked authority.'])
            ->assertForbidden();
        $this->assertSame(
            0,
            DB::table('approval_actions')->where('task_id', $revokedTaskId)->count()
        );
        $this->actingAs(User::query()->findOrFail(3))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 3])
            ->post(route('tasks.approve', $revokedTaskId), ['comments' => 'Primary resumes after revocation.'])
            ->assertRedirect(route('tasks.index'));
        $this->assertSame(3, DB::table('approval_actions')->where('task_id', $revokedTaskId)->value('acted_by'));
        $revokedTask = DB::table('tasks')->where('id', $revokedTaskId)->first();
        $this->assertSame(
            'COMPLETED',
            $this->lookupCode(
                'WORKFLOW_INSTANCE_STATUS',
                DB::table('workflow_instances')
                    ->where('id', $revokedTask->workflow_instance_id)
                    ->value('status_id')
            )
        );
        $this->assertSame(
            'APPROVED',
            $this->lookupCode(
                'REQUEST_STATUS',
                DB::table('requests')->where('id', $revokedTask->request_id)->value('status_id')
            )
        );
        $this->assertSame(
            'COMPLETED',
            $this->lookupCode(
                'TASK_STATUS',
                DB::table('tasks')->where('id', $revokedTaskId)->value('status_id')
            )
        );
    }

    public function test_wrong_department_wrong_selected_role_and_self_approval_are_denied(): void
    {
        $this->addUserWithRole(3, 'Primary HR Officer', 3, 1);
        $this->addUserWithRole(5, 'Other Department HR Officer', 3, 2);
        $this->addUserWithRole(6, 'Final Approver', 6, 1);
        DB::table('role_user')->insert(['user_id' => 3, 'role_id' => 6]);
        $this->createOfficerResponsibility(3, 3);
        $this->createPublishedWorkflowForRole(3);
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');

        $this->actingAs(User::query()->findOrFail(5))
            ->post(route('tasks.approve', $taskId), ['comments' => 'Wrong department.'])
            ->assertForbidden();
        $this->actingAs(User::query()->findOrFail(3))
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 6])
            ->post(route('tasks.approve', $taskId), ['comments' => 'Wrong selected role.'])
            ->assertForbidden();
        $this->assertSame(0, DB::table('approval_actions')->count());
    }

    public function test_requester_cannot_approve_as_configured_primary_officer(): void
    {
        $this->addUserWithRole(5, 'Acting HR Officer', 3, 1);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 3]);
        $this->createOfficerResponsibility(3, 1);
        $assignmentId = $this->createOfficerActingAssignment(3, 1, 5, true);
        $this->createPublishedWorkflowForRole(3);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 3])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');
        $this->revokeOfficerActingAssignment($assignmentId, 'Revoke acting authority.');

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 3])
            ->post(route('tasks.approve', $taskId), ['comments' => 'Self approval attempt.'])
            ->assertForbidden();
        $this->assertSame(0, DB::table('approval_actions')->count());
    }

    public function test_duplicate_actions_are_rejected_after_a_successful_decision(): void
    {
        $this->createPublishedWorkflow();
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $this->submissionData())
            ->assertSessionHasNoErrors();
        $taskId = (int) DB::table('tasks')->value('id');

        $this->actingAs(User::query()->findOrFail(2))
            ->post(route('tasks.approve', $taskId), ['comments' => 'First action.'])
            ->assertRedirect(route('tasks.index'));
        $this->actingAs(User::query()->findOrFail(2))
            ->post(route('tasks.approve', $taskId), ['comments' => 'Replay.'])
            ->assertSessionHasErrors('task');

        $this->assertSame(1, DB::table('approval_actions')->where('task_id', $taskId)->count());
    }

    public function test_dynamic_department_options_exclude_current_and_inactive_departments_and_refresh_automatically(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Department Change',
            [$this->dynamicDepartmentField()]
        );
        DB::table('departments')->insert([
            ['id' => 3, 'department_name' => 'New Active Department', 'is_active' => true],
            ['id' => 4, 'department_name' => 'Inactive Department', 'is_active' => false],
        ]);

        $formUrl = route('requests.create', ['request_type_id' => 1]);
        $response = $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->get($formUrl)
            ->assertOk()
            ->assertSee('<option value="2"', false)
            ->assertSee('Human Resources')
            ->assertDontSee('<option value="1"', false)
            ->assertDontSee('Inactive Department');

        $schemaVersionId = DB::table('request_form_schema_versions')
            ->where('request_form_schema_id', 1)
            ->where('version_number', 2)
            ->value('id');
        DB::table('departments')->insert([
            'id' => 5,
            'department_name' => 'Recently Created Department',
            'is_active' => true,
        ]);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->get($formUrl)
            ->assertOk()
            ->assertSee('<option value="5"', false)
            ->assertSee('Recently Created Department');

        $this->assertSame(
            $schemaVersionId,
            DB::table('request_form_schema_versions')
                ->where('request_form_schema_id', 1)
                ->where('version_number', 2)
                ->value('id')
        );
    }

    public function test_dynamic_department_positions_endpoint_returns_only_active_positions_for_each_department(): void
    {
        DB::table('departments')->insert([
            ['id' => 3, 'department_name' => 'Operations', 'is_active' => true],
            ['id' => 4, 'department_name' => 'No Positions', 'is_active' => true],
            ['id' => 5, 'department_name' => 'Inactive Department', 'is_active' => false],
        ]);
        DB::table('positions')->insert([
            ['id' => 21, 'department_id' => 2, 'position_name' => 'HR Officer', 'is_active' => true],
            ['id' => 22, 'department_id' => 2, 'position_name' => 'Inactive HR Officer', 'is_active' => false],
            ['id' => 31, 'department_id' => 3, 'position_name' => 'Operations Manager', 'is_active' => true],
            ['id' => 51, 'department_id' => 5, 'position_name' => 'Inactive Department Position', 'is_active' => true],
        ]);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->get(route('requests.department-positions', ['department' => 2]))
            ->assertOk()
            ->assertExactJson([
                ['value' => '21', 'label' => 'HR Officer'],
            ]);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->get(route('requests.department-positions', ['department' => 3]))
            ->assertOk()
            ->assertExactJson([
                ['value' => '31', 'label' => 'Operations Manager'],
            ]);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->get(route('requests.department-positions', ['department' => 4]))
            ->assertOk()
            ->assertExactJson([]);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->get(route('requests.department-positions', ['department' => 5]))
            ->assertNotFound();

        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 6]);
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 6])
            ->get(route('requests.department-positions', ['department' => 2]))
            ->assertForbidden();
    }

    public function test_dynamic_department_position_submission_rejects_mismatched_and_inactive_positions(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Department Change',
            [$this->dynamicDepartmentField(), $this->dynamicDepartmentPositionField()]
        );
        DB::table('departments')->insert([
            'id' => 3,
            'department_name' => 'Operations',
            'is_active' => true,
        ]);
        DB::table('positions')->insert([
            ['id' => 21, 'department_id' => 3, 'position_name' => 'Other Department Position', 'is_active' => true],
            ['id' => 22, 'department_id' => 2, 'position_name' => 'Inactive HR Position', 'is_active' => false],
        ]);

        foreach (['21', '22'] as $positionId) {
            $this->actingAs($this->employee())
                ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
                ->from(route('requests.create', ['request_type_id' => 1]))
                ->post(route('requests.store'), [
                    'request_type_id' => 1,
                    'title' => 'Department change',
                    'request_data' => [
                        'requested_department_id' => '2',
                        'requested_position_id' => $positionId,
                    ],
                ])
                ->assertSessionHasErrors('request_data.requested_position_id');
        }

        $this->assertNoSubmissionArtifacts();
    }

    public function test_dynamic_department_position_submission_accepts_a_valid_pair(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Department Change',
            [$this->dynamicDepartmentField(), $this->dynamicDepartmentPositionField()]
        );
        DB::table('positions')->insert([
            'id' => 21,
            'department_id' => 2,
            'position_name' => 'HR Officer',
            'is_active' => true,
        ]);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->get(route('requests.create', ['request_type_id' => 1]))
            ->assertOk()
            ->assertSee('id="request_data_requested_position_id"', false)
            ->assertSee('disabled', false)
            ->assertSee('data-parent-id="request_data_requested_department_id"', false)
            ->assertSee('data-dependent-position-select', false)
            ->assertSee('No active positions available for this department.', false);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), [
                'request_type_id' => 1,
                'title' => 'Department change',
                'request_data' => [
                    'requested_department_id' => '2',
                    'requested_position_id' => '21',
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $request = EmployeeRequest::query()->firstOrFail();
        $this->assertSame('2', $request->request_data['requested_department_id']);
        $this->assertSame('21', $request->request_data['requested_position_id']);
    }

    public function test_finance_and_it_officers_can_load_dynamic_request_positions(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Department Change',
            [$this->dynamicDepartmentField(), $this->dynamicDepartmentPositionField()]
        );
        DB::table('positions')->insert([
            'id' => 21,
            'department_id' => 2,
            'position_name' => 'HR Officer',
            'is_active' => true,
        ]);

        $migration = require database_path(
            'migrations/2026_12_23_040000_grant_request_submission_to_officer_roles.php'
        );
        $migration->up();

        foreach ([4, 5] as $roleId) {
            DB::table('role_user')->insert([
                'user_id' => 1,
                'role_id' => $roleId,
                'assigned_at' => now(),
            ]);

            $this->actingAs($this->employee())
                ->withSession([User::SELECTED_ROLE_SESSION_KEY => $roleId])
                ->getJson(route('requests.department-positions', 2))
                ->assertOk()
                ->assertJson([
                    ['value' => '21', 'label' => 'HR Officer'],
                ]);
        }
    }

    public function test_dynamic_department_submission_rejects_unknown_inactive_and_requester_departments(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Department Change',
            [$this->dynamicDepartmentField()]
        );
        DB::table('departments')->insert([
            'id' => 3,
            'department_name' => 'Inactive Department',
            'is_active' => false,
        ]);

        foreach ([999, 3, 1] as $departmentId) {
            $data = [
                'request_type_id' => 1,
                'title' => 'Department change',
                'description' => 'Request to move departments.',
                'request_data' => [
                    'requested_department_id' => (string) $departmentId,
                ],
            ];

            $this->actingAs($this->employee())
                ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
                ->from(route('requests.create', ['request_type_id' => 1]))
                ->post(route('requests.store'), $data)
                ->assertSessionHasErrors('request_data.requested_department_id');
        }

        $this->assertNoSubmissionArtifacts();
    }

    public function test_dynamic_department_submission_persists_the_selected_department_id(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Department Change',
            [$this->dynamicDepartmentField()]
        );

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), [
                'request_type_id' => 1,
                'title' => 'Department change',
                'description' => 'Request to move departments.',
                'request_data' => ['requested_department_id' => '2'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $request = EmployeeRequest::query()->firstOrFail();
        $this->assertSame('2', $request->request_data['requested_department_id']);
        $this->assertSame(1, DB::table('requests')->count());
    }

    public function test_returned_department_change_form_refreshes_and_validates_dynamic_options(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Department Change',
            [$this->dynamicDepartmentField()]
        );
        DB::table('departments')->insert([
            'id' => 3,
            'department_name' => 'Recently Created Department',
            'is_active' => true,
        ]);
        $request = $this->submitRequest([
            'request_type_id' => 1,
            'title' => 'Department change',
            'description' => 'Request to move departments.',
            'request_data' => ['requested_department_id' => '2'],
        ]);
        $this->returnRequest($request);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->get(route('requests.show', $request))
            ->assertOk()
            ->assertSee('<option value="3"', false)
            ->assertSee('Recently Created Department')
            ->assertDontSee('<option value="1"', false);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.resubmit', $request), [
                'request_type_id' => 1,
                'title' => 'Corrected department change',
                'request_data' => ['requested_department_id' => '3'],
            ])
            ->assertRedirect(route('requests.show', $request))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            '3',
            $request->fresh()->request_data['requested_department_id']
        );
        $this->assertSame(1, DB::table('requests')->count());
    }

    public function test_returned_department_change_form_reloads_positions_and_revalidates_the_pair(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Department Change',
            [$this->dynamicDepartmentField(), $this->dynamicDepartmentPositionField()]
        );
        DB::table('departments')->insert([
            'id' => 3,
            'department_name' => 'Operations',
            'is_active' => true,
        ]);
        DB::table('positions')->insert([
            ['id' => 21, 'department_id' => 2, 'position_name' => 'HR Officer', 'is_active' => true],
            ['id' => 31, 'department_id' => 3, 'position_name' => 'Operations Manager', 'is_active' => true],
        ]);
        $request = $this->submitRequest([
            'request_type_id' => 1,
            'title' => 'Department change',
            'request_data' => [
                'requested_department_id' => '2',
                'requested_position_id' => '21',
            ],
        ]);
        $this->returnRequest($request);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->get(route('requests.show', $request))
            ->assertOk()
            ->assertSee('id="resubmit_request_data_requested_position_id"', false)
            ->assertSee('data-parent-id="resubmit_request_data_requested_department_id"', false)
            ->assertSee('data-selected-value="21"', false)
            ->assertSee("positionSelect.dataset.selectedValue = ''", false)
            ->assertSee('data-dependent-position-select', false);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->from(route('requests.show', $request))
            ->post(route('requests.resubmit', $request), [
                'request_type_id' => 1,
                'title' => 'Wrong department position',
                'request_data' => [
                    'requested_department_id' => '3',
                    'requested_position_id' => '21',
                ],
            ])
            ->assertSessionHasErrors('request_data.requested_position_id');

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.resubmit', $request), [
                'request_type_id' => 1,
                'title' => 'Corrected department change',
                'request_data' => [
                    'requested_department_id' => '3',
                    'requested_position_id' => '31',
                ],
            ])
            ->assertRedirect(route('requests.show', $request))
            ->assertSessionHasNoErrors();

        $this->assertSame('3', $request->fresh()->request_data['requested_department_id']);
        $this->assertSame('31', $request->fresh()->request_data['requested_position_id']);
        $this->assertSame(1, DB::table('requests')->count());
    }

    public function test_dynamic_department_submission_still_requires_the_selected_role_permission(): void
    {
        $this->createPublishedWorkflowForFormSchema(
            'Department Change',
            [$this->dynamicDepartmentField()]
        );
        DB::table('role_user')->insert([
            'user_id' => 1,
            'role_id' => 1,
        ]);

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->get(route('requests.create', ['request_type_id' => 1]))
            ->assertForbidden();

        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 1])
            ->post(route('requests.store'), [
                'request_type_id' => 1,
                'title' => 'Department change',
                'request_data' => ['requested_department_id' => '2'],
            ])
            ->assertSessionHasErrors('request_type_id');

        $this->assertNoSubmissionArtifacts();
    }

    private function createSchema(): void
    {
        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('category_code');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->string('label')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('departments', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('department_name')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('positions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('department_id');
            $table->string('position_name');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedInteger('account_status_id')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name');
        });

        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->dateTime('assigned_at')->nullable();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('request_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('request_form_schemas', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id')->unique();
            $table->timestamps();
        });

        Schema::create('request_form_schema_versions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_form_schema_id');
            $table->unsignedInteger('version_number');
            $table->string('status', 16)->default('DRAFT');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['request_form_schema_id', 'version_number']);
        });

        Schema::create('request_form_fields', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_form_schema_version_id');
            $table->string('field_key', 80);
            $table->string('label', 150);
            $table->string('field_type', 32);
            $table->unsignedInteger('sort_order');
            $table->boolean('is_required')->default(false);
            $table->boolean('is_conditionable')->default(false);
            $table->string('source', 16)->default('INPUT');
            $table->string('calculator_key', 100)->nullable();
            $table->json('validation_config')->nullable();
            $table->timestamps();
            $table->unique(['request_form_schema_version_id', 'field_key']);
            $table->unique(['request_form_schema_version_id', 'sort_order']);
        });

        Schema::create('request_form_field_options', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_form_field_id');
            $table->string('option_value', 100);
            $table->string('label', 150);
            $table->unsignedInteger('sort_order');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['request_form_field_id', 'option_value']);
            $table->unique(['request_form_field_id', 'sort_order']);
        });

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('setting_key', 100)->unique();
            $table->text('value');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('annual_leave_policies', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedSmallInteger('effective_year')->unique();
            $table->date('effective_date');
            $table->unsignedSmallInteger('entitlement_days');
            $table->unsignedSmallInteger('waiting_period_months')->default(12);
            $table->boolean('is_active')->default(true);
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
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
            $table->unsignedInteger('request_form_schema_version_id')->nullable();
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
            $table->unsignedInteger('approval_route_id')->nullable();
            $table->unsignedInteger('route_step_order')->nullable();
            $table->string('step_name', 150);
            $table->string('assignee_type', 50);
            $table->unsignedInteger('assigned_role_id')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->unsignedInteger('eligibility_role_id')->nullable();
            $table->unsignedBigInteger('eligibility_department_id')->nullable();
            $table->timestamps();
            $table->unique(['workflow_version_id', 'step_order']);
            $table->unique(['id', 'workflow_version_id']);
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

        Schema::create('requests', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('reference_number', 100)->unique();
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('submitted_role_id')->nullable();
            $table->unsignedInteger('request_type_id');
            $table->unsignedBigInteger('department_id');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->json('request_data')->nullable();
            $table->unsignedInteger('request_form_schema_version_id')->nullable();
            $table->unsignedInteger('status_id');
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
            $table->index(
                'request_form_schema_version_id',
                'requests_rfs_version_index'
            );
            $table->foreign(
                'request_form_schema_version_id',
                'requests_rfs_version_fk'
            )
                ->references('id')
                ->on('request_form_schema_versions')
                ->restrictOnDelete();
        });

        Schema::create('request_status_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_id');
            $table->unsignedInteger('old_status_id')->nullable();
            $table->unsignedInteger('new_status_id')->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->text('comment')->nullable();
            $table->dateTime('changed_at')->nullable();
        });

        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_id')->unique();
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('current_step_id')->nullable();
            $table->unsignedInteger('approval_route_id')->nullable();
            $table->unsignedInteger('status_id');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['id', 'workflow_version_id']);
        });

        Schema::create('workflow_instance_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_instance_id');
            $table->unsignedInteger('workflow_version_id');
            $table->string('event_type');
            $table->unsignedInteger('from_step_id')->nullable();
            $table->unsignedInteger('to_step_id')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->text('description')->nullable();
            $table->dateTime('created_at')->nullable();
        });

        Schema::create('approval_actions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('workflow_instance_id');
            $table->unsignedInteger('workflow_version_id');
            $table->unsignedInteger('workflow_step_id');
            $table->unsignedBigInteger('acted_by');
            $table->unsignedInteger('action_id');
            $table->text('comments')->nullable();
            $table->dateTime('acted_at')->nullable();
            $table->unsignedInteger('task_id')->unique();
            $table->unsignedInteger('selected_role_id');
            $table->unsignedInteger('department_manager_assignment_id')->nullable();
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_id');
            $table->unsignedBigInteger('assigned_to');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedInteger('workflow_instance_id')->nullable();
            $table->unsignedInteger('workflow_version_id')->nullable();
            $table->unsignedInteger('workflow_step_id')->nullable();
            $table->string('task_title');
            $table->text('description')->nullable();
            $table->unsignedInteger('status_id');
            $table->unsignedInteger('priority_id');
            $table->dateTime('due_date')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('task_status_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('task_id');
            $table->unsignedInteger('old_status_id')->nullable();
            $table->unsignedInteger('new_status_id')->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->text('comment')->nullable();
            $table->dateTime('changed_at')->nullable();
        });

        Schema::create('department_manager_assignments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->string('assignment_type', 30);
            $table->unsignedInteger('status_id');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('active_primary_department_id')->nullable();
            $table->dateTime('effective_start_at')->nullable();
            $table->dateTime('effective_end_at')->nullable();
            $table->timestamps();
        });

        Schema::create('officer_responsibilities', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('officer_role_id');
            $table->unsignedBigInteger('primary_officer_id');
            $table->unsignedBigInteger('assigned_by');
            $table->timestamps();
            $table->unique(['department_id', 'officer_role_id']);
        });

        Schema::create('officer_responsibility_backups', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('officer_responsibility_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by');
            $table->boolean('is_active')->default(true);
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->timestamps();
        });

        Schema::create('officer_acting_assignments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('officer_role_id');
            $table->unsignedBigInteger('original_officer_id');
            $table->unsignedBigInteger('acting_officer_id');
            $table->unsignedBigInteger('assigned_by');
            $table->unsignedInteger('status_id');
            $table->dateTime('effective_start_at');
            $table->dateTime('effective_end_at');
            $table->text('reason');
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('officer_acting_assignment_histories', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('officer_acting_assignment_id');
            $table->string('event_type', 50);
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('officer_role_id');
            $table->unsignedBigInteger('original_officer_id');
            $table->unsignedBigInteger('acting_officer_id');
            $table->unsignedBigInteger('performed_by');
            $table->unsignedBigInteger('status_id');
            $table->dateTime('effective_start_at');
            $table->dateTime('effective_end_at');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('notification_type_id');
            $table->unsignedInteger('system_message_id')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('related_type', 100)->nullable();
            $table->unsignedInteger('related_id')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 100);
            $table->string('module', 100);
            $table->text('description')->nullable();
            $table->string('target_type', 100)->nullable();
            $table->unsignedInteger('target_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    private function seedBaseRecords(): void
    {
        $categoryIds = [];
        $statuses = [
            'ACCOUNT_STATUS' => ['ACTIVE'],
            'MANAGER_ASSIGNMENT_STATUS' => ['ACTIVE', 'INACTIVE'],
            'REQUEST_STATUS' => [
                'SUBMITTED',
                'PENDING_DEPARTMENT_REVIEW',
                'PENDING_SPECIALIST_REVIEW',
                'PENDING_FINAL_APPROVAL',
                'RETURNED',
                'APPROVED',
                'REJECTED',
            ],
            'WORKFLOW_STATUS' => ['ACTIVE'],
            'WORKFLOW_VERSION_STATUS' => ['DRAFT', 'PUBLISHED', 'SUPERSEDED', 'ARCHIVED'],
            'WORKFLOW_INSTANCE_STATUS' => [
                'IN_PROGRESS',
                'WAITING_FOR_REQUESTER',
                'COMPLETED',
                'REJECTED',
            ],
            'APPROVAL_ACTION' => ['APPROVE', 'REJECT', 'RETURN', 'CANCEL'],
            'TASK_STATUS' => ['PENDING', 'IN_PROGRESS', 'COMPLETED'],
            'TASK_PRIORITY' => ['NORMAL'],
            'NOTIFICATION_TYPE' => [
                'TASK_ASSIGNED',
                'REQUEST_APPROVED',
                'REQUEST_REJECTED',
                'REQUEST_RETURNED',
            ],
        ];

        foreach ($statuses as $categoryCode => $codes) {
            $categoryId = DB::table('lookup_categories')->insertGetId([
                'category_code' => $categoryCode,
                'is_active' => true,
            ]);
            $categoryIds[$categoryCode] = $categoryId;

            foreach ($codes as $code) {
                DB::table('lookup_values')->insert([
                    'category_id' => $categoryId,
                    'value_code' => $code,
                    'label' => $code,
                    'is_active' => true,
                ]);
            }
        }

        DB::table('departments')->insert([
            ['id' => 1, 'department_name' => 'Finance', 'is_active' => true],
            ['id' => 2, 'department_name' => 'Human Resources', 'is_active' => true],
        ]);
        DB::table('users')->insert([
            [
                'id' => 1,
                'name' => 'Employee',
                'department_id' => 1,
                'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
            ],
            [
                'id' => 2,
                'name' => 'Department Manager',
                'department_id' => 1,
                'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
            ],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'role_name' => 'Department Manager'],
            ['id' => 2, 'role_name' => 'Employee/Requester'],
            ['id' => 3, 'role_name' => 'HR Officer'],
            ['id' => 4, 'role_name' => 'Finance Officer'],
            ['id' => 5, 'role_name' => 'IT Officer'],
            ['id' => 6, 'role_name' => 'Final Approver'],
        ]);
        DB::table('permissions')->insert([
            ['id' => 1, 'permission_name' => 'requests.submit'],
            ['id' => 2, 'permission_name' => 'requests.view'],
            ['id' => 3, 'permission_name' => 'requests.resubmit'],
            ['id' => 4, 'permission_name' => 'approvals.view'],
            ['id' => 5, 'permission_name' => 'approvals.approve'],
            ['id' => 6, 'permission_name' => 'approvals.reject'],
            ['id' => 7, 'permission_name' => 'approvals.return'],
        ]);
        DB::table('role_user')->insert([
            ['user_id' => 1, 'role_id' => 2],
            ['user_id' => 2, 'role_id' => 1],
        ]);
        DB::table('permission_role')->insert([
            ['role_id' => 2, 'permission_id' => 1],
            ['role_id' => 2, 'permission_id' => 2],
            ['role_id' => 2, 'permission_id' => 3],
        ]);
        foreach ([1, 3, 4, 5, 6] as $roleId) {
            foreach ([4, 5, 6, 7] as $permissionId) {
                DB::table('permission_role')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
        foreach ([1, 3] as $roleId) {
            DB::table('permission_role')->insert([
                'role_id' => $roleId,
                'permission_id' => 1,
            ]);
        }
        DB::table('department_manager_assignments')->insert([
            'department_id' => 1,
            'user_id' => 2,
            'assignment_type' => 'PRIMARY',
            'status_id' => $this->statusId('ACTIVE', 'MANAGER_ASSIGNMENT_STATUS'),
        ]);
        DB::table('system_settings')->insert([
            'setting_key' => 'leave.maximum_duration_days',
            'value' => '20',
            'updated_by' => null,
        ]);
    }

    private function createPublishedWorkflow(
        string $assigneeType = 'ROLE',
        ?int $assignedUserId = null
    ): array {
        [$workflow, $ruleSetId] = $this->createWorkflowWithoutPublishedVersion();
        $version = $this->createVersion(
            $workflow->id,
            1,
            'DRAFT',
            $assigneeType,
            $assignedUserId
        );

        $this->versionService()->publishVersion($version, $this->employee());

        return [$workflow, $version, $ruleSetId];
    }

    private function createPublishedWorkflowForFormSchema(
        string $requestTypeName,
        array $fields
    ): array {
        [$workflow, $ruleSetId] = $this->createWorkflowWithoutPublishedVersion();
        DB::table('request_types')
            ->where('id', $workflow->request_type_id)
            ->update(['type_name' => $requestTypeName]);
        $this->createFormSchemaVersion(
            (int) $workflow->request_type_id,
            2,
            'PUBLISHED',
            $fields
        );
        $version = $this->createVersion($workflow->id, 1, 'DRAFT');
        $this->versionService()->publishVersion($version, $this->employee());

        return [$workflow, $version, $ruleSetId];
    }

    private function createPublishedWorkflowForRole(int $roleId): WorkflowVersion
    {
        [$workflow] = $this->createWorkflowWithoutPublishedVersion();
        $version = $this->createVersion($workflow->id, 1, 'DRAFT', 'ROLE', null, $roleId);
        $this->versionService()->publishVersion($version, $this->employee());

        return $version;
    }

    private function addUserWithRole(
        int $userId,
        string $name,
        int $roleId,
        int $departmentId
    ): void {
        DB::table('users')->insert([
            'id' => $userId,
            'name' => $name,
            'department_id' => $departmentId,
            'account_status_id' => $this->statusId('ACTIVE', 'ACCOUNT_STATUS'),
        ]);
        DB::table('role_user')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
        ]);
    }

    private function createActiveDepartmentManagerActingAssignment(
        int $actingUserId,
        int $statusId
    ): int {
        return DB::table('department_manager_assignments')->insertGetId([
            'department_id' => 1,
            'user_id' => $actingUserId,
            'assignment_type' => 'ACTING',
            'status_id' => $statusId,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'effective_start_at' => now()->subMinute(),
            'effective_end_at' => now()->addDay(),
        ]);
    }

    private function createOfficerResponsibility(
        int $roleId,
        int $primaryOfficerId,
        ?int $backupOfficerId = null
    ): int {
        $responsibilityId = DB::table('officer_responsibilities')->insertGetId([
            'department_id' => 1,
            'officer_role_id' => $roleId,
            'primary_officer_id' => $primaryOfficerId,
            'assigned_by' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($backupOfficerId !== null) {
            DB::table('officer_responsibility_backups')->insert([
                'officer_responsibility_id' => $responsibilityId,
                'user_id' => $backupOfficerId,
                'assigned_by' => 2,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return (int) $responsibilityId;
    }

    private function createOfficerActingAssignment(
        int $roleId,
        int $primaryOfficerId,
        int $actingOfficerId,
        bool $active
    ): int {
        return (int) DB::table('officer_acting_assignments')->insertGetId([
            'department_id' => 1,
            'officer_role_id' => $roleId,
            'original_officer_id' => $primaryOfficerId,
            'acting_officer_id' => $actingOfficerId,
            'assigned_by' => 2,
            'status_id' => $this->statusId(
                $active ? 'ACTIVE' : 'INACTIVE',
                'MANAGER_ASSIGNMENT_STATUS'
            ),
            'effective_start_at' => now()->subDay(),
            'effective_end_at' => now()->addDay(),
            'reason' => 'Test acting authority.',
            'activated_at' => $active ? now()->subDay() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function revokeOfficerActingAssignment(int $assignmentId, string $reason): void
    {
        DB::table('officer_acting_assignments')
            ->where('id', $assignmentId)
            ->update([
                'status_id' => $this->statusId('INACTIVE', 'MANAGER_ASSIGNMENT_STATUS'),
                'revoked_at' => now(),
                'revoked_by' => 2,
                'revocation_reason' => $reason,
                'effective_end_at' => now(),
                'updated_at' => now(),
            ]);
    }

    private function approvalActionCode(int $taskId): ?string
    {
        return DB::table('approval_actions')
            ->join('lookup_values', 'lookup_values.id', '=', 'approval_actions.action_id')
            ->where('approval_actions.task_id', $taskId)
            ->value('lookup_values.value_code');
    }

    private function lookupCode(string $categoryCode, int $lookupId): ?string
    {
        return DB::table('lookup_values')
            ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
            ->where('lookup_categories.category_code', $categoryCode)
            ->where('lookup_values.id', $lookupId)
            ->value('lookup_values.value_code');
    }

    private function createWorkflowWithoutPublishedVersion(): array
    {
        $requestTypeId = DB::table('request_types')->insertGetId([
            'type_name' => 'Leave Request',
            'is_active' => true,
        ]);
        $this->createFormSchemaVersion(
            (int) $requestTypeId,
            1,
            'PUBLISHED',
            $this->defaultLeaveFormFields()
        );
        $workflowId = DB::table('workflows')->insertGetId([
            'request_type_id' => $requestTypeId,
            'workflow_name' => 'Leave Workflow',
            'description' => 'Leave approvals',
            'status_id' => $this->statusId('ACTIVE', 'WORKFLOW_STATUS'),
        ]);
        $ruleSetId = DB::table('workflow_rule_sets')->insertGetId([
            'request_type_id' => $requestTypeId,
            'is_active' => true,
            'created_by' => 1,
        ]);

        return [Workflow::query()->findOrFail($workflowId), $ruleSetId];
    }

    private function submitRequest(array $data): EmployeeRequest
    {
        $this->actingAs($this->employee())
            ->withSession([User::SELECTED_ROLE_SESSION_KEY => 2])
            ->post(route('requests.store'), $data)
            ->assertSessionHasNoErrors();

        return EmployeeRequest::query()->firstOrFail();
    }

    private function returnRequest(EmployeeRequest $request): void
    {
        $taskId = (int) DB::table('tasks')
            ->where('request_id', $request->id)
            ->value('id');

        $this->actingAs(User::query()->findOrFail(2))
            ->post(route('tasks.return', $taskId), [
                'comments' => 'Please correct the request.',
            ])
            ->assertRedirect(route('tasks.index'));
    }

    private function createFormSchemaVersion(
        int $requestTypeId,
        int $versionNumber,
        string $status,
        array $fields
    ): int {
        $schemaId = DB::table('request_form_schemas')
            ->where('request_type_id', $requestTypeId)
            ->value('id');

        if (! $schemaId) {
            $schemaId = DB::table('request_form_schemas')->insertGetId([
                'request_type_id' => $requestTypeId,
            ]);
        }

        $versionId = DB::table('request_form_schema_versions')->insertGetId([
            'request_form_schema_id' => $schemaId,
            'version_number' => $versionNumber,
            'status' => $status,
            'created_by' => 1,
            'published_by' => $status === 'PUBLISHED' ? 1 : null,
            'published_at' => $status === 'PUBLISHED' ? now() : null,
        ]);

        foreach (array_values($fields) as $index => $field) {
            $fieldId = DB::table('request_form_fields')->insertGetId([
                'request_form_schema_version_id' => $versionId,
                'field_key' => $field['field_key'],
                'label' => $field['label'],
                'field_type' => $field['field_type'],
                'sort_order' => $field['sort_order'] ?? $index + 1,
                'is_required' => $field['is_required'] ?? false,
                'is_conditionable' => $field['is_conditionable'] ?? false,
                'source' => $field['source'] ?? 'INPUT',
                'calculator_key' => $field['calculator_key'] ?? null,
                'validation_config' => isset($field['validation_config'])
                    ? json_encode($field['validation_config'])
                    : null,
            ]);

            foreach (array_values($field['options'] ?? []) as $optionIndex => $option) {
                DB::table('request_form_field_options')->insert([
                    'request_form_field_id' => $fieldId,
                    'option_value' => $option['value'],
                    'label' => $option['label'],
                    'sort_order' => $optionIndex + 1,
                    'is_active' => $option['is_active'] ?? true,
                ]);
            }
        }

        return (int) $versionId;
    }

    private function defaultLeaveFormFields(): array
    {
        return [
            [
                'field_key' => 'leave_type',
                'label' => 'Leave type',
                'field_type' => 'select',
                'options' => [
                    ['value' => 'Annual', 'label' => 'Annual leave'],
                    ['value' => 'Sick', 'label' => 'Sick leave'],
                ],
            ],
            [
                'field_key' => 'start_date',
                'label' => 'Start date',
                'field_type' => 'date',
            ],
            [
                'field_key' => 'end_date',
                'label' => 'End date',
                'field_type' => 'date',
            ],
            [
                'field_key' => 'reason',
                'label' => 'Reason',
                'field_type' => 'textarea',
            ],
        ];
    }

    private function allInputTypeFields(): array
    {
        return [
            [
                'field_key' => 'short_text',
                'label' => 'Short text',
                'field_type' => 'text',
                'is_required' => true,
                'validation_config' => ['min_length' => 2, 'max_length' => 10],
            ],
            [
                'field_key' => 'long_text',
                'label' => 'Long text',
                'field_type' => 'textarea',
                'is_required' => true,
                'validation_config' => ['min_length' => 4, 'max_length' => 100],
            ],
            [
                'field_key' => 'whole_number',
                'label' => 'Whole number',
                'field_type' => 'integer',
                'is_required' => true,
                'validation_config' => ['minimum' => '1', 'maximum' => '5'],
            ],
            [
                'field_key' => 'amount',
                'label' => 'Amount',
                'field_type' => 'decimal',
                'is_required' => true,
                'validation_config' => ['minimum' => '0.50', 'maximum' => '2.50'],
            ],
            [
                'field_key' => 'requested_date',
                'label' => 'Requested date',
                'field_type' => 'date',
                'is_required' => true,
                'validation_config' => [
                    'minimum' => '2026-01-01',
                    'maximum' => '2026-12-31',
                ],
            ],
            [
                'field_key' => 'requested_time',
                'label' => 'Requested time',
                'field_type' => 'time',
                'is_required' => true,
                'validation_config' => [
                    'minimum' => '08:00',
                    'maximum' => '17:00',
                ],
            ],
            [
                'field_key' => 'location',
                'label' => 'Location',
                'field_type' => 'select',
                'is_required' => true,
                'options' => [
                    ['value' => 'onsite', 'label' => 'On site'],
                    ['value' => 'inactive', 'label' => 'Inactive option', 'is_active' => false],
                ],
            ],
            [
                'field_key' => 'delivery',
                'label' => 'Delivery',
                'field_type' => 'select',
                'is_required' => true,
                'options' => [
                    ['value' => 'remote', 'label' => 'Remote'],
                ],
            ],
            [
                'field_key' => 'confirmed',
                'label' => 'Confirmed',
                'field_type' => 'checkbox',
                'is_required' => true,
            ],
        ];
    }

    private function assertNoSubmissionArtifacts(): void
    {
        $this->assertSame(0, EmployeeRequest::query()->count());
        $this->assertSame(0, DB::table('workflow_instances')->count());
        $this->assertSame(0, DB::table('tasks')->count());
        $this->assertSame(0, DB::table('request_status_histories')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    private function createVersion(
        int $workflowId,
        int $number,
        string $status,
        string $assigneeType = 'ROLE',
        ?int $assignedUserId = null,
        int $assignedRoleId = 1
    ): WorkflowVersion {
        $requestTypeId = (int) DB::table('workflows')
            ->where('id', $workflowId)
            ->value('request_type_id');
        $schemaVersionId = DB::table('request_form_schema_versions as versions')
            ->join(
                'request_form_schemas as schemas',
                'schemas.id',
                '=',
                'versions.request_form_schema_id'
            )
            ->where('schemas.request_type_id', $requestTypeId)
            ->where('versions.status', 'PUBLISHED')
            ->whereNotNull('versions.published_at')
            ->where('versions.published_at', '<=', now())
            ->orderByDesc('versions.version_number')
            ->value('versions.id');

        $versionId = DB::table('workflow_versions')->insertGetId([
            'workflow_id' => $workflowId,
            'request_form_schema_version_id' => $schemaVersionId,
            'version_number' => $number,
            'status_id' => $this->statusId($status),
            'created_by' => 1,
        ]);

        DB::table('workflow_steps')->insert([
            'workflow_version_id' => $versionId,
            'step_order' => 1,
            'step_name' => 'Manager review',
            'assignee_type' => $assigneeType,
            'assigned_role_id' => $assigneeType === 'ROLE' ? $assignedRoleId : null,
            'assigned_user_id' => $assignedUserId,
            'eligibility_role_id' => $assigneeType === 'USER' ? 2 : null,
            'eligibility_department_id' => $assigneeType === 'USER' ? 1 : null,
        ]);

        return WorkflowVersion::query()->findOrFail($versionId);
    }

    private function submissionData(string $title = 'Annual leave'): array
    {
        return [
            'request_type_id' => 1,
            'title' => $title,
            'description' => 'A request for annual leave.',
            'request_data' => [
                'leave_type' => 'Annual',
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-22',
                'reason' => 'Family leave',
            ],
        ];
    }

    private function dynamicDepartmentField(): array
    {
        return [
            'field_key' => 'requested_department_id',
            'label' => 'Requested Department',
            'field_type' => 'select',
            'is_required' => true,
            'is_conditionable' => false,
            'source' => 'INPUT',
            'validation_config' => [
                'data_source' => 'departments',
                'option_value' => 'id',
                'option_label' => 'department_name',
            ],
        ];
    }

    private function dynamicDepartmentPositionField(): array
    {
        return [
            'field_key' => 'requested_position_id',
            'label' => 'Requested Position',
            'field_type' => 'select',
            'is_required' => true,
            'is_conditionable' => false,
            'source' => 'INPUT',
            'validation_config' => [
                'data_source' => 'department_positions',
                'parent_field' => 'requested_department_id',
                'option_value' => 'id',
                'option_label' => 'position_name',
            ],
        ];
    }

    private function versionService(): WorkflowVersionService
    {
        return new WorkflowVersionService(
            $this->createMock(WorkflowVersionRepositoryInterface::class)
        );
    }

    private function employee(): User
    {
        return User::query()->findOrFail(1);
    }

    private function statusId(string $valueCode, string $categoryCode = 'WORKFLOW_VERSION_STATUS'): int
    {
        return (int) DB::table('lookup_values')
            ->join('lookup_categories', 'lookup_categories.id', '=', 'lookup_values.category_id')
            ->where('lookup_categories.category_code', $categoryCode)
            ->where('lookup_values.value_code', $valueCode)
            ->value('lookup_values.id');
    }
}
