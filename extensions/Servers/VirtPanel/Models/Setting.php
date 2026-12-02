<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Setting extends Model
{
    protected $table = 'ext_virtpanel_settings';

    protected $fillable = ['key', 'value'];

    /**
     * Whether the settings table exists yet. Fresh installs run seedDefaults()
     * from installed() right after runMigrations(); if that migration step
     * fails (silently — runMigrations swallows Throwable), the very first
     * query here would raise "Base table not found". Every read/write path is
     * guarded so a missing table degrades to defaults instead of a 500.
     */
    public static function tableExists(): bool
    {
        // Only a positive answer is remembered: a fresh install must notice the table appearing.
        if (self::$tableKnown) {
            return true;
        }

        try {
            return self::$tableKnown = Schema::hasTable((new static)->getTable());
        } catch (\Throwable) {
            return false;
        }
    }

    private static bool $tableKnown = false;

    /**
     * Values read in the last few seconds (the once-a-minute monitor reads the same
     * handful of keys for every server). set() clears the entry, so a save in the
     * same process is visible immediately; other processes see it within the TTL.
     *
     * @var array<string, array{0: float, 1: mixed}>
     */
    private static array $memo = [];

    private const MEMO_TTL = 5.0;

    /**
     * Get a setting value, falling back to the provided default.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        if (!self::tableExists()) {
            return $default;
        }

        $hit = self::$memo[$key] ?? null;
        if ($hit !== null && $hit[0] > microtime(true)) {
            return $hit[1] ?? $default;
        }

        try {
            $row = static::where('key', $key)->first();
        } catch (\Throwable $e) {
            report($e);

            return $default;
        }

        if (!$row || $row->value === null) {
            self::$memo[$key] = [microtime(true) + self::MEMO_TTL, null];

            return $default;
        }

        $value = is_numeric($row->value) ? (str_contains($row->value, '.') ? (float) $row->value : (int) $row->value) : $row->value;
        self::$memo[$key] = [microtime(true) + self::MEMO_TTL, $value];

        return $value;
    }

    /**
     * Set a setting value.
     */
    public static function set(string $key, mixed $value): void
    {
        if (!self::tableExists()) {
            return;
        }

        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);

        unset(self::$memo[$key]);
    }

    /**
     * Default rate-limit configuration used when the admin has not customized anything.
     */
    public static function defaults(): array
    {
        return array_merge(self::rateLimitDefaults(), self::monitoringDefaults());
    }

    /**
     * Defaults for the 2.5.0 monitoring suite (traffic, alerts, DDoS, extra IPs).
     * DDoS auto-protect ships OFF so an upgrade never shuts a VM down on its own
     * until the admin has chosen thresholds.
     */
    public static function monitoringDefaults(): array
    {
        return [
            'monitor_enabled' => 1,

            // Traffic
            'traffic_enabled' => 1,
            'traffic_default_limit_gb' => 0,
            'traffic_default_action' => 'warn',
            'traffic_count_mode' => 'out',
            'traffic_throttle_mbps' => 10,
            'traffic_warn_percent' => 80,

            // Alerts
            'alerts_enabled' => 1,
            'alerts_default_on' => 1,
            'alert_cpu_threshold' => 90,
            'alert_mem_threshold' => 90,
            'alert_disk_threshold' => 90,
            'alert_sustain_minutes' => 5,
            'alert_cooldown_minutes' => 60,
            'alert_down_minutes' => 3,
            'alert_auto_restart_allowed' => 1,

            // DDoS auto-protect
            'ddos_enabled' => 0,
            'ddos_threshold_mbps' => 500,
            'ddos_sustain_minutes' => 3,
            'ddos_action' => 'disconnect',
            'ddos_step1_minutes' => 30,
            'ddos_step2_minutes' => 120,
            'ddos_max_strikes' => 3,
            'ddos_strike_reset_hours' => 24,

            // Outbound traffic protection (stops the VPS when it sends too much)
            'ddos_out_enabled' => 0,
            'ddos_out_threshold_mbps' => 300,
            'ddos_out_sustain_minutes' => 3,

            // Extra IPs
            'extra_ip_mode' => 'nic',
            'low_ip_threshold' => 5,

            // IP storage: automatic MAC per IP
            'mac_auto_generate' => 1,
            'mac_prefix' => '02:00',

            // IP Storage: problem check + auto-assign rules
            'ip_auto_scan_hours' => 0,
            'ip_alloc_strategy' => 'pool_order',
            'ip_alloc_skip_problems' => 1,
            'ip_alloc_same_series' => 0,
            'ip_alloc_rules' => '[]',

            // Admin notifications
            'admin_alert_email' => '',
            'admin_webhook_events' => 'new_vps,provision_failed,traffic_limit,ddos,node_issue,vm_down,low_ips,ip_problem',
        ];
    }

    /**
     * Default rate-limit configuration used when the admin has not customized anything.
     */
    public static function rateLimitDefaults(): array
    {
        return [
            'rate_limit_general_max_attempts' => 5,
            'rate_limit_general_decay_seconds' => 60,
            'rate_limit_console_max_attempts' => 6,
            'rate_limit_console_decay_seconds' => 60,
            'rate_limit_ip_rotation_request_max_attempts' => 3,
            'rate_limit_ip_rotation_request_decay_seconds' => 300,
            'rate_limit_ip_rotation_cancel_max_attempts' => 5,
            'rate_limit_ip_rotation_cancel_decay_seconds' => 60,
            'rate_limit_settings_hostname_max_attempts' => 5,
            'rate_limit_settings_hostname_decay_seconds' => 300,
            'rate_limit_settings_onboot_max_attempts' => 10,
            'rate_limit_settings_onboot_decay_seconds' => 60,
        ];
    }

    /**
     * Seed default settings when none exist.
     */
    public static function seedDefaults(): void
    {
        if (!self::tableExists()) {
            return;
        }

        foreach (self::defaults() as $key => $value) {
            static::firstOrCreate(['key' => $key], ['value' => (string) $value]);
        }

        // Secret for the optional external cron URL (fallback when the Laravel
        // scheduler cannot be used). Generated once, never overwritten.
        static::firstOrCreate(['key' => 'monitor_cron_token'], ['value' => \Illuminate\Support\Str::random(40)]);
    }
}
