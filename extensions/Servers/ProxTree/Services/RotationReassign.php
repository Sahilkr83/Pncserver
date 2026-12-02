<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use App\Models\Service;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Admin-chosen rotation target: resolve a pending rotation request by moving
 * the proxy to ANY free IP on ANY node (not just a fresh IP on the same node).
 *
 * The control plane's own "accept" only picks a replacement on the same node
 * and there is no move-IP endpoint, so this works with the existing API:
 *   1. create a replacement instance pinned to the chosen address
 *      (ip_pool = <address>/32 or /128, ip_count 1, same protocols / expiry / limits),
 *   2. verify the control plane really bound that address,
 *   3. swap it into the service (new ip:port + new credentials),
 *   4. delete the old instance and close the rotation request.
 * It needs a control plane that honours the `ip_pool` filter (the same
 * requirement as plan-level IP pools). If it does not, the replacement is
 * rolled back and nothing changes for the customer.
 */
final class RotationReassign
{
    private const DEAD = ['deleted', 'terminated', 'failed', 'removed'];

    /**
     * Free (or still has capacity) IPs across every node, for the picker.
     *
     * @return list<array{address: string, location: string, label: string, node: string, mode: string, node_id: string, node_name: string, node_status: string}>
     *
     * @throws ControlPlaneException
     */
    public static function candidates(ControlPlaneClient $client, ?string $excludeAddress = null, ?int $serverId = null, ?array &$nodeOf = null): array
    {
        $client = $client->withTimeout(8);
        $exclude = $excludeAddress !== null ? self::norm($excludeAddress) : null;

        $live = [];
        $remoteList = null;
        try {
            $response = $client->allProxies();
            $remoteList = $response['instances'] ?? null;
            ProxTreeProvisioner::healStoredIps($response['instances'] ?? []);
            foreach ($response['instances'] ?? [] as $instance) {
                if (in_array(strtolower((string) ($instance['status'] ?? '')), self::DEAD, true) || !ControlPlaneClient::occupiesIp((array) $instance)) {
                    continue;
                }
                $address = self::norm((string) ($instance['ip'] ?? ''));
                if ($address !== '') {
                    $live[$address] = ($live[$address] ?? 0) + 1;
                }
            }
        } catch (Throwable) {
            // usage unknown: fall back to the counters on the IP records only
        }

        // Proxies sold in Paymenter count as used even when the control plane's list is cut off or
        // does not report usage per IP (same rule as the admin dashboard's "free IPs").
        $sold = [];
        try {
            $sold = ProxTreeProvisioner::soldCountsByIp($remoteList);
        } catch (Throwable $e) {
            report($e);
        }

        $aliases = NodeNames::all($serverId);

        $out = [];
        foreach ($client->nodes()['nodes'] ?? [] as $node) {
            $nodeId = (string) ($node['id'] ?? '');
            if ($nodeId === '') {
                continue;
            }

            try {
                $ips = $client->node($nodeId)['ips'] ?? [];
            } catch (ControlPlaneException) {
                continue;
            }

            $nodeName = trim((string) ($aliases[$nodeId] ?? '')) !== '' ? (string) $aliases[$nodeId] : (string) ($node['name'] ?? $nodeId);
            $nodeLabel = trim($nodeName . (($node['location'] ?? '') !== '' ? ' · ' . $node['location'] : ''));
            $nodeStatus = strtolower((string) ($node['status'] ?? ''));

            foreach ($ips as $ip) {
                $address = self::norm((string) ($ip['address'] ?? ''));
                if ($address !== '' && $nodeOf !== null) {
                    $nodeOf[$address] = $nodeId; // every IP, taken or not: tells which node a proxy sits on
                }
                if ($address === '' || $address === $exclude) {
                    continue;
                }

                $used = null;
                foreach (['active_instances', 'instance_count', 'instances_count', 'used_slots', 'in_use'] as $field) {
                    if (isset($ip[$field]) && is_numeric($ip[$field])) {
                        $used = (int) $ip[$field];
                        break;
                    }
                    if (isset($ip[$field]) && is_bool($ip[$field])) {
                        $used = $ip[$field] ? 1 : 0;
                        break;
                    }
                }
                // live proxies decide when the proxy list is available: the IP counter can be stale
                $used = $live !== [] ? ($live[$address] ?? 0) : ($used ?? 0);
                $used = max($used, (int) ($sold[$address] ?? 0));

                $mode = ($ip['mode'] ?? 'oversell') === 'dedicated' ? 'dedicated' : 'oversell';
                $max = $mode === 'dedicated' ? 1 : (int) ($ip['max_instances'] ?? 0);

                if ($used > 0 && ($mode === 'dedicated' || ($max > 0 && $used >= $max))) {
                    continue; // taken / full
                }

                $out[] = [
                    'address' => $address,
                    'location' => trim((string) ($node['location'] ?? '')),
                    'node_id' => $nodeId,
                    'node_name' => $nodeName,
                    'node_status' => $nodeStatus,
                    'node' => $nodeLabel,
                    'mode' => $mode,
                    'free' => $used === 0,
                    'label' => $address . ' — ' . $nodeLabel . ' · ' . $mode
                        . ($used > 0 ? ' (' . $used . ($max > 0 ? '/' . $max : '') . ' used)' : ' · free')
                        . ($nodeStatus !== '' && $nodeStatus !== 'online' ? ' · node ' . $nodeStatus : ''),
                ];
            }
        }

        usort($out, fn ($a, $b) => strcmp($a['node'], $b['node']) ?: strcmp(IpPools::sortKey($a['address']), IpPools::sortKey($b['address'])));

        return $out;
    }

