<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;

class SystemSettingService
{
    public const MAXIMUM_LEAVE_DURATION_KEY = 'leave.maximum_duration_days';

    public const DEFAULT_MAXIMUM_LEAVE_DURATION = 20;

    public function readMaximumLeaveDurationDays(): int
    {
        $setting = SystemSetting::query()->firstOrCreate(
            ['setting_key' => self::MAXIMUM_LEAVE_DURATION_KEY],
            [
                'value' => (string) self::DEFAULT_MAXIMUM_LEAVE_DURATION,
                'updated_by' => null,
            ]
        );

        $value = filter_var($setting->value, FILTER_VALIDATE_INT);

        if ($value === false || $value < 1) {
            $setting->forceFill([
                'value' => (string) self::DEFAULT_MAXIMUM_LEAVE_DURATION,
                'updated_by' => null,
            ])->save();

            return self::DEFAULT_MAXIMUM_LEAVE_DURATION;
        }

        return $value;
    }

    public function maximumLeaveDurationDays(User $actor): int
    {
        $setting = SystemSetting::query()
            ->firstOrCreate(
                ['setting_key' => self::MAXIMUM_LEAVE_DURATION_KEY],
                [
                    'value' => (string) self::DEFAULT_MAXIMUM_LEAVE_DURATION,
                    'updated_by' => $actor->id,
                ]
            );

        $value = filter_var($setting->value, FILTER_VALIDATE_INT);

        if ($value === false || $value < 1) {
            $setting->forceFill([
                'value' => (string) self::DEFAULT_MAXIMUM_LEAVE_DURATION,
                'updated_by' => $actor->id,
            ])->save();

            return self::DEFAULT_MAXIMUM_LEAVE_DURATION;
        }

        return $value;
    }

    public function updateMaximumLeaveDurationDays(
        int $value,
        User $actor,
        string $ipAddress
    ): SystemSetting {
        $setting = SystemSetting::query()->updateOrCreate(
            ['setting_key' => self::MAXIMUM_LEAVE_DURATION_KEY],
            [
                'value' => (string) $value,
                'updated_by' => $actor->id,
            ]
        );

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'SYSTEM_SETTING_UPDATED',
            'module' => 'SYSTEM_SETTINGS',
            'description' => 'Maximum Leave Duration updated to '.$value.' day(s).',
            'target_type' => SystemSetting::class,
            'target_id' => $setting->id,
            'ip_address' => $ipAddress,
        ]);

        return $setting;
    }
}
