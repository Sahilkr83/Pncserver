<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Support;

use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialSetting;

/**
 * Global settings stored in pnc_trial_settings (key/value, JSON-encoded values).
 */
class Settings
{
    public const CACHE_KEY = 'pnc_trial_settings';

    public const DEFAULTS = [
        // Durations (minutes)
        'duration_default' => 1440,
        'duration_min' => 60,
        'duration_max' => 10080,
        // Restrictions
        'max_trials_per_customer' => 3,      // across all products (0 = unlimited)
        'max_trials_per_product' => 1,       // default per product per customer
        'lifetime_trial_limit' => 0,         // 0 = unlimited
        'cooldown_hours' => 72,
        'require_email_verified' => true,
        'require_phone' => false,
        'phone_property_key' => 'phone',     // Paymenter user property that holds the phone number
        'block_existing_customers' => false, // true = only users with no paid services may request
        'block_duplicate_email' => true,     // same normalized email already used for a trial
        'block_duplicate_phone' => true,
        'block_duplicate_ip' => false,       // IP alone never blocks by default, it only adds risk
        'use_fingerprint' => false,
        'risk_flag_threshold' => 50,         // score at which a request is flagged
        'risk_block_threshold' => 0,         // 0 = never auto-block on risk
        'signal_secret' => null,             // HMAC key for hashed signals (generated on install)
        // Auto deletion
        'auto_delete' => true,
        'delete_delay_minutes' => 0,
        'delete_max_attempts' => 6,
        'retry_backoff_minutes' => 10,
        'history_retention_days' => 0,       // 0 = keep forever
        // Provisioning
        'provision_max_attempts' => 2,
        // Notifications
        'notify_customer' => true,
        'notify_admin' => true,
        'admin_email' => null,
        'expiring_soon_minutes' => 60,
        'discord_webhook' => null,
        'terms_text' => 'Trial services are provided for evaluation only, may be deleted automatically after expiry and must not be used for abuse, mining, spam or attacks.',
    ];

    public static function all(): array
    {
        return Cache::remember(self::CACHE_KEY, 60, function () {
            $stored = TrialSetting::query()->pluck('value', 'key')->map(fn ($v) => json_decode((string) $v, true))->all();

            return array_replace(self::DEFAULTS, $stored);
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        TrialSetting::updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
        Cache::forget(self::CACHE_KEY);
    }

    public static function setMany(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            self::set($key, $value);
        }
    }
}
