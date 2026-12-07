<?php

use App\Models\AppSetting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;

if (! function_exists('ec_datetime')) {
    /**
     * Format a UTC datetime into America/Guayaquil (or user-configured) timezone.
     */
    function ec_datetime(?CarbonInterface $date, string $format = 'd/m/Y H:i', ?string $timezone = null): string
    {
        if (! $date) {
            return '—';
        }

        $tz = $timezone ?: (auth()->user()?->displayTimezone() ?? config('b40.display_timezone', 'America/Guayaquil'));

        return $date->copy()->setTimezone($tz)->format($format);
    }
}

if (! function_exists('b40_setting')) {
    /**
     * Read configurable B40 setting with safe fallback when migrations haven't run yet.
     */
    function b40_setting(string $key, mixed $default = null): mixed
    {
        try {
            if (! Schema::hasTable('app_settings')) {
                return $default;
            }

            return AppSetting::getValue($key, $default);
        } catch (Throwable) {
            return $default;
        }
    }
}
