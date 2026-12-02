<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class IpPool extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    protected $table = 'ext_virtpanel_ip_pools';

    protected $fillable = [
        'cluster_id',
        'node_id',
        'name',
        'bridge',
        'vlan',
        'mtu',
        'gateway',
        'netmask',
        'dns',
        'firewall',
        'enabled',
    ];

    protected function casts(): array
    {
        return [
            'node_id' => 'integer',
            'vlan' => 'integer',
            'mtu' => 'integer',
            'firewall' => 'boolean',
            'enabled' => 'boolean',
        ];
    }

    public function cluster(): BelongsTo
    {
        return $this->belongsTo(Cluster::class);
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(IpAddress::class, 'ip_pool_id');
    }

    public function freeAddressesCount(): int
    {
        return $this->addresses()
            ->whereNull('assigned_server_id')
            ->where('reserved', false)
            ->count();
    }

    /**
     * Network prefix length derived from the pool netmask.
     *
     * Accepts a plain prefix ("24") or a dotted IPv4 netmask ("255.255.255.0").
     */
    public function prefix(): int
    {
        $netmask = trim((string) $this->netmask);

        if ($netmask === '') {
            return 24;
        }

        if (is_numeric($netmask)) {
            return (int) $netmask;
        }

        if (filter_var($netmask, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return substr_count(decbin(ip2long($netmask)), '1');
        }

        return 24;
    }

    /**
     * DNS servers as a clean list (pool stores them comma/space separated).
     */
    public function dnsServers(): array
    {
        return array_values(array_filter(preg_split('/[\s,]+/', (string) $this->dns) ?: []));
    }

    /**
     * The pool's subnet in CIDR notation, e.g. "203.0.113.0/24" or "2001:db8::/64".
     * Derived from the gateway + prefix; falls back to the first existing address.
     */
    public function subnet(): ?string
    {
        $prefix = $this->prefix();

        if ($this->gateway && filter_var($this->gateway, FILTER_VALIDATE_IP)) {
            $base = $this->gateway;
        } else {
            $base = $this->addresses()->whereNotNull('address')->value('address');
            if (!$base || !filter_var($base, FILTER_VALIDATE_IP)) {
                return null;
            }
        }

        if (filter_var($base, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($base);
            $mask = -1 << (32 - $prefix);

            return long2ip($long & $mask) . '/' . $prefix;
        }

        // IPv6: use the textual network address
        $packed = inet_pton($base);
        if ($packed === false || strlen($packed) !== 16) {
            return null;
        }

        $bytes = str_split($packed);
        $fullBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;

        for ($i = $fullBytes; $i < 16; $i++) {
            $bytes[$i] = "\0";
        }

        if ($remainingBits > 0 && $fullBytes < 16) {
            $bytes[$fullBytes] = chr(ord($bytes[$fullBytes]) & (0xFF << (8 - $remainingBits)));
        }

        return inet_ntop(implode('', $bytes)) . '/' . $prefix;
    }

    /**
     * Whether the given IP belongs to this pool's subnet.
     */
    public function contains(string $ip): bool
    {
        $subnet = $this->subnet();
        if (!$subnet) {
            // Without a subnet we cannot validate — allow (pool may be empty / gateway-less)
            return true;
        }

        [$base, $prefix] = explode('/', $subnet);
        $prefix = (int) $prefix;

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && filter_var($base, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ipLong = ip2long($ip);
            $baseLong = ip2long($base);
            $mask = -1 << (32 - $prefix);

            return ($ipLong & $mask) === ($baseLong & $mask);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && filter_var($base, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $ipPacked = inet_pton($ip);
            $basePacked = inet_pton($base);

            if ($ipPacked === false || $basePacked === false) {
                return false;
            }

            $fullBytes = intdiv($prefix, 8);
            $remainingBits = $prefix % 8;

            if (substr($ipPacked, 0, $fullBytes) !== substr($basePacked, 0, $fullBytes)) {
                return false;
            }

            if ($remainingBits > 0 && $fullBytes < 16) {
                $mask = 0xFF << (8 - $remainingBits);

                return (ord($ipPacked[$fullBytes]) & $mask) === (ord($basePacked[$fullBytes]) & $mask);
            }

            return true;
        }

        return false;
    }
}
