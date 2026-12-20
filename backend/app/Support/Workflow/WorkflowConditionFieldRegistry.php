<?php

namespace App\Support\Workflow;

class WorkflowConditionFieldRegistry
{
    /**
     * Condition fields grouped by canonical request type name.
     *
     * Field keys must match keys stored in requests.request_data.
     */
    private const FIELDS = [
        'Leave Request' => [
            'leave_type' => [
                'label' => 'Leave Type',
                'type' => 'string',
            ],
            'start_date' => [
                'label' => 'Start Date',
                'type' => 'date',
            ],
            'end_date' => [
                'label' => 'End Date',
                'type' => 'date',
            ],
            'reason' => [
                'label' => 'Reason',
                'type' => 'string',
            ],
        ],

        'Exam/Study Leave' => [
            'institution_name' => [
                'label' => 'Institution Name',
                'type' => 'string',
            ],
            'study_type' => [
                'label' => 'Study Type',
                'type' => 'string',
            ],
            'start_date' => [
                'label' => 'Start Date',
                'type' => 'date',
            ],
            'end_date' => [
                'label' => 'End Date',
                'type' => 'date',
            ],
            'reason' => [
                'label' => 'Reason',
                'type' => 'string',
            ],
        ],

        'Salary Advance' => [
            'requested_amount' => [
                'label' => 'Requested Amount',
                'type' => 'decimal',
            ],
            'reason' => [
                'label' => 'Reason',
                'type' => 'string',
            ],
            'requested_payment_date' => [
                'label' => 'Requested Payment Date',
                'type' => 'date',
            ],
            'repayment_arrangement' => [
                'label' => 'Repayment Arrangement',
                'type' => 'string',
            ],
        ],

        'Overtime Pay' => [
            'overtime_date' => [
                'label' => 'Overtime Date',
                'type' => 'date',
            ],
            'start_time' => [
                'label' => 'Start Time',
                'type' => 'time',
            ],
            'end_time' => [
                'label' => 'End Time',
                'type' => 'time',
            ],
            'total_overtime_hours' => [
                'label' => 'Total Overtime Hours',
                'type' => 'decimal',
            ],
            'reason' => [
                'label' => 'Reason',
                'type' => 'string',
            ],
        ],

        'Salary Increment' => [
            'justification' => [
                'label' => 'Justification',
                'type' => 'string',
            ],
            'effective_date' => [
                'label' => 'Effective Date',
                'type' => 'date',
            ],
        ],

        'Reimbursement' => [
            'expense_category' => [
                'label' => 'Expense Category',
                'type' => 'string',
            ],
            'expense_date' => [
                'label' => 'Expense Date',
                'type' => 'date',
            ],
            'amount' => [
                'label' => 'Amount',
                'type' => 'decimal',
            ],
            'business_purpose' => [
                'label' => 'Business Purpose',
                'type' => 'string',
            ],
            'payment_details' => [
                'label' => 'Payment Details',
                'type' => 'string',
            ],
        ],

        'Work Tools/Devices' => [
            'item_name' => [
                'label' => 'Item Name',
                'type' => 'string',
            ],
            'quantity' => [
                'label' => 'Quantity',
                'type' => 'integer',
            ],
            'purpose' => [
                'label' => 'Purpose',
                'type' => 'string',
            ],
            'required_date' => [
                'label' => 'Required Date',
                'type' => 'date',
            ],
            'specification' => [
                'label' => 'Specification',
                'type' => 'string',
            ],
            'supporting_information' => [
                'label' => 'Supporting Information',
                'type' => 'string',
            ],
        ],

        'Software/System Access' => [
            'software_name' => [
                'label' => 'Software Name',
                'type' => 'string',
            ],
            'requested_access_level' => [
                'label' => 'Requested Access Level',
                'type' => 'string',
            ],
            'business_justification' => [
                'label' => 'Business Justification',
                'type' => 'string',
            ],
            'required_date' => [
                'label' => 'Required Date',
                'type' => 'date',
            ],
        ],

        'Training Sponsorship' => [
            'training_name' => [
                'label' => 'Training Name',
                'type' => 'string',
            ],
            'training_provider' => [
                'label' => 'Training Provider',
                'type' => 'string',
            ],
            'training_location' => [
                'label' => 'Training Location',
                'type' => 'string',
            ],
            'training_schedule' => [
                'label' => 'Training Schedule',
                'type' => 'string',
            ],
            'estimated_cost' => [
                'label' => 'Estimated Cost',
                'type' => 'decimal',
            ],
            'business_justification' => [
                'label' => 'Business Justification',
                'type' => 'string',
            ],
        ],

        'Employment Certificate' => [
            'certificate_purpose' => [
                'label' => 'Certificate Purpose',
                'type' => 'string',
            ],
            'document_type' => [
                'label' => 'Document Type',
                'type' => 'string',
            ],
            'recipient_organization' => [
                'label' => 'Recipient Organization',
                'type' => 'string',
            ],
            'required_date' => [
                'label' => 'Required Date',
                'type' => 'date',
            ],
            'additional_instructions' => [
                'label' => 'Additional Instructions',
                'type' => 'string',
            ],
        ],

        'NOC' => [
            'purpose' => [
                'label' => 'Purpose',
                'type' => 'string',
            ],
            'recipient_organization' => [
                'label' => 'Recipient Organization',
                'type' => 'string',
            ],
            'related_details' => [
                'label' => 'Related Details',
                'type' => 'string',
            ],
        ],

        'Department Change' => [
            'current_department' => [
                'label' => 'Current Department',
                'type' => 'string',
            ],
            'requested_department' => [
                'label' => 'Requested Department',
                'type' => 'string',
            ],
            'reason' => [
                'label' => 'Reason',
                'type' => 'string',
            ],
        ],
    ];

    private const OPERATORS = [
        'string' => [
            'EQUALS' => 'Equals',
            'NOT_EQUALS' => 'Does Not Equal',
            'CONTAINS' => 'Contains',
        ],

        'integer' => [
            'EQUALS' => 'Equals',
            'NOT_EQUALS' => 'Does Not Equal',
            'GREATER_THAN' => 'Greater Than',
            'LESS_THAN' => 'Less Than',
            'BETWEEN' => 'Between',
        ],

        'decimal' => [
            'EQUALS' => 'Equals',
            'NOT_EQUALS' => 'Does Not Equal',
            'GREATER_THAN' => 'Greater Than',
            'LESS_THAN' => 'Less Than',
            'BETWEEN' => 'Between',
        ],

        'date' => [
            'EQUALS' => 'Equals',
            'BEFORE' => 'Before',
            'AFTER' => 'After',
            'BETWEEN' => 'Between',
        ],

        'time' => [
            'EQUALS' => 'Equals',
            'BEFORE' => 'Before',
            'AFTER' => 'After',
            'BETWEEN' => 'Between',
        ],
    ];

    public function getRequestTypes(): array
    {
        return array_keys(self::FIELDS);
    }

    public function getFieldsForRequestType(string $requestTypeName): array
    {
        return self::FIELDS[$requestTypeName] ?? [];
    }

    public function getField(
        string $requestTypeName,
        string $fieldKey
    ): ?array {
        return self::FIELDS[$requestTypeName][$fieldKey] ?? null;
    }

    public function getOperatorsForType(string $type): array
    {
        return self::OPERATORS[$type] ?? [];
    }

    public function getOperatorsForField(
        string $requestTypeName,
        string $fieldKey
    ): array {
        $field = $this->getField($requestTypeName, $fieldKey);

        if (!$field) {
            return [];
        }

        return $this->getOperatorsForType($field['type']);
    }
}
