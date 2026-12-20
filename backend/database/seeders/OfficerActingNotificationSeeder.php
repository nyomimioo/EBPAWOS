<?php

namespace Database\Seeders;

use App\Models\LookupCategory;
use App\Models\LookupValue;
use Illuminate\Database\Seeder;

class OfficerActingNotificationSeeder extends Seeder
{
    public function run(): void
    {
        $category = LookupCategory::query()
            ->where('category_code', 'NOTIFICATION_TYPE')
            ->where('is_active', true)
            ->first();
        if (! $category) {
            throw new RuntimeException('NOTIFICATION_TYPE lookup category is missing.');
        }

        foreach ([
            'OFFICER_ACTING_CREATED' => 'Officer Acting Assignment Created',
            'OFFICER_ACTING_REVOKED' => 'Officer Acting Assignment Revoked',
        ] as $code => $label) {
            LookupValue::updateOrCreate(
                [
                    'category_id' => $category->id,
                    'value_code' => $code,
                ],
                [
                    'label' => $label,
                    'is_active' => true,
                ]
            );
        }
    }
}
