<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class IpAddress extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    protected $table = 'ext_virtpanel_ip_addresses';

    protected $fillable = [
        'ip_pool_id',
        'address',
        'series',
        'gateway',
        'mac',
        'rdns',
        'ovh_managed',
        'assigned_server_id',
        'reserved',
        'note',
        'source',
        'nic_index',
        'is_extra',
        'detected_cluster_id',
        'detected_vmid',
        'detected_vm',
        'detected_mac',
        'detected_at',
    ];

    protected function casts(): array
    {
        return [
            'ip_pool_id' => 'integer',
            'assigned_server_id' => 'integer',
            'reserved' => 'boolean',
            'ovh_managed' => 'boolean',
            'nic_index' => 'integer',
            'is_extra' => 'boolean',
            'detected_cluster_id' => 'integer',
            'detected_vmid' => 'integer',
            'detected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Every new IP gets its MAC right away (unless auto-generation is off / OVH handles it).
        static::saving(function (IpAddress $ip) {
            if ($ip->address && ($ip->series === null || $ip->isDirty('address'))) {
                $ip->series = self::seriesFor($ip->address);
            }
        });

        // The IP health result is cached: any change to an IP makes it be worked out again.
        static::saved(fn () => \Paymenter\Extensions\Servers\VirtPanel\Services\IpHealthService::forget());
        static::deleted(fn () => \Paymenter\Extensions\Servers\VirtPanel\Services\IpHealthService::forget());

        static::creating(function (IpAddress $ip) {
            try {
                $ip->mac = self::normalizeMac($ip->mac);
                \Paymenter\Extensions\Servers\VirtPanel\Services\MacService::ensure($ip, false);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * The "series" of an address: its IPv4 /24 (103.151.199.121 → 103.151.199.0/24) or IPv6 /64.
     */
    public static function seriesFor(string $address): ?string
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return long2ip(ip2long($address) & 0xFFFFFF00) . '/24';
        }

        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return inet_ntop(substr(inet_pton($address), 0, 8) . str_repeat("\0", 8)) . '/64';
        }

        return null;
    }

    /** Fill the series of rows that bypassed the model (bulk inserts). Cheap when nothing is missing. */
    public static function fillMissingSeries(): void
    {
        static::query()->whereNull('series')->chunkById(500, function ($chunk) {
            foreach ($chunk as $ip) {
                $ip->updateQuietly(['series' => self::seriesFor($ip->address)]);
            }
        });
    }

    public function pool(): BelongsTo
    {
        return $this->belongsTo(IpPool::class, 'ip_pool_id');
    }

    /** The cluster whose VM this IP was found on ("Detect from clusters"). */
    public function detectedCluster(): BelongsTo
    {
        return $this->belongsTo(Cluster::class, 'detected_cluster_id');
    }

    /** True when the VM uses a different MAC for this IP than the one stored here. */
    public function macDiffers(): bool
    {
        return !empty($this->detected_mac) && !empty($this->mac) && strcasecmp($this->detected_mac, $this->mac) !== 0;
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'assigned_server_id');
    }

    public function rotationRequests(): HasMany
    {
        return $this->hasMany(IpRotationRequest::class);
    }

    public function isIpv4(): bool
    {
        return filter_var($this->address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    public function isIpv6(): bool
    {
        return filter_var($this->address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    /**
     * CIDR suffix for this address: /32 or /128 as a host route, otherwise the
     * pool prefix (matching the prefix ProvisioningService configures).
     */
    public function cidr(bool $hostRoute = false): string
    {
        if ($hostRoute) {
            return $this->address . ($this->isIpv4() ? '/32' : '/128');
        }

        if ($this->isIpv6()) {
            return $this->address . '/' . ($this->pool?->netmask ? $this->pool->prefix() : 64);
        }

        return $this->address . '/' . ($this->pool?->prefix() ?? 24);
    }

    /**
     * Validation rule for MAC addresses (colon or dash separated, uppercase optional).
     */
    public static function macRule(): array
    {
        return ['nullable', 'regex:/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/'];
    }

    /**
     * Normalize a MAC address to uppercase colon-separated form.
     */
    public static function normalizeMac(?string $mac): ?string
    {
        if ($mac === null || trim($mac) === '') {
            return null;
        }

        return strtoupper(str_replace('-', ':', trim($mac)));
    }
}
