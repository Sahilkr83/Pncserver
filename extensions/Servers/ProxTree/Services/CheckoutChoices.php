<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

/**
 * Which free IPs a plan may sell: the single source for the checkout pickers and for
 * provisioning, so what the customer is offered and what is reserved always agree.
 */
final class CheckoutChoices
{
    /**
     * Free (or still with capacity) IPs on online nodes that fit a plan's location,
     * IP type and IP pool.
     *
     * @param  string  $mode  any | dedicated | oversell
     * @return list<array{address: string, location: string, label: string, node: string, mode: string, node_id: string, node_name: string, node_status: string}>
     *
     * @throws ControlPlaneException
     */
    public static function eligible(ControlPlaneClient $client, ?int $serverId, string $location = '', string $mode = 'any', string $pool = ''): array
    {
        $out = [];

        foreach (RotationReassign::candidates($client, null, $serverId) as $candidate) {
            if (!in_array($candidate['node_status'], ['', 'online'], true)) {
                continue;
            }
            if ($location !== '' && $candidate['location'] !== $location) {
                continue;
            }
            if ($mode !== 'any' && $candidate['mode'] !== $mode) {
                continue;
            }
            if ($pool !== '' && !IpPools::contains($pool, $candidate['address'])) {
                continue;
            }

            $out[] = $candidate;
        }

        return $out;
    }

    /**
     * Does the control plane honour the ip_pool filter? Asks for a pool that cannot hold a real
     * IP (TEST-NET-1): "no capacity" = filter works, "capacity" or an error = it does not.
     * Cached 10 min when supported, 2 min otherwise.
     */
    public static function honoursIpPool(ControlPlaneClient $client, string $cacheKeyPart): bool
    {
        $key = 'proxtree_ippool_support_' . md5($cacheKeyPart);
        $cached = SafeCache::get($key);

        if ($cached === 'yes' || $cached === 'no') {
            return $cached === 'yes';
        }

        try {
            $answer = $client->withTimeout(6)->availability(null, 1, null, 1, null, '192.0.2.1/32');
            $supported = ($answer['available'] ?? true) === false;
        } catch (\Throwable) {
            $supported = false;
        }

        SafeCache::put($key, $supported ? 'yes' : 'no', now()->addSeconds($supported ? 600 : 120));

        return $supported;
    }

    /**
     * Nodes that can be chosen WITHOUT the ip_pool filter: the node's location is then the
     * selector, so a node only qualifies when it is the only node with free IPs in its location.
     *
     * @param  list<array<string, string>>  $eligible  result of eligible()
     * @return array<string, string> node id => location
     */
    public static function nodesByUniqueLocation(array $eligible): array
    {
        $nodesAt = [];
        foreach ($eligible as $candidate) {
            if (($candidate['location'] ?? '') === '') {
                continue;
            }
            $nodesAt[$candidate['location']][$candidate['node_id']] = true;
        }

        $out = [];
        foreach ($nodesAt as $location => $nodes) {
            if (count($nodes) === 1) {
                $out[(string) array_key_first($nodes)] = (string) $location;
            }
        }

        return $out;
    }
}
