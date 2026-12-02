<?php

namespace Paymenter\Extensions\Others\ControlX\Support;

use App\Models\Extension as ExtensionModel;

/**
 * Reads the extension settings (Admin -> Extensions -> ControlX) with safe defaults and clamping.
 */
final class Settings
{
    public const DEFAULTS = [
        'api_base_url' => '',
        'metrics_interval' => 10,
        'heartbeat_interval' => 30,
        'disk_interval' => 60,
        'command_poll_interval' => 10,
        'offline_threshold' => 90,
        'pairing_ttl_minutes' => 15,
        'command_timeout_minutes' => 10,
        'metrics_retention_days' => 8,
        'audit_retention_days' => 180,
    ];

    private static ?array $cache = null;

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function all(): array
    {
        if (self::$cache === null) {
            $values = [];
            try {
                $row = ExtensionModel::where('extension', 'ControlX')->first();
                if ($row) {
                    $values = $row->settings->pluck('value', 'key')->toArray();
                }
            } catch (\Throwable $e) {
                // Tables not ready yet (during install): fall back to defaults.
            }
            self::$cache = $values;
        }

        return self::$cache;
    }

    public static function get(string $key)
    {
        $value = self::all()[$key] ?? null;

        return ($value === null || $value === '') ? (self::DEFAULTS[$key] ?? null) : $value;
    }

    /** Integer setting, falling back to the default when missing/non-numeric, then clamped to [min, max]. */
    public static function int(string $key, int $min, int $max): int
    {
        $value = self::get($key);
        if (! is_numeric($value)) {
            $value = self::DEFAULTS[$key] ?? $min;
        }

        return max($min, min($max, (int) $value));
    }

    public static function metricsInterval(): int { return self::int('metrics_interval', 5, 60); }
    public static function heartbeatInterval(): int { return self::int('heartbeat_interval', 10, 300); }
    public static function diskInterval(): int { return self::int('disk_interval', 30, 3600); }
    public static function pollInterval(): int { return self::int('command_poll_interval', 5, 60); }
    public static function offlineThreshold(): int { return self::int('offline_threshold', 30, 3600); }
    public static function pairingTtlMinutes(): int { return self::int('pairing_ttl_minutes', 1, 1440); }
    public static function commandTimeoutMinutes(): int { return self::int('command_timeout_minutes', 2, 60); }
    public static function metricsRetentionDays(): int { return self::int('metrics_retention_days', 7, 365); }
    public static function auditRetentionDays(): int { return self::int('audit_retention_days', 30, 3650); }

    /** Public base URL of this Paymenter installation (no trailing slash). */
    public static function baseUrl(): string
    {
        $url = trim((string) self::get('api_base_url'));
        if ($url === '') {
            $url = (string) config('app.url');
        }

        return rtrim($url, '/');
    }

    /** Intervals handed to the agent so they can be changed centrally. */
    public static function agentConfig(): array
    {
        return [
            'metrics_interval' => self::metricsInterval(),
            'heartbeat_interval' => self::heartbeatInterval(),
            'disk_interval' => self::diskInterval(),
            'command_poll_interval' => self::pollInterval(),
        ];
    }
}
