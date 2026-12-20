<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class RequestFormFieldOption extends Model
{
    protected $fillable = [
        'option_value',
        'label',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $option): void {
            $option->assertFieldIsEditable();
        });

        static::deleting(function (self $option): void {
            $option->assertFieldIsEditable();
        });
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(RequestFormField::class, 'request_form_field_id');
    }

    private function assertFieldIsEditable(): void
    {
        $originalFieldId = $this->exists
            ? $this->getOriginal('request_form_field_id')
            : null;
        $currentFieldId = $this->request_form_field_id;

        if ($originalFieldId && (int) $originalFieldId !== (int) $currentFieldId) {
            throw new RuntimeException('An option cannot be moved between fields.');
        }

        foreach (array_unique(array_filter([$originalFieldId, $currentFieldId])) as $fieldId) {
            $published = RequestFormField::query()
                ->whereKey($fieldId)
                ->whereHas('schemaVersion', fn ($query) => $query->where(
                    'status',
                    RequestFormSchemaVersion::STATUS_PUBLISHED
                ))
                ->exists();

            if ($published) {
                throw new RuntimeException('Options for a published schema version are immutable.');
            }
        }
    }
}
