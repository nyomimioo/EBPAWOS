<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class RequestFormSchemaVersion extends Model
{
    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_PUBLISHED = 'PUBLISHED';

    protected $fillable = [
        'version_number',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $version): void {
            if ($version->status !== null && $version->status !== self::STATUS_DRAFT) {
                throw new RuntimeException('Versions must be created as Drafts and published through the schema service.');
            }
        });

        static::updating(function (self $version): void {
            if ($version->getOriginal('status') === self::STATUS_PUBLISHED) {
                throw new RuntimeException('Published schema versions are immutable.');
            }
            if ($version->isDirty([
                'request_form_schema_id',
                'version_number',
                'created_by',
                'status',
                'published_by',
                'published_at',
            ])) {
                throw new RuntimeException('Version identity and publication state are controlled by the schema service.');
            }
        });

        static::deleting(function (self $version): void {
            if ($version->status === self::STATUS_PUBLISHED) {
                throw new RuntimeException('Published schema versions are immutable.');
            }
        });
    }

    public function schema(): BelongsTo
    {
        return $this->belongsTo(RequestFormSchema::class, 'request_form_schema_id');
    }

    public function fields(): HasMany
    {
        return $this->hasMany(RequestFormField::class, 'request_form_schema_version_id')
            ->orderBy('sort_order');
    }

    public function workflowVersions(): HasMany
    {
        return $this->hasMany(WorkflowVersion::class, 'request_form_schema_version_id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }
}
