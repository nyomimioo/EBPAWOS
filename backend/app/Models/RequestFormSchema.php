<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class RequestFormSchema extends Model
{
    protected $fillable = [
        'request_type_id',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $schema): void {
            if ($schema->isDirty('request_type_id')) {
                throw new RuntimeException('A schema cannot be reassigned to another Request Type.');
            }
        });

        static::deleting(function (self $schema): void {
            if ($schema->versions()->exists()) {
                throw new RuntimeException('A schema with versions cannot be deleted.');
            }
        });
    }

    public function requestType(): BelongsTo
    {
        return $this->belongsTo(RequestType::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(RequestFormSchemaVersion::class);
    }

    public function currentPublishedVersion(): ?RequestFormSchemaVersion
    {
        return $this->versions()
            ->where('status', RequestFormSchemaVersion::STATUS_PUBLISHED)
            ->orderByDesc('version_number')
            ->first();
    }
}
