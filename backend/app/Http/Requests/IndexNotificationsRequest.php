<?php

namespace App\Http\Requests;

use App\Filters\NotificationFilter;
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

        $rules = array_replace((new NotificationFilter)->rules(), [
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
        ]);

        if ($this->query('date_from') !== null && $this->query('date_from') !== '') {
            $rules['date_to'][] = 'after_or_equal:date_from';
        }

        return $rules;
    }
}
