<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use App\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use RuntimeException;
use Throwable;

/**
 * Settings of the ProxTree → Settings page, kept per ProxTree server. A missing table or row
 * always falls back to the defaults below, so nothing depends on the page having been saved.
 */
final class AddonSettings
{
    private const TABLE = 'proxtree_settings';

    /** key => default. The type of the default decides how a stored value is read. */
    public const DEFAULTS = [
        'default_expiry_time' => '',   // 'HH:MM' (24 h) or '' = none
        'proxy_grace_days' => 2,       // days the control plane keeps a proxy after the service expiry (Paymenter suspends at expiry, cancels later)
        'expiring_soon_days' => 7,     // dashboard: "expires in N d" warning
        'customers_per_page' => 25,    // dashboard: customers listed before "Show more"
        'picker_show_counts' => true,  // checkout node picker: show the free IP count
        'picker_min_free_ips' => 1,    // checkout node picker: hide nodes with fewer free IPs
        'picker_max_ips' => 300,       // checkout IP picker: most IPs listed
        'released_ip_cooldown_days' => 7, // rotation: keep an IP out of replacements this long after a proxy left it (0 = off)
    ];

    private const LIMITS = [
        'expiring_soon_days' => [1, 90],
        'proxy_grace_days' => [0, 90],
        'customers_per_page' => [10, 200],
        'picker_min_free_ips' => [1, 1000],
        'picker_max_ips' => [10, 1000],
        'released_ip_cooldown_days' => [0, 365],
    ];

    private static bool $known = false;

    /** @var array<int, array<string, mixed>> */
    private static array $memo = [];

    public static function ready(bool $migrateIfMissing = false): bool
    {
        if (self::$known) {
            return true;
        }

        try {
            if (DbSchema::hasTable(self::TABLE)) {
                return self::$known = true;
            }

            if ($migrateIfMissing) {
                Schema::migrate();

                return self::$known = DbSchema::hasTable(self::TABLE);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return false;
    }

    /**
     * Every setting of a server: stored value, else the default.
     *
     * @return array<string, mixed>
     */
    public static function all(?int $serverId): array
    {
        $values = self::DEFAULTS;

        if (!$serverId) {
            return $values;
        }

        if (isset(self::$memo[$serverId])) {
            return self::$memo[$serverId];
        }

        $stored = [];
        if (self::ready()) {
            try {
                $stored = DB::table(self::TABLE)->where('server_id', $serverId)->pluck('value', 'key')->all();
            } catch (Throwable $e) {
                report($e);
            }
        }

        foreach (self::DEFAULTS as $key => $default) {
            if (array_key_exists($key, $stored)) {
                $values[$key] = self::normalize($key, $stored[$key]);
            }
        }

        // 2.6.8 kept the default time on the server row; use it until the page saves one.
        if (!array_key_exists('default_expiry_time', $stored)) {
            try {
                $legacy = Notifier::settingsFor(Server::find($serverId))['default_expiry_time'] ?? '';
                $values['default_expiry_time'] = self::normalize('default_expiry_time', $legacy);
            } catch (Throwable) {
                // keep the default
            }
        }

        return self::$memo[$serverId] = $values;
    }

    public static function get(?int $serverId, string $key, mixed $default = null): mixed
    {
        return self::all($serverId)[$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    /**
     * Save the given settings of a server (unknown keys are ignored, values are normalized).
     *
     * @param  array<string, mixed>  $values
     *
     * @throws RuntimeException when the table cannot be created
     */
    public static function set(int $serverId, array $values): void
    {
        if (!self::ready(true)) {
            throw new RuntimeException('The proxtree_settings table could not be created. Run: php artisan migrate --path=extensions/Servers/ProxTree/database/migrations');
        }

        foreach (self::DEFAULTS as $key => $default) {
            if (!array_key_exists($key, $values)) {
                continue;
            }

            $value = self::normalize($key, $values[$key]);

            DB::table(self::TABLE)->updateOrInsert(
                ['server_id' => $serverId, 'key' => $key],
                ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'updated_at' => now()],
            );
        }

        unset(self::$memo[$serverId]);
    }

    /** Time of day as [hour, minute], or null when none is set. */
    public static function expiryTime(?int $serverId): ?array
    {
        $raw = trim((string) self::get($serverId, 'default_expiry_time', ''));

        return preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $raw, $m) ? [(int) $m[1], (int) $m[2]] : null;
    }

    private static function normalize(string $key, mixed $value): mixed
    {
        $default = self::DEFAULTS[$key];

        if (is_bool($default)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        if (is_int($default)) {
            [$min, $max] = self::LIMITS[$key] ?? [PHP_INT_MIN, PHP_INT_MAX];

            return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
        }

        if ($key === 'default_expiry_time') {
            $value = trim((string) $value);

            return preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $value, $m) ? sprintf('%02d:%02d', $m[1], $m[2]) : '';
        }

        return trim((string) $value);
    }
}
