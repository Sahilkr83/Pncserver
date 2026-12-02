<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

/**
 * IP "series" (pools): numeric sorting and grouping of addresses by network.
 *
 * A pool is the network an address falls in at a configurable prefix length
 * (default /24 for IPv4, /64 for IPv6), written as CIDR, e.g. 103.21.4.0/24.
 */
final class IpPools
{
    public const DEFAULT_V4_PREFIX = 24;

    public const DEFAULT_V6_PREFIX = 64;

    /**
     * Prefix lengths from server settings (`pool_prefix_v4` / `pool_prefix_v6`),
     * clamped to sane values.
     *
     * @param  array<string, mixed>  $settings
     * @return array{0: int, 1: int} [v4 prefix, v6 prefix]
     */
    public static function prefixes(array $settings): array
    {
        $v4 = (int) ($settings['pool_prefix_v4'] ?? 0);
        $v6 = (int) ($settings['pool_prefix_v6'] ?? 0);

        return [
            $v4 >= 8 && $v4 <= 32 ? $v4 : self::DEFAULT_V4_PREFIX,
            $v6 >= 16 && $v6 <= 128 ? $v6 : self::DEFAULT_V6_PREFIX,
        ];
    }

    /**
     * String that sorts addresses numerically (IPv4 before IPv6, unparsable last).
     * 10.0.0.9 sorts before 10.0.0.10, which plain string sorting gets wrong.
     */
    public static function sortKey(string $address): string
    {
        $binary = @inet_pton(trim($address));
        if ($binary === false) {
            return '9' . $address;
        }

        return (strlen($binary) === 4 ? '4' : '6') . bin2hex($binary);
    }

    /**
     * The pool (network in CIDR form) an address belongs to, or null when the
     * address cannot be parsed.
     */
    public static function poolOf(string $address, int $v4Prefix = self::DEFAULT_V4_PREFIX, int $v6Prefix = self::DEFAULT_V6_PREFIX): ?string
    {
        $binary = @inet_pton(trim($address));
        if ($binary === false) {
            return null;
        }

        $prefix = min(strlen($binary) === 4 ? $v4Prefix : $v6Prefix, strlen($binary) * 8);

        return inet_ntop(self::mask($binary, $prefix)) . '/' . $prefix;
    }

    /**
     * Is $address inside the CIDR block $cidr? False for malformed input or
     * a mix of IPv4 and IPv6.
     */
    public static function contains(string $cidr, string $address): bool
    {
        if (!str_contains($cidr, '/')) {
            return false;
        }

        [$network, $prefix] = explode('/', $cidr, 2);
        $networkBin = @inet_pton(trim($network));
        $addressBin = @inet_pton(trim($address));

        if ($networkBin === false || $addressBin === false || strlen($networkBin) !== strlen($addressBin) || !ctype_digit($prefix)) {
            return false;
        }

        $prefix = min((int) $prefix, strlen($networkBin) * 8);

        return self::mask($addressBin, $prefix) === self::mask($networkBin, $prefix);
    }

    /**
     * True for a well-formed CIDR such as 103.21.4.0/24 or 2001:db8:1:2::/64.
     */
    public static function isCidr(string $value): bool
    {
        if (!str_contains($value, '/')) {
            return false;
        }

        [$network, $prefix] = explode('/', $value, 2);
        $binary = @inet_pton(trim($network));

        return $binary !== false && ctype_digit($prefix) && (int) $prefix <= strlen($binary) * 8;
    }

    /**
     * Group IP records (`address`, `mode`, …) into sorted pools.
     *
     * @param  list<array<string, mixed>>  $ips
     * @return list<array{pool: string, ips: list<array<string, mixed>>, total: int, dedicated: int, oversell: int}>
     */
    public static function group(array $ips, int $v4Prefix = self::DEFAULT_V4_PREFIX, int $v6Prefix = self::DEFAULT_V6_PREFIX): array
    {
        $groups = [];

        foreach ($ips as $ip) {
            $address = (string) ($ip['address'] ?? '');
            $pool = self::poolOf($address, $v4Prefix, $v6Prefix) ?? 'Other';

            $groups[$pool] ??= ['pool' => $pool, 'ips' => [], 'total' => 0, 'dedicated' => 0, 'oversell' => 0];
            $groups[$pool]['ips'][] = $ip;
            $groups[$pool]['total']++;
            ($ip['mode'] ?? 'oversell') === 'dedicated' ? $groups[$pool]['dedicated']++ : $groups[$pool]['oversell']++;
        }

        foreach ($groups as &$group) {
            usort($group['ips'], fn ($a, $b) => strcmp(self::sortKey((string) ($a['address'] ?? '')), self::sortKey((string) ($b['address'] ?? ''))));
        }
        unset($group);

        uksort($groups, fn ($a, $b) => strcmp(self::poolSortKey($a), self::poolSortKey($b)));

        return array_values($groups);
    }

    /**
     * Instances ordered by IP (numerically), then port.
     *
     * @param  list<array<string, mixed>>  $instances
     * @return list<array<string, mixed>>
     */
    public static function sortInstances(array $instances): array
    {
        usort($instances, function ($a, $b) {
            return strcmp(self::sortKey((string) ($a['ip'] ?? '')), self::sortKey((string) ($b['ip'] ?? '')))
                ?: ((int) ($a['port'] ?? 0) <=> (int) ($b['port'] ?? 0));
        });

        return $instances;
    }

    /**
     * Pools that exist on this control plane, as option list for a product
     * setting: CIDR => "CIDR — locations · N IPs".
     *
     * @return array<string, string>
     *
     * @throws ControlPlaneException when the control plane cannot be read
     */
    public static function poolOptions(ControlPlaneClient $client, int $v4Prefix, int $v6Prefix): array
    {
        $client = $client->withTimeout(5);
        $pools = [];

        foreach ($client->nodes()['nodes'] ?? [] as $node) {
            $nodeId = (string) ($node['id'] ?? '');
            if ($nodeId === '') {
                continue;
            }

            foreach ($client->node($nodeId)['ips'] ?? [] as $ip) {
                $pool = self::poolOf((string) ($ip['address'] ?? ''), $v4Prefix, $v6Prefix);
                if ($pool === null) {
                    continue;
                }

                $pools[$pool]['count'] = ($pools[$pool]['count'] ?? 0) + 1;
                if (($node['location'] ?? '') !== '') {
                    $pools[$pool]['locations'][(string) $node['location']] = true;
                }
            }
        }

        uksort($pools, fn ($a, $b) => strcmp(self::poolSortKey($a), self::poolSortKey($b)));

        $options = [];
        foreach ($pools as $pool => $info) {
            $locations = array_keys($info['locations'] ?? []);
            $options[$pool] = $pool
                . ($locations !== [] ? ' — ' . implode(', ', $locations) : '')
                . ' · ' . $info['count'] . ' IP' . ($info['count'] === 1 ? '' : 's');
        }

        return $options;
    }

    private static function poolSortKey(string $pool): string
    {
        // "Other" (unparsable addresses) goes last.
        return self::sortKey(explode('/', $pool, 2)[0]);
    }

    /**
     * Zero every bit of $binary after the first $prefix bits.
     */
    private static function mask(string $binary, int $prefix): string
    {
        $masked = '';
        $length = strlen($binary);

        for ($i = 0; $i < $length; $i++) {
            $bits = max(0, min(8, $prefix - 8 * $i));
            $byteMask = $bits === 0 ? 0 : (0xFF << (8 - $bits)) & 0xFF;
            $masked .= chr(ord($binary[$i]) & $byteMask);
        }

        return $masked;
    }
}
