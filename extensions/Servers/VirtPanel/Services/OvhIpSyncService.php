<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Paymenter\Extensions\Servers\VirtPanel\Exceptions\OvhApiException;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;

/**
 * Admin "Sync from OVH": pull the failover IPs and vMAC associations of a
 * node's OVH dedicated server and import the ones missing locally.
 *
 * Hard rules: existing local rows are NEVER modified or deleted — only
 * missing IPs are inserted, and only when the node has exactly one node-bound
 * pool to receive them.
 */
class OvhIpSyncService
{
    /**
     * Largest block that gets expanded into individual addresses (a /24).
     * Bigger blocks are reported as skipped instead of flooding the pool.
     */
    private const MAX_BLOCK_HOSTS = 256;

    /**
     * Sync the remote failover-IP inventory of the node's OVH server.
     *
     * @return array{
     *     remote: array<string, string|null>,
     *     already_local: int,
     *     missing: int,
     *     imported: int,
     *     pool: string|null,
     *     skipped_main: string|null,
     *     skipped_oversized: int,
     *     skipped_ipv6: int,
     * }
     *
     * @throws OvhApiException
     */
    public function sync(Node $node): array
    {
        $account = $node->ovhAccount;

        if (!$node->hasOvh() || !$account) {
            throw new OvhApiException('Node "' . $node->name . '" has no OVH account and service name bound');
        }

        if (!$account->active) {
            throw new OvhApiException('OVH account "' . $account->name . '" is not active');
        }

        $api = $account->api();
        $serviceName = $node->ovh_service_name;

        // Remote inventory: routed blocks + the server's own main IP (excluded —
        // it must never become a VM pool address) + the vMAC map.
        $server = $api->get('/dedicated/server/' . rawurlencode($serviceName)) ?? [];
        $mainIp = !empty($server['ip']) ? (string) $server['ip'] : null;
        $blocks = $api->get('/dedicated/server/' . rawurlencode($serviceName) . '/ips') ?? [];
        $macs = $this->macsByIp($api, $serviceName);

        $remote = [];
        $skippedOversized = 0;
        $skippedIpv6 = 0;

        foreach ($blocks as $block) {
            try {
                $ips = $this->expandBlock((string) $block);
            } catch (OvhApiException) {
                if (str_contains((string) $block, ':')) {
                    $skippedIpv6++;
                } else {
                    $skippedOversized++;
                }

                continue;
            }

            foreach ($ips as $ip) {
                if ($ip === $mainIp) {
                    continue;
                }

                $remote[$ip] = $macs[$ip] ?? null;
            }
        }

        // Local inventory: every address in any pool of this node's cluster.
        $local = IpAddress::whereHas('pool', fn ($query) => $query->where('cluster_id', $node->cluster_id))
            ->pluck('address')
            ->flip();

        $missing = array_diff(array_keys($remote), $local->keys()->all());

        $report = [
            'remote' => $remote,
            'already_local' => count($remote) - count($missing),
            'missing' => count($missing),
            'imported' => 0,
            'pool' => null,
            'skipped_main' => $mainIp,
            'skipped_oversized' => $skippedOversized,
            'skipped_ipv6' => $skippedIpv6,
        ];

        if ($missing === []) {
            return $report;
        }

        // Import target: exactly one node-bound pool — ambiguity means a human
        // must decide where bought/assigned IPs belong.
        $pools = IpPool::where('node_id', $node->id)->get();

        if ($pools->count() !== 1) {
            return $report;
        }

        $pool = $pools->first();
        $now = now();
        $rows = [];

        foreach ($missing as $ip) {
            $rows[] = [
                'ip_pool_id' => $pool->id,
                'address' => $ip,
                'mac' => $remote[$ip],
                'ovh_managed' => true,
                'reserved' => false,
                'note' => 'Imported by OVH sync',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        IpAddress::insert($rows);

        $report['imported'] = count($rows);
        $report['pool'] = $pool->name;

        return $report;
    }

    /**
     * vMAC associations of the server flipped to ip => mac.
     *
     * @return array<string, string>
     *
     * @throws OvhApiException
     */
    private function macsByIp(OvhApiClient $api, string $serviceName): array
    {
        $base = '/dedicated/server/' . rawurlencode($serviceName) . '/virtualMac';
        $map = [];

        foreach ($api->get($base) ?? [] as $mac) {
            foreach ($api->get($base . '/' . rawurlencode((string) $mac) . '/virtualAddress') ?? [] as $ip) {
                $map[(string) $ip] = (string) $mac;
            }
        }

        return $map;
    }

    /**
     * Expand an ipBlock ("51.89.12.40/29", "51.89.12.34/32", bare IP) into
     * usable host addresses. Network/broadcast are excluded for blocks larger
     * than /31. IPv6 and oversized blocks are refused (caller skips them).
     *
     * @return array<int, string>
     *
     * @throws OvhApiException
     */
    private function expandBlock(string $block): array
    {
        if (str_contains($block, ':')) {
            throw new OvhApiException('IPv6 blocks are not imported by the OVH sync');
        }

        [$base, $prefix] = array_pad(explode('/', $block, 2), 2, 32);

        if (!filter_var($base, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !is_numeric($prefix)) {
            throw new OvhApiException('Unparseable IP block: ' . $block);
        }

        $prefix = (int) $prefix;

        if ($prefix < 8 || $prefix > 32) {
            throw new OvhApiException('Unparseable IP block: ' . $block);
        }

        $size = 1 << (32 - $prefix);

        if ($size > self::MAX_BLOCK_HOSTS) {
            throw new OvhApiException('IP block too large to import: ' . $block);
        }

        if ($prefix === 32) {
            return [$base];
        }

        if ($prefix === 31) {
            // Point-to-point /31: both addresses are usable hosts
            $network = ip2long($base) & ~1;

            return [long2ip($network), long2ip($network + 1)];
        }

        $network = ip2long($base) & (-1 << (32 - $prefix));

        $ips = [];
        for ($long = $network + 1; $long < $network + $size - 1; $long++) {
            $ips[] = long2ip($long);
        }

        return $ips;
    }
}