    /** @var array<int, array{at: int, rows: array, node_of: array<string, string>, reserved: list<string>}> */
    private static array $pickMemo = [];

    /**
     * A clean replacement IP for a rotation: free, on the SAME node as the proxy, not the IP it
     * leaves, and not an IP some proxy was rotated away from within the last $days days.
     * Null when there is none (or the node of the proxy cannot be told) — the caller then falls
     * back to the control plane's own accept.
     *
     * Candidates are cached for 20 s and picked IPs are reserved, so a bulk accept hands out
     * a different IP to every request.
     *
     * @param  array<string, mixed>  $rotation  row from GET /v1/rotations (needs proxy_instance_id)
     */
    public static function pickClean(ControlPlaneClient $client, array $rotation, ?int $serverId, int $days): ?string
    {
        $instanceId = (string) ($rotation['proxy_instance_id'] ?? '');
        $serviceId = $instanceId !== '' ? ProxTreeProvisioner::serviceIdForInstance($instanceId) : null;
        $service = $serviceId ? Service::with('product', 'properties')->find($serviceId) : null;

        $from = self::norm((string) ($rotation['instance_ip'] ?? ''));
        if ($from === '' && $service) {
            $stored = collect(ProxTreeProvisioner::instances($service))->firstWhere('id', $instanceId);
            $from = self::norm((string) ($stored['ip'] ?? ''));
        }
        if ($from === '') {
            return null;
        }

        $key = (int) $serverId;
        $memo = self::$pickMemo[$key] ?? null;
        if (!$memo || time() - $memo['at'] > 20) {
            $nodeOf = [];
            $rows = self::candidates($client, null, $serverId, $nodeOf);
            $memo = self::$pickMemo[$key] = ['at' => time(), 'rows' => $rows, 'node_of' => $nodeOf, 'reserved' => []];
        }

        $node = $memo['node_of'][$from] ?? null;
        if ($node === null) {
            return null;
        }

        $mode = $service ? ProxTreeProvisioner::planConfig($service->product)['ip_mode'] : 'any';
        $released = ReleasedIps::recent($serverId, $days);

        $pool = array_values(array_filter($memo['rows'], fn ($c) => $c['node_id'] === $node
            && $c['address'] !== $from
            && !isset($released[$c['address']])
            && !in_array($c['address'], $memo['reserved'], true)
            && in_array($c['node_status'], ['', 'online'], true)
            && ($mode === 'any' || $c['mode'] === $mode)));

        $free = array_values(array_filter($pool, fn ($c) => !empty($c['free'])));
        $pool = $free !== [] ? $free : $pool;
        if ($pool === []) {
            return null;
        }

        $address = $pool[array_rand($pool)]['address'];
        self::$pickMemo[$key]['reserved'][] = $address;

        return $address;
    }

