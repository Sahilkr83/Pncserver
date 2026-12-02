<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;

/**
 * Automatic MAC addresses for IPs.
 *
 * The MAC belongs to the IP, not to the VM: once an IP has a MAC it keeps it when the VM is
 * reinstalled, deleted or the IP is moved, and a new VM that gets the IP is created with the
 * same MAC (net0 is built from it), so an IP ↔ MAC binding upstream stays valid.
 *
 * Format: <prefix> + the 4 bytes of the IPv4 address, e.g. 103.151.199.121 → 02:00:67:97:C7:79.
 * (IPv6 or a collision: 4 bytes of a hash of the address.) The first octet of the prefix is even
 * (unicast); 02 means "locally administered", which is what a made-up MAC should be.
 *
 * OVH failover IPs are skipped: their MAC is a virtual MAC issued by OVH.
 */
final class MacService
{
    public const DEFAULT_PREFIX = '02:00';

    public static function enabled(): bool
    {
        return (int) Setting::get('mac_auto_generate', 1) === 1;
    }

    public static function prefix(): string
    {
        $prefix = strtoupper(trim((string) Setting::get('mac_prefix', self::DEFAULT_PREFIX)));

        return self::validPrefix($prefix) ? $prefix : self::DEFAULT_PREFIX;
    }

    public static function validPrefix(string $prefix): bool
    {
        return (bool) preg_match('/^[0-9A-F]{2}:[0-9A-F]{2}$/i', $prefix) && hexdec(substr($prefix, 0, 2)) % 2 === 0;
    }

    /** False for IPs whose MAC is handled by OVH. */
    public static function appliesTo(IpAddress $ip): bool
    {
        if ($ip->ovh_managed) {
            return false;
        }

        try {
            return !($ip->pool?->node?->hasOvh() ?? false);
        } catch (\Throwable) {
            return true;
        }
    }

    public static function isTaken(string $mac, ?string $exceptAddress = null): bool
    {
        return IpAddress::query()
            ->where('mac', $mac)
            ->when($exceptAddress !== null, fn (Builder $q) => $q->where('address', '!=', $exceptAddress))
            ->exists();
    }

    public static function generate(string $address, int $salt = 0): string
    {
        if ($salt === 0 && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $bytes = pack('N', ip2long($address));
        } else {
            $bytes = substr(sha1($address . '|' . $salt, true), 0, 4);
        }

        return self::prefix() . ':' . implode(':', str_split(strtoupper(bin2hex($bytes)), 2));
    }

    /** A MAC for this address that no other address uses. */
    public static function uniqueFor(string $address, int $startSalt = 0, ?string $avoid = null): string
    {
        $mac = self::generate($address, $startSalt);

        for ($salt = $startSalt; $salt < $startSalt + 40; $salt++) {
            $mac = self::generate($address, $salt);

            if ($mac !== $avoid && !self::isTaken($mac, $address)) {
                return $mac;
            }
        }

        return $mac;
    }

    /**
     * Make sure the IP has a MAC. Never changes an existing one. Returns the MAC, or null when
     * auto-generation is off / not applicable.
     */
    public static function ensure(IpAddress $ip, bool $persist = true): ?string
    {
        if (!empty($ip->mac)) {
            return $ip->mac;
        }

        if (!self::enabled() || !self::appliesTo($ip)) {
            return null;
        }

        // The same address in another pool keeps the same MAC.
        $existing = IpAddress::query()
            ->where('address', $ip->address)
            ->when($ip->exists, fn (Builder $q) => $q->where('id', '!=', $ip->id))
            ->where('ovh_managed', false)
            ->whereNotNull('mac')
            ->where('mac', '!=', '')
            ->value('mac');

        $mac = $existing ?: self::uniqueFor($ip->address);

        if ($persist && $ip->exists) {
            $ip->update(['mac' => $mac]);
        } else {
            $ip->mac = $mac;
        }

        return $mac;
    }

    /** @param  iterable<IpAddress>  $ips */
    public static function ensureMany(iterable $ips): void
    {
        foreach ($ips as $ip) {
            try {
                self::ensure($ip);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** New MAC for an address that is not in use (the old one is dropped). */
    public static function regenerate(IpAddress $ip): string
    {
        $mac = self::uniqueFor($ip->address, 1, $ip->mac);
        $ip->update(['mac' => $mac]);

        return $mac;
    }

    /** Generate the missing MACs of every IP the query returns. Returns how many were filled. */
    public static function fillMissing(Builder $query): int
    {
        if (!self::enabled()) {
            return 0;
        }

        $filled = 0;

        $query->where(fn (Builder $q) => $q->whereNull('mac')->orWhere('mac', ''))
            ->with('pool.node')
            ->chunkById(200, function ($chunk) use (&$filled) {
                foreach ($chunk as $ip) {
                    try {
                        if (self::ensure($ip) !== null) {
                            $filled++;
                        }
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });

        return $filled;
    }
}
