<?php

namespace Database\Seeders;

use App\Models\LookupCategory;
use App\Models\LookupValue;
use Illuminate\Database\Seeder;

class DepartmentManagerActingNotificationSeeder extends Seeder
{
    public function run(): void
    {
        $category = LookupCategory::query()
            ->where('category_code', 'NOTIFICATION_TYPE')
            ->firstOrFail();

        foreach ([
            'DEPARTMENT_MANAGER_ACTING_CREATED'
                => 'Department Manager Acting Assignment Created',
            'DEPARTMENT_MANAGER_ACTING_REVOKED'
                => 'Department Manager Acting Assignment Revoked',
        ] as $valueCode => $label) {
            LookupValue::updateOrCreate(
                [
                    'category_id' => $category->id,
                    'value_code' => $valueCode,
                ],
                [
                    'label' => $label,
                    'description' => null,
                    'is_active' => true,
                ]
            );
        }
    }
}
