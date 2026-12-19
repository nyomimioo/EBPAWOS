<?php

namespace Database\Seeders;

use App\Models\LookupCategory;
use App\Models\LookupValue;
use Illuminate\Database\Seeder;

class LookupValueSeeder extends Seeder
{
    public function run(): void
    {
        $lookupValues = [

            // 1. Account Status
            'ACCOUNT_STATUS' => [
                ['INACTIVE', 'Inactive'],
                ['ACTIVE', 'Active'],
                ['DEACTIVATED', 'Deactivated'],
            ],

            // 2. Onboarding Status
            'ONBOARDING_STATUS' => [
                ['PENDING_EMAIL_SETUP', 'Pending Email Setup'],
                ['PENDING_ACTIVATION', 'Pending Activation'],
                ['INVITATION_SENT', 'Invitation Sent'],
                ['ACTIVE', 'Active'],
                ['DEACTIVATED', 'Deactivated'],
            ],

            // 3. Manager Assignment Status
            'MANAGER_ASSIGNMENT_STATUS' => [
                ['ACTIVE', 'Active'],
                ['INACTIVE', 'Inactive'],
            ],

            // 4. Invitation Status
            'INVITATION_STATUS' => [
                ['PENDING', 'Pending'],
                ['SENT', 'Sent'],
                ['ACTIVATED', 'Activated'],
                ['EXPIRED', 'Expired'],
                ['REVOKED', 'Revoked'],
                ['FAILED', 'Failed'],
            ],

            // 5. Request Status
            'REQUEST_STATUS' => [
                ['DRAFT', 'Draft'],
                ['SUBMITTED', 'Submitted'],
                ['PENDING_DEPARTMENT_REVIEW', 'Pending Department Review'],
                ['PENDING_SPECIALIST_REVIEW', 'Pending Specialist Review'],
                ['PENDING_FINAL_APPROVAL', 'Pending Final Approval'],
                ['RETURNED', 'Returned'],
                ['APPROVED', 'Approved'],
                ['REJECTED', 'Rejected'],
                ['CANCELLED', 'Cancelled'],
            ],

            // 6. Workflow Status
            'WORKFLOW_STATUS' => [
                ['DRAFT', 'Draft'],
                ['ACTIVE', 'Active'],
                ['INACTIVE', 'Inactive'],
                ['ARCHIVED', 'Archived'],
            ],

            // 7. Workflow Version Status
            'WORKFLOW_VERSION_STATUS' => [
                ['DRAFT', 'Draft'],
                ['PUBLISHED', 'Published'],
                ['SUPERSEDED', 'Superseded'],
                ['ARCHIVED', 'Archived'],
            ],

            // 8. Workflow Instance Status
            'WORKFLOW_INSTANCE_STATUS' => [
                ['IN_PROGRESS', 'In Progress'],
                ['WAITING_FOR_REQUESTER', 'Waiting for Requester'],
                ['COMPLETED', 'Completed'],
                ['REJECTED', 'Rejected'],
                ['CANCELLED', 'Cancelled'],
            ],

            // 9. Approval Action
            'APPROVAL_ACTION' => [
                ['APPROVE', 'Approve'],
                ['REJECT', 'Reject'],
                ['RETURN', 'Return for Correction'],
                ['CANCEL', 'Cancel'],
            ],

            // 10. Task Status
            'TASK_STATUS' => [
                ['PENDING', 'Pending'],
                ['IN_PROGRESS', 'In Progress'],
                ['COMPLETED', 'Completed'],
            ],

            // 11. Task Priority
            'TASK_PRIORITY' => [
                ['LOW', 'Low'],
                ['NORMAL', 'Normal'],
                ['HIGH', 'High'],
                ['URGENT', 'Urgent'],
            ],

            // 12. Notification Type
            'NOTIFICATION_TYPE' => [
                ['EMPLOYEE_REGISTERED', 'Employee Registered'],
                ['ACTIVATION_INVITATION_SENT', 'Activation Invitation Sent'],
                ['REQUEST_SUBMITTED', 'Request Submitted'],
                ['APPROVAL_ASSIGNED', 'Approval Assigned'],
                ['REQUEST_APPROVED', 'Request Approved'],
                ['REQUEST_REJECTED', 'Request Rejected'],
                ['REQUEST_RETURNED', 'Request Returned'],
                ['REQUEST_COMPLETED', 'Request Completed'],
                ['TASK_ASSIGNED', 'Task Assigned'],
                ['TASK_STATUS_UPDATED', 'Task Status Updated'],
                ['DEPARTMENT_MANAGER_ACTING_CREATED', 'Department Manager Acting Assignment Created'],
                ['DEPARTMENT_MANAGER_ACTING_REVOKED', 'Department Manager Acting Assignment Revoked'],
            ],
            // 13. Gender
            'GENDER' => [
                ['MALE', 'Male'],
                ['FEMALE', 'Female'],
            ],
        ];

        foreach ($lookupValues as $categoryCode => $values) {

            $category = LookupCategory::where(
                'category_code',
                $categoryCode
            )->firstOrFail();

            foreach ($values as $index => $value) {

                [$valueCode, $label] = $value;

                LookupValue::updateOrCreate(
                    [
                        'category_id' => $category->id,
                        'value_code' => $valueCode,
                    ],
                    [
                        'label' => $label,
                        'description' => null,
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
