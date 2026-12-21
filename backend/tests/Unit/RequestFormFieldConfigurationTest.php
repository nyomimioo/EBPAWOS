<?php

namespace Tests\Unit;

use App\Models\RequestFormField;
use App\Models\RequestFormFieldOption;
use App\Services\RequestFormSchemaSubmissionValidator;
use App\Support\RequestForms\ComputedFieldCalculatorRegistry;
use App\Support\RequestForms\RequestFormFieldTypes;
use App\Support\Workflow\WorkflowConditionOperatorRegistry;
use PHPUnit\Framework\TestCase;

class RequestFormFieldConfigurationTest extends TestCase
{
    public function test_radio_and_email_fields_are_available_to_schema_configuration(): void
    {
        self::assertContains('radio', RequestFormFieldTypes::values());
        self::assertContains('email', RequestFormFieldTypes::values());

        $operators = new WorkflowConditionOperatorRegistry(
            new ComputedFieldCalculatorRegistry
        );
        $radioField = new RequestFormField([
            'field_type' => 'radio',
            'source' => 'INPUT',
            'is_conditionable' => true,
        ]);
        $emailField = new RequestFormField([
            'field_type' => 'email',
            'source' => 'INPUT',
            'is_conditionable' => true,
        ]);

        self::assertSame('select', $operators->typeForField($radioField));
        self::assertSame('string', $operators->typeForField($emailField));
    }

    public function test_email_and_radio_values_use_server_side_schema_validation_rules(): void
    {
        $validator = new RequestFormSchemaSubmissionValidator(
            new ComputedFieldCalculatorRegistry
        );
        $emailField = new RequestFormField([
            'field_type' => 'email',
            'is_required' => true,
            'validation_config' => [],
        ]);
        $radioField = new RequestFormField([
            'field_type' => 'radio',
            'is_required' => true,
        ]);
        $radioField->setRelation('options', collect([
            new RequestFormFieldOption([
                'option_value' => 'standard',
                'is_active' => true,
            ]),
        ]));

        self::assertSame(
            ['required', 'string', 'email', 'max:255'],
            $validator->rulesForField($emailField)
        );
        self::assertSame('required', $validator->rulesForField($radioField)[0]);
        self::assertSame('string', $validator->rulesForField($radioField)[1]);
    }
}
