<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use App\Models\Extension;
use Throwable;

/**
 * Reads this extension's admin settings (Extensions > PNC Advanced Support System).
 */
final class Settings
{
    public const DEFAULT_EXTENSIONS = 'jpg,jpeg,png,gif,webp,pdf,txt,log,csv,json,zip,gz';

    private static ?array $cache = null;

    private static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        try {
            $extension = Extension::where('extension', 'PNCSupport')->first();

            return self::$cache = $extension ? $extension->settings->pluck('value', 'key')->toArray() : [];
        } catch (Throwable $e) {
            return self::$cache = [];
        }
    }

    public static function get(string $key, $default = null)
    {
        $value = self::all()[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }

    public static function int(string $key, int $default, int $min = 0, int $max = PHP_INT_MAX): int
    {
        return max($min, min($max, (int) self::get($key, $default)));
    }

    public static function bool(string $key, bool $default): bool
    {
        $value = self::all()[$key] ?? null;

        return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
