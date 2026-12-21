<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class SystemMessage extends Model
{
    protected $fillable = [
        'message_code',
        'message_type',
        'category',
        'is_active',
        'title',
        'message_template',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function translations(): HasMany
    {
        return $this->hasMany(SystemMessageTranslation::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function forgetResolvedCache(): void
    {
        $locales = array_unique(array_map(
            fn ($locale): string => str_replace('_', '-', (string) $locale),
            array_merge(
            (array) config('system_messages.supported_locales', []),
            [
                (string) config('app.locale', 'en'),
                (string) config('app.fallback_locale', 'en'),
            ]
            )
        ));

        foreach ($locales as $locale) {
            Cache::forget("system_message:{$this->message_code}:{$locale}");
        }
    }

    protected static function booted(): void
    {
        static::saved(function (self $message): void {
            $message->forgetResolvedCache();
        });

        static::deleted(function (self $message): void {
            $message->forgetResolvedCache();
        });
    }
}
