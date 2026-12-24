<?php

namespace Tests\Feature;

use App\Models\RequestFormSchemaVersion;
use App\Models\RequestType;
use App\Models\User;
use App\Services\RequestFormSchemaService;
use App\Services\RequestFormSchemaSubmissionValidator;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSystemMessageFixtures;
use Tests\TestCase;

class RequestFormSchemaManagementTest extends TestCase
{
    use CreatesSystemMessageFixtures;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        DB::statement('PRAGMA foreign_keys = ON');

        $this->createTestSchema();
        $this->createSystemMessageFixtures();
        $this->administrator = $this->makeUser([
            'request-types.view',
            'request-types.update',
        ]);
        $this->actingAs($this->administrator);
    }

    public function test_administrator_can_create_draft_and_add_and_edit_fields_and_select_options(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);

        $this->assertSame('DRAFT', $version->status);
        $this->assertSame(1, $version->version_number);

        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'reason',
            'label' => 'Reason',
            'field_type' => 'text',
            'is_required' => '1',
            'is_conditionable' => '1',
            'validation_config' => ['min_length' => '1', 'max_length' => '250'],
        ]))->assertRedirect();

        $field = $version->fields()->firstOrFail();
        $this->assertTrue($field->is_required);
        $this->assertTrue($field->is_conditionable);
        $this->assertSame(['min_length' => '1', 'max_length' => '250'], $field->validation_config);

        $this->put(route('request-types.form-schemas.fields.update', [$requestType, $version, $field]), $this->fieldData([
            'field_key' => 'reason',
            'label' => 'Request category',
            'field_type' => 'select',
            'is_required' => '1',
            'is_conditionable' => '0',
            'options' => [
                ['value' => 'general', 'label' => 'General'],
                ['value' => 'urgent', 'label' => 'Urgent'],
            ],
        ]))->assertRedirect();

        $field->refresh()->load('options');
        $this->assertSame('Request category', $field->label);
        $this->assertSame('select', $field->field_type);
        $this->assertTrue($field->is_required);
        $this->assertFalse($field->is_conditionable);
        $this->assertSame(['general', 'urgent'], $field->options->pluck('option_value')->all());
        $this->assertSame([1, 2], $field->options->pluck('sort_order')->all());
    }

    public function test_duplicate_field_keys_and_unsupported_field_types_are_rejected(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);
        $this->postField($requestType, $version, $this->fieldData(['field_key' => 'purpose']))->assertRedirect();

        $this->from(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
                'field_key' => 'purpose',
                'label' => 'Duplicate key',
            ]))
            ->assertSessionHasErrors('field_key');

        $this->from(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
                'field_key' => 'unsupported',
                'field_type' => 'html',
            ]))
            ->assertSessionHasErrors('field_type');

        $this->assertSame(1, $version->fields()->count());
    }

    public function test_dropdown_requires_nonempty_options_with_unique_values(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);

        $this->from(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
                'field_key' => 'category',
                'field_type' => 'select',
            ]))
            ->assertSessionHasErrors('options');

        $this->from(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
                'field_key' => 'category',
                'field_type' => 'select',
                'options' => [
                    ['value' => 'General', 'label' => 'General'],
                    ['value' => 'general', 'label' => 'Duplicate'],
                ],
            ]))
            ->assertSessionHasErrors('options.1.value');

        $this->from(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
                'field_key' => 'text_with_options',
                'field_type' => 'text',
                'options' => [['value' => 'x', 'label' => 'Not allowed']],
            ]))
            ->assertSessionHasErrors('options');

        $this->assertSame(0, $version->fields()->count());
    }

    public function test_department_dropdown_persists_canonical_dynamic_source_without_static_options(): void
    {
        $requestType = $this->createRequestType('Department Change');
        $version = $this->createDraft($requestType);

        $this->get(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->assertOk()
            ->assertSee('Data Source')
            ->assertSee('Departments');

        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'requested_department_id',
            'label' => 'Requested Department',
            'field_type' => 'select',
            'is_required' => '1',
            'is_conditionable' => '0',
            'validation_config' => ['data_source' => 'departments'],
        ]))->assertRedirect();

        $field = $version->fields()
            ->where('field_key', 'requested_department_id')
            ->with('options')
            ->firstOrFail();
        $expectedConfiguration = [
            'data_source' => 'departments',
            'option_value' => 'id',
            'option_label' => 'department_name',
        ];

        $this->assertSame($expectedConfiguration, $field->validation_config);
        $this->assertTrue($field->is_required);
        $this->assertFalse($field->is_conditionable);
        $this->assertCount(0, $field->options);

        $this->post(route('request-types.form-schemas.publish', [$requestType, $version]))
            ->assertRedirect();
        $this->assertSame(
            $expectedConfiguration,
            $field->fresh()->validation_config
        );

        $nextDraft = $this->createDraft($requestType);
        $clonedField = $nextDraft->fields()
            ->where('field_key', 'requested_department_id')
            ->with('options')
            ->firstOrFail();

        $this->assertSame($expectedConfiguration, $clonedField->validation_config);
        $this->assertCount(0, $clonedField->options);
        $this->assertSame('PUBLISHED', $version->fresh()->status);
    }

    public function test_dynamic_department_dropdown_rejects_manual_options_and_invalid_mappings(): void
    {
        $requestType = $this->createRequestType('Department Change');
        $version = $this->createDraft($requestType);

        $this->from(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
                'field_key' => 'requested_department_id',
                'label' => 'Requested Department',
                'field_type' => 'select',
                'validation_config' => [
                    'data_source' => 'departments',
                    'option_value' => 'department_name',
                ],
            ]))
            ->assertSessionHasErrors('validation_config.option_value');

        $this->from(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
                'field_key' => 'requested_department_id',
                'label' => 'Requested Department',
                'field_type' => 'select',
                'validation_config' => ['data_source' => 'departments'],
                'options' => [['value' => '1', 'label' => 'Forged Department']],
            ]))
            ->assertSessionHasErrors('validation_config.data_source');

        $this->assertSame(0, $version->fields()->count());
    }

    public function test_department_position_dropdown_stores_parent_mapping_and_requires_department_field(): void
    {
        $requestType = $this->createRequestType('Department Change');
        $version = $this->createDraft($requestType);

        $this->get(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->assertOk()
            ->assertSee('Department Positions');

        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'requested_position_id',
            'label' => 'Requested Position',
            'field_type' => 'select',
            'validation_config' => ['data_source' => 'department_positions'],
        ]))->assertRedirect();

        $positionField = $version->fields()
            ->where('field_key', 'requested_position_id')
            ->with('options')
            ->firstOrFail();
        $this->assertSame([
            'data_source' => 'department_positions',
            'parent_field' => 'requested_department_id',
            'option_value' => 'id',
            'option_label' => 'position_name',
        ], $positionField->validation_config);
        $this->assertCount(0, $positionField->options);
        $this->assertFalse(
            app(RequestFormSchemaSubmissionValidator::class)->isUsable(
                $version->fresh('fields.options')
            )
        );

        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'requested_department_id',
            'label' => 'Requested Department',
            'field_type' => 'select',
            'validation_config' => ['data_source' => 'departments'],
        ]))->assertRedirect();

        $this->assertTrue(
            app(RequestFormSchemaSubmissionValidator::class)->isUsable(
                $version->fresh('fields.options')
            )
        );
        $this->post(route('request-types.form-schemas.publish', [$requestType, $version]))
            ->assertRedirect();
        $this->assertSame('PUBLISHED', $version->fresh()->status);
    }

    public function test_dropdown_and_radio_options_persist_and_schema_can_be_published(): void
    {
        $requestType = $this->createRequestType('Travel Request');
        $version = $this->createDraft($requestType);
        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'summary',
            'label' => 'Summary',
        ]))->assertRedirect();
        $this->post(route('request-types.form-schemas.publish', [$requestType, $version]))
            ->assertRedirect();

        for ($versionNumber = 2; $versionNumber <= 6; $versionNumber++) {
            $version = $this->createDraft($requestType);
            $this->assertSame($versionNumber, $version->version_number);
            $this->post(route('request-types.form-schemas.publish', [$requestType, $version]))
                ->assertRedirect();
        }

        $version = $this->createDraft($requestType);
        $this->assertSame(7, $version->version_number);

        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'travel_type',
            'label' => 'Travel Type',
            'field_type' => 'select',
            'is_required' => '1',
            'is_conditionable' => '1',
            'options' => [
                ['value' => 'domestic', 'label' => 'Domestic'],
                ['value' => 'international', 'label' => 'International'],
                ['value' => 'other', 'label' => 'Other'],
            ],
        ]))->assertRedirect();

        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'travel_class',
            'label' => 'Travel Class',
            'field_type' => 'radio',
            'is_required' => '1',
            'is_conditionable' => '1',
            'options' => [
                ['value' => 'standard', 'label' => 'Standard'],
                ['value' => 'flexible', 'label' => 'Flexible'],
            ],
        ]))->assertRedirect();

        $travelType = $version->fields()
            ->where('field_key', 'travel_type')
            ->with('options')
            ->firstOrFail();
        $travelClass = $version->fields()
            ->where('field_key', 'travel_class')
            ->with('options')
            ->firstOrFail();

        $this->assertSame(
            ['domestic', 'international', 'other'],
            $travelType->options->pluck('option_value')->all()
        );
        $this->assertSame(
            ['Domestic', 'International', 'Other'],
            $travelType->options->pluck('label')->all()
        );
        $this->assertSame(
            ['standard', 'flexible'],
            $travelClass->options->pluck('option_value')->all()
        );

        $this->post(route('request-types.form-schemas.publish', [$requestType, $version]))
            ->assertRedirect(route('request-types.form-schemas.show', [$requestType, $version]));

        $this->assertSame('PUBLISHED', $version->fresh()->status);
        $this->assertSame(
            ['domestic', 'international', 'other'],
            $travelType->fresh()->options->pluck('option_value')->all()
        );
        $this->assertSame(
            ['standard', 'flexible'],
            $travelClass->fresh()->options->pluck('option_value')->all()
        );
    }

    public function test_form_schema_migration_recovery_declares_explicit_short_index_names(): void
    {
        $migration = file_get_contents(database_path(
            'migrations/2026_12_20_080000_create_request_form_schema_tables.php'
        ));
        $recovery = file_get_contents(app_path(
            'Support/Database/RequestFormSchemaMigrationRecovery.php'
        ));
        $indexNames = [
            'rfs_request_type_uq',
            'rfsv_schema_version_uq',
            'rfsv_schema_status_idx',
            'rff_version_key_uq',
            'rff_version_order_uq',
            'rffo_field_value_uq',
            'rffo_field_order_uq',
        ];

        $this->assertStringContainsString('RequestFormSchemaMigrationRecovery', $migration);
        foreach ($indexNames as $indexName) {
            $this->assertLessThanOrEqual(64, strlen($indexName), $indexName);
            $this->assertStringContainsString("'{$indexName}'", $recovery);
        }
    }

    public function test_field_order_can_be_rearranged_without_duplicates(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);
        $this->postField($requestType, $version, $this->fieldData(['field_key' => 'first']))->assertRedirect();
        $this->postField($requestType, $version, $this->fieldData(['field_key' => 'second']))->assertRedirect();

        $ids = $version->fields()->orderBy('sort_order')->pluck('id')->all();
        $this->post(route('request-types.form-schemas.fields.reorder', [$requestType, $version]), [
            'field_ids' => array_reverse($ids),
        ])->assertRedirect();

        $this->assertSame(
            ['second', 'first'],
            $version->fields()->orderBy('sort_order')->pluck('field_key')->all()
        );
        $this->assertSame([1, 2], $version->fields()->orderBy('sort_order')->pluck('sort_order')->all());
    }

    public function test_numeric_limits_reject_nonfinite_exponents_and_out_of_range_values(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);

        foreach (['NAN', 'INF', '-INF', '1e999', '9999999999999999'] as $index => $value) {
            $this->from(route('request-types.form-schemas.fields.create', [$requestType, $version]))
                ->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
                    'field_key' => 'invalid_numeric_'.$index,
                    'field_type' => 'decimal',
                    'validation_config' => ['minimum' => $value],
                ]))
                ->assertSessionHasErrors('validation_config.minimum');
        }

        $this->from(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
                'field_key' => 'reversed_bounds',
                'field_type' => 'decimal',
                'validation_config' => ['minimum' => '10', 'maximum' => '2'],
            ]))
            ->assertSessionHasErrors('validation_config.maximum');

        $this->from(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
                'field_key' => 'unknown_config',
                'validation_config' => ['expression' => 'phpinfo()'],
            ]))
            ->assertSessionHasErrors('validation_config');

        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'valid_numeric',
            'field_type' => 'decimal',
            'validation_config' => [
                'minimum' => '999999999999999.1234567890',
                'maximum' => '999999999999999.1234567890',
            ],
        ]))->assertRedirect();

        $this->assertSame(1, $version->fields()->count());
    }

    public function test_duplicate_draft_is_rejected_and_sequential_versions_increment(): void
    {
        $requestType = $this->createRequestType();
        $firstDraft = $this->createDraft($requestType);

        $this->from(route('request-types.form-schemas.index', $requestType))
            ->post(route('request-types.form-schemas.store', $requestType))
            ->assertSessionHasErrors('schema');
        $this->assertSame(1, $requestType->formSchema()->firstOrFail()->versions()->count());

        $this->postField($requestType, $firstDraft, $this->fieldData(['field_key' => 'summary']))->assertRedirect();
        $this->post(route('request-types.form-schemas.publish', [$requestType, $firstDraft]))->assertRedirect();
        $secondDraft = $this->createDraft($requestType);

        $this->assertSame(2, $secondDraft->version_number);
    }

    public function test_draft_cannot_be_published_by_mass_assignment_or_ordinary_update(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);

        $version->update(['status' => 'PUBLISHED']);
        $this->assertSame('DRAFT', $version->refresh()->status);

        $this->assertRuntimeFailure(fn () => $version
            ->forceFill(['status' => 'PUBLISHED'])
            ->save());

        $schema = $requestType->formSchema()->firstOrFail();
        $this->assertRuntimeFailure(fn () => RequestFormSchemaVersion::query()->forceCreate([
            'request_form_schema_id' => $schema->id,
            'version_number' => 2,
            'status' => 'PUBLISHED',
        ]));

        $this->assertSame(1, $schema->versions()->count());
        $this->assertSame('DRAFT', $version->refresh()->status);
    }

    public function test_valid_schema_publishes_and_empty_or_unregistered_computed_schema_is_rejected(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);

        $this->post(route('request-types.form-schemas.publish', [$requestType, $version]))
            ->assertSessionHasErrors('schema');
        $this->assertSame('DRAFT', $version->refresh()->status);

        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'description',
            'label' => 'Description',
        ]))->assertRedirect();
        $this->post(route('request-types.form-schemas.publish', [$requestType, $version]))
            ->assertRedirect(route('request-types.form-schemas.show', [$requestType, $version]));

        $version->refresh();
        $this->assertSame('PUBLISHED', $version->status);
        $this->assertNotNull($version->published_at);
        $this->assertSame($this->administrator->id, $version->published_by);

        $nextVersion = $this->createDraft($requestType);
        $this->assertSame(2, $nextVersion->version_number);
        $this->assertSame(
            ['description'],
            $nextVersion->fields()->pluck('field_key')->all()
        );

        $computedType = $this->createRequestType('Computed Form');
        $computedVersion = $this->createDraft($computedType);
        $this->postField($computedType, $computedVersion, $this->fieldData([
            'field_key' => 'leave_duration',
            'label' => 'Leave Duration',
            'field_type' => 'integer',
            'source' => 'COMPUTED',
            'calculator_key' => 'leave_duration_days',
            'is_required' => '0',
        ]))->assertRedirect();
        $this->post(route('request-types.form-schemas.publish', [$computedType, $computedVersion]))
            ->assertSessionHasErrors('fields');
        $this->assertSame('DRAFT', $computedVersion->refresh()->status);
    }

    public function test_publication_audit_failure_rolls_back_status_and_metadata(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);
        $this->postField($requestType, $version, $this->fieldData(['field_key' => 'summary']))->assertRedirect();
        $auditCount = DB::table('audit_logs')->count();

        DB::unprepared("CREATE TRIGGER fail_schema_publish_audit BEFORE INSERT ON audit_logs
            WHEN NEW.action = 'REQUEST_FORM_SCHEMA_PUBLISHED'
            BEGIN SELECT RAISE(ABORT, 'forced audit failure'); END");

        $this->assertDatabaseFailure(fn () => app(RequestFormSchemaService::class)
            ->publish($version, $this->administrator, '127.0.0.1'));

        $version->refresh();
        $this->assertSame('DRAFT', $version->status);
        $this->assertNull($version->published_by);
        $this->assertNull($version->published_at);
        $this->assertSame($auditCount, DB::table('audit_logs')->count());
    }

    public function test_draft_clone_audit_failure_rolls_back_version_fields_and_options(): void
    {
        $requestType = $this->createRequestType();
        $published = $this->createDraft($requestType);
        $this->postField($requestType, $published, $this->fieldData([
            'field_key' => 'category',
            'field_type' => 'select',
            'options' => [['value' => 'general', 'label' => 'General']],
        ]))->assertRedirect();
        $this->post(route('request-types.form-schemas.publish', [$requestType, $published]))->assertRedirect();
        $auditCount = DB::table('audit_logs')->count();

        DB::unprepared("CREATE TRIGGER fail_schema_draft_audit BEFORE INSERT ON audit_logs
            WHEN NEW.action = 'REQUEST_FORM_SCHEMA_DRAFT_CREATED'
            BEGIN SELECT RAISE(ABORT, 'forced audit failure'); END");

        $this->assertDatabaseFailure(fn () => app(RequestFormSchemaService::class)
            ->createDraft($requestType, $this->administrator, '127.0.0.1'));

        $schema = $requestType->formSchema()->firstOrFail();
        $this->assertSame(1, $schema->versions()->count());
        $this->assertSame(1, DB::table('request_form_fields')->count());
        $this->assertSame(1, DB::table('request_form_field_options')->count());
        $this->assertSame($auditCount, DB::table('audit_logs')->count());
    }

    public function test_published_schema_fields_are_immutable(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);
        $this->postField($requestType, $version, $this->fieldData(['field_key' => 'summary']))->assertRedirect();
        $this->post(route('request-types.form-schemas.publish', [$requestType, $version]))->assertRedirect();

        $field = $version->fields()->firstOrFail();
        $this->from(route('request-types.form-schemas.show', [$requestType, $version]))
            ->put(route('request-types.form-schemas.fields.update', [$requestType, $version, $field]), $this->fieldData([
                'field_key' => 'summary',
                'label' => 'Changed after publication',
            ]))
            ->assertSessionHasErrors('schema');

        $this->get(route('request-types.form-schemas.fields.create', [$requestType, $version]))
            ->assertForbidden();
        $this->assertSame('Summary', $field->refresh()->label);

        $this->expectException(\RuntimeException::class);
        $field->update(['label' => 'Changed through direct model update']);
    }

    public function test_published_mutations_and_reparenting_are_rejected_by_models_and_services(): void
    {
        $requestType = $this->createRequestType();
        $publishedVersion = $this->createDraft($requestType);
        $this->postField($requestType, $publishedVersion, $this->fieldData([
            'field_key' => 'category',
            'field_type' => 'select',
            'options' => [['value' => 'general', 'label' => 'General']],
        ]))->assertRedirect();
        $this->post(route('request-types.form-schemas.publish', [$requestType, $publishedVersion]))->assertRedirect();

        $publishedField = $publishedVersion->fields()->firstOrFail();
        $publishedOption = $publishedField->options()->firstOrFail();
        $draftVersion = $this->createDraft($requestType);
        $draftField = $draftVersion->fields()->firstOrFail();
        $service = app(RequestFormSchemaService::class);

        $this->assertRuntimeFailure(fn () => $publishedField->update(['label' => 'Mutated']));
        $this->assertRuntimeFailure(fn () => $publishedField->delete());
        $this->assertRuntimeFailure(fn () => $publishedField
            ->forceFill(['request_form_schema_version_id' => $draftVersion->id])
            ->save());
        $this->assertRuntimeFailure(fn () => $publishedOption->update(['label' => 'Mutated']));
        $this->assertRuntimeFailure(fn () => $publishedOption->delete());
        $this->assertRuntimeFailure(fn () => $publishedOption
            ->forceFill(['request_form_field_id' => $draftField->id])
            ->save());

        $this->assertValidationFailure(fn () => $service->saveField(
            $publishedVersion,
            $this->fieldData(['field_key' => 'category']),
            $this->administrator,
            '127.0.0.1',
            $publishedField
        ));
        $this->assertValidationFailure(fn () => $service->deleteField(
            $publishedVersion,
            $publishedField,
            $this->administrator,
            '127.0.0.1'
        ));
        $this->assertValidationFailure(fn () => $service->reorderFields(
            $publishedVersion,
            [$publishedField->id],
            $this->administrator,
            '127.0.0.1'
        ));

        $this->assertSame('category', $publishedField->refresh()->field_key);
        $this->assertSame('general', $publishedOption->refresh()->option_value);
    }

    public function test_published_schema_and_parent_deletes_are_restricted(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);
        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'category',
            'field_type' => 'select',
            'options' => [['value' => 'general', 'label' => 'General']],
        ]))->assertRedirect();
        $this->post(route('request-types.form-schemas.publish', [$requestType, $version]))->assertRedirect();

        $schema = $requestType->formSchema()->firstOrFail();
        $field = $version->fields()->firstOrFail();

        $this->assertRuntimeFailure(fn () => $schema->delete());
        $otherRequestType = $this->createRequestType('Schema Reassignment Target');
        $this->assertRuntimeFailure(fn () => $schema->update([
            'request_type_id' => $otherRequestType->id,
        ]));
        $this->assertRuntimeFailure(fn () => $version->delete());
        $this->assertQueryFailure(fn () => DB::table('request_form_schemas')->where('id', $schema->id)->delete());
        $this->assertQueryFailure(fn () => DB::table('request_form_schema_versions')->where('id', $version->id)->delete());
        $this->assertQueryFailure(fn () => DB::table('request_form_fields')->where('id', $field->id)->delete());
        $this->assertQueryFailure(fn () => DB::table('request_types')->where('id', $requestType->id)->delete());

        $this->assertSame('PUBLISHED', $version->refresh()->status);
        $this->assertSame(1, DB::table('request_form_field_options')->count());
    }

    public function test_schema_routes_enforce_permissions_and_request_type_boundaries(): void
    {
        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);
        $this->postField($requestType, $version, $this->fieldData(['field_key' => 'summary']))->assertRedirect();
        $field = $version->fields()->firstOrFail();

        $viewer = $this->makeUser(['request-types.view']);
        $this->actingAs($viewer);
        $this->get(route('request-types.form-schemas.index', $requestType))->assertOk();
        $this->get(route('request-types.form-schemas.show', [$requestType, $version]))->assertOk();
        $this->get(route('request-types.form-schemas.preview', [$requestType, $version]))->assertOk();
        $this->post(route('request-types.form-schemas.store', $requestType))->assertForbidden();
        $this->get(route('request-types.form-schemas.fields.create', [$requestType, $version]))->assertForbidden();
        $this->get(route('request-types.form-schemas.fields.edit', [$requestType, $version, $field]))->assertForbidden();
        $this->post(route('request-types.form-schemas.fields.store', [$requestType, $version]), $this->fieldData([
            'field_key' => 'unauthorized',
        ]))->assertForbidden();
        $this->put(route('request-types.form-schemas.fields.update', [$requestType, $version, $field]), $this->fieldData([
            'field_key' => 'summary',
        ]))->assertForbidden();
        $this->delete(route('request-types.form-schemas.fields.destroy', [$requestType, $version, $field]))->assertForbidden();
        $this->post(route('request-types.form-schemas.fields.reorder', [$requestType, $version]), [
            'field_ids' => [$field->id],
        ])->assertForbidden();
        $this->post(route('request-types.form-schemas.publish', [$requestType, $version]))->assertForbidden();

        $unprivileged = $this->makeUser([]);
        $this->actingAs($unprivileged);
        $this->get(route('request-types.form-schemas.index', $requestType))->assertForbidden();

        $this->actingAs($this->administrator);
        $otherRequestType = $this->createRequestType('Other Request');
        $this->get(route('request-types.form-schemas.show', [$otherRequestType, $version]))
            ->assertNotFound();
        $this->put(route('request-types.form-schemas.fields.update', [$otherRequestType, $version, $field]), $this->fieldData([
            'field_key' => 'cross_request_type',
        ]))->assertNotFound();
    }

    public function test_sqlite_foreign_keys_restrict_parent_deletes(): void
    {
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);

        $requestType = $this->createRequestType();
        $version = $this->createDraft($requestType);
        $this->postField($requestType, $version, $this->fieldData([
            'field_key' => 'category',
            'field_type' => 'select',
            'options' => [['value' => 'general', 'label' => 'General']],
        ]))->assertRedirect();

        $schema = $requestType->formSchema()->firstOrFail();
        $field = $version->fields()->firstOrFail();

        $this->assertQueryFailure(fn () => DB::table('request_form_schemas')->where('id', $schema->id)->delete());
        $this->assertQueryFailure(fn () => DB::table('request_form_schema_versions')->where('id', $version->id)->delete());
        $this->assertQueryFailure(fn () => DB::table('request_form_fields')->where('id', $field->id)->delete());
        $this->assertQueryFailure(fn () => DB::table('request_types')->where('id', $requestType->id)->delete());
    }

    private function createDraft(RequestType $requestType): RequestFormSchemaVersion
    {
        $this->post(route('request-types.form-schemas.store', $requestType))->assertRedirect();

        return RequestFormSchemaVersion::query()
            ->whereHas('schema', fn ($query) => $query->where('request_type_id', $requestType->id))
            ->orderByDesc('version_number')
            ->firstOrFail();
    }

    private function postField(RequestType $requestType, RequestFormSchemaVersion $version, array $data)
    {
        return $this->post(
            route('request-types.form-schemas.fields.store', [$requestType, $version]),
            $data
        );
    }

    private function fieldData(array $overrides = []): array
    {
        return array_replace([
            'field_key' => 'request_reason',
            'label' => 'Summary',
            'field_type' => 'text',
            'source' => 'INPUT',
            'calculator_key' => '',
            'is_required' => '0',
            'is_conditionable' => '0',
        ], $overrides);
    }

    private function assertRuntimeFailure(callable $operation): void
    {
        try {
            $operation();
        } catch (\RuntimeException) {
            return;
        }

        $this->fail('Expected a RuntimeException.');
    }

    private function assertValidationFailure(callable $operation): void
    {
        try {
            $operation();
        } catch (ValidationException) {
            return;
        }

        $this->fail('Expected a ValidationException.');
    }

    private function assertQueryFailure(callable $operation): void
    {
        try {
            $operation();
        } catch (QueryException) {
            return;
        }

        $this->fail('Expected a foreign-key constraint failure.');
    }

    private function assertDatabaseFailure(callable $operation): void
    {
        try {
            $operation();
        } catch (QueryException) {
            return;
        }

        $this->fail('Expected a database failure.');
    }

    private function createRequestType(string $name = 'Dynamic Request'): RequestType
    {
        return RequestType::query()->create([
            'type_name' => $name,
            'description' => null,
            'is_active' => true,
        ]);
    }

    private function makeUser(array $permissionNames): User
    {
        $roleId = DB::table('roles')->insertGetId([
            'role_name' => 'System Administrator '.uniqid(),
            'is_active' => true,
        ]);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Schema Admin',
            'company_email' => 'schema-admin-'.uniqid().'@example.test',
            'password' => bcrypt('test-password'),
        ]);
        DB::table('role_user')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
            'assigned_at' => now(),
        ]);

        foreach ($permissionNames as $permissionName) {
            $permissionId = DB::table('permissions')
                ->where('permission_name', $permissionName)
                ->value('id');
            if (! $permissionId) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'permission_name' => $permissionName,
                ]);
            }
            DB::table('permission_role')->insert([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }

        return User::query()->findOrFail($userId);
    }

    private function createTestSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name')->nullable();
            $table->string('company_email')->nullable();
            $table->string('password')->nullable();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name')->unique();
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->timestamp('assigned_at')->nullable();
            $table->primary(['user_id', 'role_id']);
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });
        Schema::create('request_types', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('request_form_schemas', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('request_type_id')->unique();
            $table->timestamps();
            $table->foreign('request_type_id')->references('id')->on('request_types')->restrictOnDelete();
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
            $table->foreign('request_form_schema_id')->references('id')->on('request_form_schemas')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('published_by')->references('id')->on('users')->nullOnDelete();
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
            $table->foreign('request_form_schema_version_id')->references('id')->on('request_form_schema_versions')->restrictOnDelete();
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
            $table->foreign('request_form_field_id')->references('id')->on('request_form_fields')->restrictOnDelete();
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
            $table->timestamp('created_at')->nullable();
        });
    }
}
