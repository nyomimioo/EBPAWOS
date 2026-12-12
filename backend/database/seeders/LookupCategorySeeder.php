<?php

namespace Database\Seeders;

use App\Models\LookupCategory;
use Illuminate\Database\Seeder;

class LookupCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'category_code' => 'ACCOUNT_STATUS',
                'category_name' => 'Account Status',
                'description' => 'Employee account availability status.',
            ],
            [
                'category_code' => 'ONBOARDING_STATUS',
                'category_name' => 'Onboarding Status',
                'description' => 'Employee onboarding process status.',
            ],
            [
                'category_code' => 'MANAGER_ASSIGNMENT_STATUS',
                'category_name' => 'Manager Assignment Status',
                'description' => 'Department manager assignment status.',
            ],
            [
                'category_code' => 'INVITATION_STATUS',
                'category_name' => 'Invitation Status',
                'description' => 'Employee account activation invitation status.',
            ],
            [
                'category_code' => 'REQUEST_STATUS',
                'category_name' => 'Request Status',
                'description' => 'Employee request processing status.',
            ],
            [
                'category_code' => 'WORKFLOW_STATUS',
                'category_name' => 'Workflow Status',
                'description' => 'Workflow definition status.',
            ],
            [
                'category_code' => 'WORKFLOW_VERSION_STATUS',
                'category_name' => 'Workflow Version Status',
                'description' => 'Workflow version lifecycle status.',
            ],
            [
                'category_code' => 'WORKFLOW_INSTANCE_STATUS',
                'category_name' => 'Workflow Instance Status',
                'description' => 'Workflow execution instance status.',
            ],
            [
                'category_code' => 'APPROVAL_ACTION',
                'category_name' => 'Approval Action',
                'description' => 'Actions performed by workflow approvers.',
            ],
            [
                'category_code' => 'TASK_STATUS',
                'category_name' => 'Task Status',
                'description' => 'Task processing status.',
            ],
            [
                'category_code' => 'TASK_PRIORITY',
                'category_name' => 'Task Priority',
                'description' => 'Task priority levels.',
            ],
            [
                'category_code' => 'NOTIFICATION_TYPE',
                'category_name' => 'Notification Type',
                'description' => 'Types of system notifications.',
            ],
            [
                'category_code' => 'GENDER',
                'category_name' => 'Gender',
                'description' => 'Gender options for employee profile information.',
            ],
        ];

        foreach ($categories as $category) {
            LookupCategory::updateOrCreate(
                ['category_code' => $category['category_code']],
                [
                    'category_name' => $category['category_name'],
                    'description' => $category['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
