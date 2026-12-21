<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemMessageTranslation extends Model
{
    protected $fillable = [
        'system_message_id',
        'locale',
        'title',
        'message',
    ];

    public function systemMessage(): BelongsTo
    {
        return $this->belongsTo(SystemMessage::class);
    }

    protected static function booted(): void
    {
        static::saved(function (self $translation): void {
            $translation->systemMessage?->forgetResolvedCache();
        });

        static::deleted(function (self $translation): void {
            $translation->systemMessage?->forgetResolvedCache();
        });
    }
}
