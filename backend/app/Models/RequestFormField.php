<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class RequestFormField extends Model
{
    protected $fillable = [
        'field_key',
        'label',
        'field_type',
        'sort_order',
        'is_required',
        'is_conditionable',
        'source',
        'calculator_key',
        'validation_config',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_conditionable' => 'boolean',
            'validation_config' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $field): void {
            $field->assertParentsAreDraft();
        });

        static::deleting(function (self $field): void {
            $field->assertParentsAreDraft();
        });
    }

    public function schemaVersion(): BelongsTo
    {
        return $this->belongsTo(
            RequestFormSchemaVersion::class,
            'request_form_schema_version_id'
        );
    }

    public function options(): HasMany
    {
        return $this->hasMany(RequestFormFieldOption::class, 'request_form_field_id')
            ->orderBy('sort_order');
    }

    private function assertParentsAreDraft(): void
    {
        $originalVersionId = $this->exists
            ? $this->getOriginal('request_form_schema_version_id')
            : null;
        $currentVersionId = $this->request_form_schema_version_id;

        if ($originalVersionId && (int) $originalVersionId !== (int) $currentVersionId) {
            throw new RuntimeException('A field cannot be moved between schema versions.');
        }

        foreach (array_unique(array_filter([$originalVersionId, $currentVersionId])) as $versionId) {
            $status = RequestFormSchemaVersion::query()
                ->whereKey($versionId)
                ->value('status');
            if ($status === RequestFormSchemaVersion::STATUS_PUBLISHED) {
                throw new RuntimeException('Fields in a published schema version are immutable.');
            }
        }
    }
}
