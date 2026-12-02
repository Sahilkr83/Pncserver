<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'ext_proxmoxve_settings';

    protected $fillable = ['key', 'value'];

    /**
     * Get a setting value, falling back to the provided default.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $row = static::where('key', $key)->first();

        if (!$row || $row->value === null) {
            return $default;
        }

        return is_numeric($row->value) ? (str_contains($row->value, '.') ? (float) $row->value : (int) $row->value) : $row->value;
    }

    /**
     * Set a setting value.
     */
    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
    }

    /**
     * Default rate-limit configuration used when the admin has not customized anything.
     */
    public static function defaults(): array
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
        foreach (self::defaults() as $key => $value) {
            static::firstOrCreate(['key' => $key], ['value' => (string) $value]);
        }
    }
}
