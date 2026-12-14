<?php

namespace App\Http\Requests;

use App\Models\LookupCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexNotificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('notifications.view') ?? false;
    }

    public function rules(): array
    {
        $notificationTypeCategoryId = LookupCategory::query()
            ->where('category_code', 'NOTIFICATION_TYPE')
            ->where('is_active', true)
            ->value('id');

        return [
            'search' => ['nullable', 'string', 'max:255'],
            'notification_type_id' => [
                'nullable',
                'integer',
                Rule::exists('lookup_values', 'id')
                    ->where('category_id', $notificationTypeCategoryId)
                    ->where('is_active', true),
            ],
            'status' => [
                'nullable',
                Rule::in(['read', 'unread']),
            ],
        ];
    }
}
