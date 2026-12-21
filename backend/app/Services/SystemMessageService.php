<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SystemMessage;
use App\Models\SystemMessageTranslation;
use App\Models\User;
use App\Support\ResolvedSystemMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Stringable;

class SystemMessageService
{
    public function getMessageByCode(
        string $code,
        array $parameters = [],
        ?string $locale = null
    ): ResolvedSystemMessage {
        $locale = $this->locale($locale ?? $this->currentLocale());
        $entry = Cache::remember(
            $this->cacheKey($code, $locale),
            now()->addMinutes(max(1, (int) config('system_messages.cache_minutes', 60))),
            fn (): array => $this->loadMessage($code)
        );

        if (! $entry['active']) {
            return $this->genericFallback($code, $parameters);
        }

        $translation = $entry['translations'][$locale]
            ?? $entry['translations'][$this->fallbackLocale()]
            ?? null;

        if ($translation === null) {
            return $this->genericFallback($code, $parameters);
        }

        return new ResolvedSystemMessage(
            $code,
            $entry['id'],
            $this->interpolate($translation['title'], $parameters),
            $this->interpolate($translation['message'], $parameters),
            $entry['type']
        );
    }

    public function resolveTranslation(
        SystemMessage $message,
        string $locale
    ): ?SystemMessageTranslation {
        if (! $message->is_active) {
            return null;
        }

        return $message->translations()
            ->where('locale', $locale)
            ->first()
            ?? $message->translations()
                ->where('locale', $this->fallbackLocale())
                ->first();
    }

    public function isActive(string $code): bool
    {
        return SystemMessage::query()
            ->where('message_code', $code)
            ->where('is_active', true)
            ->exists();
    }

    public function currentLocale(): string
    {
        $userLocale = auth()->user()?->getAttribute('preferred_locale');
        $sessionLocale = function_exists('session') ? session('locale') : null;

        return $this->locale($userLocale ?: $sessionLocale ?: app()->getLocale());
    }

    public function supportedLocales(): array
    {
        $locales = array_filter(array_merge(
            (array) config('system_messages.supported_locales', []),
            [(string) config('app.locale', 'en'), $this->fallbackLocale()]
        ));

        return array_values(array_unique(array_map(
            fn ($locale): string => str_replace('_', '-', trim((string) $locale)),
            $locales
        )));
    }

    public function create(
        array $attributes,
        array $translations,
        User $actor,
        ?string $ipAddress
    ): SystemMessage {
        return DB::transaction(function () use ($attributes, $translations, $actor, $ipAddress) {
            $message = SystemMessage::query()->create([
                'message_code' => $attributes['message_code'],
                'message_type' => $attributes['message_type'],
                'category' => $attributes['category'],
                'is_active' => $attributes['is_active'] ?? true,
            ]);

            $this->saveTranslations($message, $translations);
            $this->audit($actor, 'SYSTEM_MESSAGE_CREATED', $message, $ipAddress);

            return $message->load('translations');
        });
    }

    public function update(
        SystemMessage $message,
        array $attributes,
        array $translations,
        User $actor,
        ?string $ipAddress
    ): SystemMessage {
        return DB::transaction(function () use ($message, $attributes, $translations, $actor, $ipAddress) {
            $message->fill([
                'message_type' => $attributes['message_type'],
                'category' => $attributes['category'],
                'is_active' => $attributes['is_active'] ?? false,
            ])->save();

            $this->saveTranslations($message, $translations);
            $message->forgetResolvedCache();
            $this->audit($actor, 'SYSTEM_MESSAGE_UPDATED', $message, $ipAddress);

            return $message->load('translations');
        });
    }

    private function saveTranslations(SystemMessage $message, array $translations): void
    {
        foreach ($translations as $locale => $translation) {
            if (trim((string) ($translation['message'] ?? '')) === '') {
                if ($locale !== $this->fallbackLocale()) {
                    $message->translations()
                        ->where('locale', $locale)
                        ->delete();
                }

                continue;
            }

            SystemMessageTranslation::query()->updateOrCreate(
                [
                    'system_message_id' => $message->id,
                    'locale' => $locale,
                ],
                [
                    'title' => $translation['title'] ?? null,
                    'message' => $translation['message'],
                ]
            );
        }

        $fallbackTranslation = $translations[$this->fallbackLocale()] ?? null;
        if ($fallbackTranslation && trim((string) ($fallbackTranslation['message'] ?? '')) !== '') {
            $message->forceFill([
                'title' => $fallbackTranslation['title'] ?? null,
                'message_template' => $fallbackTranslation['message'],
            ])->save();
        }
    }

    private function audit(
        User $actor,
        string $action,
        SystemMessage $message,
        ?string $ipAddress
    ): void {
        AuditLog::query()->create([
            'user_id' => $actor->id,
            'action' => $action,
            'module' => 'SYSTEM_MESSAGES',
            'description' => $message->message_code,
            'target_type' => SystemMessage::class,
            'target_id' => $message->id,
            'ip_address' => $ipAddress,
        ]);
    }

    private function loadMessage(string $code): array
    {
        $message = SystemMessage::query()
            ->where('message_code', $code)
            ->first();

        if (! $message) {
            return ['active' => false, 'id' => null, 'type' => 'INFO', 'translations' => []];
        }

        $translations = $message->translations()
            ->whereIn('locale', $this->supportedLocales())
            ->get()
            ->keyBy('locale')
            ->map(fn (SystemMessageTranslation $translation): array => [
                'title' => $translation->title,
                'message' => $translation->message,
            ])
            ->all();

        return [
            'active' => (bool) $message->is_active,
            'id' => (int) $message->id,
            'type' => strtoupper((string) $message->message_type),
            'translations' => $translations,
        ];
    }

    private function genericFallback(string $code, array $parameters): ResolvedSystemMessage
    {
        return new ResolvedSystemMessage(
            $code,
            null,
            null,
            $this->interpolate(
                (string) config('system_messages.generic_fallback'),
                $parameters
            ),
            'INFO',
            true
        );
    }

    private function interpolate(?string $text, array $parameters): ?string
    {
        if ($text === null) {
            return null;
        }

        $replacements = [];
        foreach ($parameters as $key => $value) {
            if (! is_scalar($value) && $value !== null && ! $value instanceof Stringable) {
                throw new InvalidArgumentException('System message parameters must be scalar or stringable.');
            }

            $replacements[':'.ltrim((string) $key, ':')] = (string) $value;
        }

        return strtr($text, $replacements);
    }

    private function locale(?string $locale): string
    {
        $locale = str_replace('_', '-', trim((string) $locale));

        return in_array($locale, $this->supportedLocales(), true)
            ? $locale
            : $this->fallbackLocale();
    }

    private function fallbackLocale(): string
    {
        return str_replace('_', '-', (string) config('app.fallback_locale', 'en'));
    }

    private function cacheKey(string $code, string $locale): string
    {
        return "system_message:{$code}:{$locale}";
    }
}
