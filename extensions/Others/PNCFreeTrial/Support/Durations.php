<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Support;

use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialProduct;

/**
 * Trial durations are stored in minutes. All timestamps are UTC (the app timezone).
 */
class Durations
{
    public const PRESETS = [
        60 => '1 Hour',
        360 => '6 Hours',
        720 => '12 Hours',
        1440 => '24 Hours',
        2880 => '48 Hours',
        4320 => '72 Hours',
        10080 => '7 Days',
    ];

    /** Product duration, else the global default, always clamped to the global min/max. */
    public static function forProduct(TrialProduct $tp): int
    {
        return self::clamp((int) ($tp->duration_minutes ?: Settings::get('duration_default', 1440)));
    }

    public static function clamp(int $minutes): int
    {
        $min = max(1, (int) Settings::get('duration_min', 60));
        $max = max($min, (int) Settings::get('duration_max', 10080));

        return max($min, min($max, $minutes));
    }

    public static function human(int $minutes): string
    {
        if (isset(self::PRESETS[$minutes])) {
            return self::PRESETS[$minutes];
        }
        if ($minutes % 1440 === 0) {
            return ($minutes / 1440) . ' Days';
        }
        if ($minutes % 60 === 0) {
            return ($minutes / 60) . ' Hours';
        }

        return $minutes . ' Minutes';
    }
}