    /**
     * Move the proxy behind a pending rotation to $address and close the request.
     *
     * @param  array<string, mixed>  $rotation  row from GET /v1/rotations
     * @return array{ip: string, port: mixed, old_removed: bool}
     *
     * @throws Exception with an admin-readable message; nothing is changed on failure
     */
    public static function run(ControlPlaneClient $client, array $rotation, string $address): array
    {
        $rotationId = (string) ($rotation['id'] ?? '');
        $oldId = (string) ($rotation['proxy_instance_id'] ?? '');
        if ($rotationId === '' || $oldId === '') {
            throw new Exception('Rotation request is incomplete.');
        }

        $binary = @inet_pton(trim($address));
        if ($binary === false) {
            throw new Exception('Invalid IP address.');
        }
        $address = (string) inet_ntop($binary);

        $serviceId = ProxTreeProvisioner::serviceIdForInstance($oldId);
        $service = $serviceId ? Service::with('product.server', 'properties', 'user')->find($serviceId) : null;
        if (!$service) {
            throw new Exception('The Paymenter service for this proxy could not be found.');
        }

        $old = collect(ProxTreeProvisioner::instances($service))->firstWhere('id', $oldId);
        if (!$old) {
            throw new Exception('The proxy is no longer stored on service #' . $service->id . '.');
        }

        $plan = ProxTreeProvisioner::planConfig($service->product);

        $payload = [
            'ip_count' => 1,
            'protocols' => !empty($old['protocols']) ? array_values($old['protocols']) : $plan['protocols'],
            'external_ref' => ProxTreeProvisioner::externalRef($service),
            'ip_pool' => $address . '/' . (strlen($binary) === 4 ? 32 : 128),
        ];
        if ($plan['ip_mode'] !== 'any') {
            $payload['ip_mode'] = $plan['ip_mode'];
        }

        $expires = $old['expires_at'] ?? ProxTreeProvisioner::cpExpiry($service)?->toIso8601String();
        if ($expires) {
            $payload['expires_at'] = (string) $expires;
        } else {
            $payload['duration_seconds'] = 30 * 24 * 3600;
        }

        $maxConns = (int) ($old['max_conns'] ?? $plan['max_conns']);
        $rate = (int) ($old['new_conn_rate'] ?? $plan['new_conn_rate']);
        if ($maxConns > 0 || $rate > 0) {
            $payload['limits'] = array_filter([
                'max_conns' => $maxConns ?: null,
                'new_conn_rate' => $rate ?: null,
            ], fn ($value) => $value !== null);
        }

        $response = ProxTreeProvisioner::createWithHints($client, $payload, 'rotation-' . $rotationId . '-assign-' . Str::random(12), ProxTreeProvisioner::credentialHints($service->product?->server));
        $created = array_values($response['instances'] ?? []);

        $new = $created[0] ?? null;
        $bound = $new ? self::norm((string) ($new['ip'] ?? '')) : '';

        if (count($created) !== 1 || $bound !== $address || empty($new['id'])) {
            foreach ($created as $instance) {
                try {
                    if (!empty($instance['id'])) {
                        $client->deleteProxy($instance['id']);
                    }
                } catch (ControlPlaneException $e) {
                    SafeLog::warning('ProxTree: could not roll back instance ' . ($instance['id'] ?? '?') . ': ' . $e->getMessage());
                }
            }

            throw new Exception(
                'The control plane did not bind ' . $address . ' (got ' . ($bound !== '' ? $bound : 'nothing') . '). '
                . 'It probably ignores the ip_pool filter or the IP has no free slot. Nothing was changed.'
            );
        }

        if (empty($new['username']) || empty($new['password'])) {
            $credentials = ProxTreeProvisioner::resetWithHints($client, $new['id'], $service->product?->server);
            $new['username'] = $credentials['username'] ?? '';
            $new['password'] = $credentials['password'] ?? '';
        }

        // From here the customer is on the new IP.
        ProxTreeProvisioner::replaceInstance($service, $oldId, $new);

        $oldRemoved = true;
        try {
            $client->deleteProxy($oldId);
        } catch (ControlPlaneException $e) {
            if (!$e->isNotFound()) {
                $oldRemoved = false;
                SafeLog::warning('ProxTree: old instance ' . $oldId . ' could not be deleted after reassignment: ' . $e->getMessage());
            }
        }

        // Close the request without a second rotation and without the generic
        // "not completed" customer mail (MonitorJob sends it once per rotation).
        try {
            Cache::add('proxtree_rot_final_' . $rotationId, 1, now()->addDays(60));
            Cache::add('proxtree_rot_pending_' . $rotationId, 1, now()->addDays(60));
            $client->resolveRotation($rotationId, 'ignore');
        } catch (Throwable $e) {
            // The old instance is gone, so the request may already be closed or 404.
        }

        if ($service->user) {
            Notifier::user(
                $service->user,
                'Your IP rotation was completed',
                'Your IP rotation request for ' . ($service->product->name ?? 'your proxy') . " has been completed.\n\n"
                . 'New address: ' . ($new['ip'] ?? '') . ':' . ($new['port'] ?? '') . "\n"
                . "Your username and password were regenerated — see them on your dashboard.\n\n"
                . 'Manage your proxies: ' . route('proxtree.services.index', $service),
            );
        }

        return ['ip' => (string) ($new['ip'] ?? ''), 'port' => $new['port'] ?? '', 'old_removed' => $oldRemoved];
    }

    private static function norm(string $address): string
    {
        $address = trim($address);
        $binary = @inet_pton($address);

        return $binary === false ? $address : (string) inet_ntop($binary);
    }
}
