<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;

/**
 * IP Storage: a place for IPs that are not (yet) in a pool.
 */
class IpStorageService
{
    public const MAX_ADDRESSES = 4096;

    /**
     * Turn the text the admin typed into a list of addresses. One entry per line (or comma separated):
     *   203.0.113.10                      a single IP
     *   203.0.113.10 - 203.0.113.50       a range (IPv4)
     *   203.0.113.0/28                    a network (IPv4, without network / broadcast address)
     *   2001:db8::10                      a single IPv6
     *
     * @return array{addresses: array<int, string>, errors: array<int, string>}
     */
    public function parse(string $text): array
    {
        $addresses = [];
        $errors = [];

        foreach (preg_split('/[\r\n,;]+/', $text) as $token) {
            $token = trim($token);

            if ($token === '') {
                continue;
            }

            try {
                if (preg_match('/^(\S+)\s*-\s*(\S+)$/', $token, $m)) {
                    array_push($addresses, ...$this->range($m[1], $m[2]));
                } elseif (str_contains($token, '/')) {
                    array_push($addresses, ...$this->cidr($token));
                } elseif (filter_var($token, FILTER_VALIDATE_IP)) {
                    $addresses[] = $this->normalize($token);
                } else {
                    $errors[] = '"' . $token . '" is not an IP address.';
                }
            } catch (\InvalidArgumentException $e) {
                $errors[] = $e->getMessage();
            }

            if (count($addresses) > self::MAX_ADDRESSES) {
                $errors[] = 'Too many addresses — add at most ' . self::MAX_ADDRESSES . ' at a time.';
                break;
            }
        }

        return ['addresses' => array_values(array_unique($addresses)), 'errors' => $errors];
    }

    /**
     * Store addresses (optionally straight into a pool). Existing addresses are skipped.
     * Every new IP gets its MAC from the model hook.
     *
     * @param  array<int, string>  $addresses
     * @return array{created: int, existing: int, outside: array<int, string>}
     */
    public function add(array $addresses, ?IpPool $pool, ?string $gateway = null, ?string $note = null, bool $reserved = false): array
    {
        $outside = [];

        if ($pool) {
            $outside = array_values(array_filter($addresses, fn (string $a) => !$pool->contains($a)));

            if ($outside !== []) {
                return ['created' => 0, 'existing' => 0, 'outside' => $outside];
            }
        }

        $existing = [];
        foreach (array_chunk($addresses, 500) as $chunk) {
            array_push($existing, ...IpAddress::whereIn('address', $chunk)->pluck('address')->all());
        }

        $new = array_values(array_diff($addresses, $existing));

        DB::transaction(function () use ($new, $pool, $gateway, $note, $reserved) {
            foreach ($new as $address) {
                IpAddress::create([
                    'ip_pool_id' => $pool?->id,
                    'address' => $address,
                    'gateway' => $gateway ?: null,
                    'reserved' => $reserved,
                    'note' => $note ?: null,
                    'source' => 'manual',
                ]);
            }
        });

        return ['created' => count($new), 'existing' => count($existing), 'outside' => []];
    }

    /**
     * Put IPs into a pool (free or in use by a VM; an IP in use stays with its VM). IPs outside the pool subnet or already in the pool are skipped.
     *
     * @param  Collection<int, IpAddress>  $ips
     * @return array{moved: int, skipped: array<int, string>}
     */
    public function moveToPool(Collection $ips, IpPool $pool): array
    {
        $moved = 0;
        $skipped = [];

        $ovh = false;
        try {
            $ovh = (bool) $pool->node?->hasOvh();
        } catch (\Throwable) {
        }

        foreach ($ips as $ip) {
            if ((int) $ip->ip_pool_id === (int) $pool->id) {
                continue;
            }

            if (!$pool->contains($ip->address)) {
                $skipped[] = $ip->address . ' (outside ' . ($pool->subnet() ?? 'the pool subnet') . ')';

                continue;
            }

            if (IpAddress::where('ip_pool_id', $pool->id)->where('address', $ip->address)->exists()) {
                $skipped[] = $ip->address . ' (already in that pool)';

                continue;
            }

            $update = ['ip_pool_id' => $pool->id];

            // An OVH pool gets its MAC (a virtual MAC) from OVH when the IP is used.
            if ($ovh && !$ip->ovh_managed && $ip->assigned_server_id === null) {
                $update['mac'] = null;
            }

            $ip->update($update);
            $moved++;
        }

        return ['moved' => $moved, 'skipped' => $skipped];
    }

    /**
     * Take free IPs out of their pool (they stay in storage). Returns how many were moved.
     *
     * @param  Collection<int, IpAddress>  $ips
     */
    public function removeFromPool(Collection $ips): int
    {
        $count = 0;

        foreach ($ips as $ip) {
            if ($ip->ip_pool_id === null || $ip->assigned_server_id !== null) {
                continue;
            }

            $ip->update(['ip_pool_id' => null]);
            $count++;
        }

        return $count;
    }

    /**
     * Detach an IP from the VM that uses it (if any), so it can be deleted safely.
     * Free IPs are left alone. Never throws: the VM's ips snapshot is refreshed best-effort.
     */
    public function detachFromServer(IpAddress $ip): void
    {
        if ($ip->assigned_server_id === null) {
            return;
        }

        $server = $ip->server;

        if ($server) {
            try {
                $server->unassignAddress($ip);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // unassignAddress may have failed or bailed out: make sure nothing points at the VM any more.
        if ($ip->fresh()?->assigned_server_id !== null) {
            $ip->update(['assigned_server_id' => null, 'nic_index' => null, 'is_extra' => false]);

            try {
                $server?->syncIpsSnapshot();
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** @return array<int, string> */
    private function range(string $start, string $end): array
    {
        if (!filter_var($start, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !filter_var($end, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new \InvalidArgumentException('"' . $start . ' - ' . $end . '": ranges work with IPv4 addresses only.');
        }

        $from = ip2long($start);
        $to = ip2long($end);

        if ($from > $to) {
            throw new \InvalidArgumentException('"' . $start . ' - ' . $end . '": the first address is after the last one.');
        }

        if ($to - $from + 1 > self::MAX_ADDRESSES) {
            throw new \InvalidArgumentException('"' . $start . ' - ' . $end . '": more than ' . self::MAX_ADDRESSES . ' addresses.');
        }

        return array_map(fn (int $n) => long2ip($n), range($from, $to));
    }

    /** @return array<int, string> */
    private function cidr(string $cidr): array
    {
        [$base, $prefix] = array_pad(explode('/', $cidr, 2), 2, '');

        if (!filter_var($base, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !ctype_digit($prefix) || (int) $prefix > 32) {
            throw new \InvalidArgumentException('"' . $cidr . '": use an IPv4 network like 203.0.113.0/28.');
        }

        $prefix = (int) $prefix;
        $size = 2 ** (32 - $prefix);

        if ($size > self::MAX_ADDRESSES) {
            throw new \InvalidArgumentException('"' . $cidr . '": more than ' . self::MAX_ADDRESSES . ' addresses.');
        }

        $network = ip2long($base) & (-1 << (32 - $prefix));
        $first = $prefix >= 31 ? $network : $network + 1;
        $last = $prefix >= 31 ? $network + $size - 1 : $network + $size - 2;

        return array_map(fn (int $n) => long2ip($n), range($first, $last));
    }

    private function normalize(string $ip): string
    {
        // IPv6: compact, lower case, so the same address is never stored twice
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? inet_ntop(inet_pton($ip)) : $ip;
    }
}
