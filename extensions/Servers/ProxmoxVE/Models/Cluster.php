<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class Cluster extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    /**
     * Client-area feature toggles (B1) — the admin's master control over what
     * customers see, edited from the ClusterResource "Client area features"
     * section. Every feature defaults to ON for rows that predate the column
     * or miss the key (see the features() accessor below).
     */
    public const FEATURES = [
        'power_start' => 'Start',
        'power_stop' => 'Stop / shutdown',
        'power_reboot' => 'Reboot',
        'power_reset' => 'Reset',
        'console' => 'Console',
        'graphs' => 'Graphs',
        'backups' => 'Backups',
        'snapshots' => 'Snapshots',
        'reinstall' => 'Reinstall',
        'firewall' => 'Firewall',
        'network_view' => 'Network view',
        'task_log' => 'Task log',
        'settings_hostname' => 'Rename hostname (settings)',
        'settings_onboot' => 'Start on boot (settings)',
        'rdns' => 'Reverse DNS (requires OVH)',
    ];

    /**
     * Features that default to OFF instead of ON when the stored JSON has no
     * value for them: rDNS calls the OVH API, so it must be an explicit
     * opt-in per cluster rather than a legacy-row surprise.
     */
    public const FEATURES_DEFAULT_OFF = ['rdns'];

    protected $table = 'ext_proxmoxve_clusters';

    protected $fillable = [
        'name',
        'host',
        'port',
        'token_id',
        'token_secret',
        'verify_ssl',
        'node_strategy',
        'max_vms_per_node',
        'allow_overcommit',
        'cpu_overcommit_ratio',
        'mem_overcommit_ratio',
        'default_storage',
        'backup_storage',
        'console_enabled',
        'active',
        'features',
    ];

    protected function casts(): array
    {
        return [
            'token_secret' => 'encrypted',
            'verify_ssl' => 'boolean',
            'allow_overcommit' => 'boolean',
            'console_enabled' => 'boolean',
            'active' => 'boolean',
            'port' => 'integer',
            'max_vms_per_node' => 'integer',
            'cpu_overcommit_ratio' => 'float',
            'mem_overcommit_ratio' => 'float',
            'features' => 'array',
        ];
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(Node::class);
    }

    public function templates(): HasMany
    {
        return $this->hasMany(Template::class);
    }

    public function ipPools(): HasMany
    {
        return $this->hasMany(IpPool::class);
    }

    public function servers(): HasMany
    {
        return $this->hasMany(Server::class);
    }

    /**
     * Base URL of the PVE API for this cluster.
     */
    public function baseUrl(): string
    {
        return 'https://' . $this->host . ':' . ($this->port ?? 8006) . '/api2/json';
    }

    /**
     * Features with defaults merged in (B1): stored JSON wins, missing keys
     * default to true so legacy rows keep every client-area feature enabled
     * (except the FEATURES_DEFAULT_OFF keys, which default to false). The
     * 'array' cast still handles writes (this accessor is read-only).
     */
    protected function features(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => array_merge(
                array_merge(
                    array_fill_keys(array_keys(self::FEATURES), true),
                    array_fill_keys(self::FEATURES_DEFAULT_OFF, false),
                ),
                array_intersect_key(json_decode($value ?? '', true) ?: [], self::FEATURES)
            ),
        );
    }

    /**
     * Client-area feature toggle from the `features` JSON column
     * (Wave B addition; the column ships with the admin milestone).
     * Unknown/missing keys fall back to $default so the client area keeps
     * working before the column exists or when a key was never saved.
     */
    public function feature(string $key, bool $default = true): bool
    {
        return filter_var($this->features[$key] ?? $default, FILTER_VALIDATE_BOOLEAN);
    }
}
