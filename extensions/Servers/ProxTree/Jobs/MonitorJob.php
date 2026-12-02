<?php

namespace Paymenter\Extensions\Servers\ProxTree\Jobs;

use App\Models\Server;
use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\ProxTree\Services\ApiErrors;
use Paymenter\Extensions\Servers\ProxTree\Services\AuditLog;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\NodeHealth;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Paymenter\Extensions\Servers\ProxTree\Services\Notifier;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeCache;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeLog;
use Throwable;

/**
 * Every 5 minutes, per ProxTree server row:
 *  - node health: alert when a node stops being `online`, and again when it recovers;
 *  - rotations: alert the operator about each new pending request, auto-accept
 *    it when the plan's rotation policy is `auto`, and e-mail the customer once
 *    when a request is resolved (accepted / denied / no free IP).
 */
class MonitorJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    public function handle(): void
    {
        // Covers upgrades done by copying files (no upgraded() hook): encrypt
        // credentials stored by older releases, once.
        if (SafeCache::get('proxtree_creds_migrated_v1') === null) {
            try {
                ProxTreeProvisioner::migrateStoredCredentials();
                SafeCache::put('proxtree_creds_migrated_v1', true, now()->addYears(5));
                \Paymenter\Extensions\Servers\ProxTree\Services\EmailTemplateEnsurer::ensure();
            } catch (Throwable $e) {
                report($e);
            }
        }

        foreach (Server::where('extension', 'ProxTree')->get() as $server) {
            try {
                $client = ControlPlaneClient::forServer($server);
            } catch (Throwable $e) {
                SafeLog::warning('ProxTree: monitor skipped server ' . $server->id . ': ' . $e->getMessage());

                continue;
            }

            $this->checkNodes($server, $client);
            $this->checkRotations($server, $client);
        }
    }

    private function checkNodes(Server $server, ControlPlaneClient $client): void
    {
        $settings = Notifier::settingsFor($server);
        $threshold = NodeHealth::threshold($settings);

        try {
            $started = microtime(true);
            $nodes = $client->nodes()['nodes'] ?? [];
            $responseMs = (int) round((microtime(true) - $started) * 1000);
        } catch (Throwable $e) {
            // The control plane itself failed: that says nothing about the
            // nodes, so node states are left untouched.
            ApiErrors::record($server->id, 'GET /v1/nodes', $e);
            SafeLog::warning('ProxTree: node health check failed for server ' . $server->id . ': ' . $e->getMessage());

            return;
        }

        foreach ($nodes as $node) {
            $nodeId = (string) ($node['id'] ?? '');
            if ($nodeId === '') {
                continue;
            }

            $status = (string) ($node['status'] ?? 'offline');
            $name = ($node['name'] ?? $nodeId) . ' (' . ($node['location'] ?? '?') . ')';
            $downKey = 'proxtree_node_down_' . $server->id . '_' . $nodeId;

            $health = NodeHealth::record((int) $server->id, $node, $threshold, $responseMs);

            if ($health['state'] === 'degraded') {
                // Below the failure threshold: wait, do not alert yet.
                continue;
            }

            if ($health['state'] === 'offline') {
                SafeCache::put($downKey, $status, now()->addDays(30));

                if ($health['became_offline']) {
                    AuditLog::record('node.offline_detected', 'node', $nodeId, 'failed', ['status' => $status, 'failures' => $health['failures']]);
                }

                // Re-alerts every 6 h while the node stays down.
                Notifier::admin(
                    $server,
                    'Node ' . $status . ': ' . $name,
                    'Node ' . $name . ' has reported "' . $status . '" for ' . $health['failures'] . ' consecutive checks. Last heartbeat: ' . ($node['last_heartbeat_at'] ?? 'never') . '. '
                        . 'Its IPs are not sellable and customers on it may be affected.',
                    'node-down-' . $nodeId,
                    6 * 3600,
                );

                continue;
            }

            if (SafeCache::get($downKey) !== null) {
                SafeCache::forget($downKey);

                Notifier::admin(
                    $server,
                    'Node recovered: ' . $name,
                    'Node ' . $name . ' is online again.',
                    'node-up-' . $nodeId . '-' . now()->format('YmdH'),
                    3600,
                );
            }
        }
    }

    private function checkRotations(Server $server, ControlPlaneClient $client): void
    {
        try {
            $rotations = $client->rotations()['rotations'] ?? [];
        } catch (Throwable $e) {
            SafeLog::warning('ProxTree: rotation check failed for server ' . $server->id . ': ' . $e->getMessage());

            return;
        }

        // First ever run: resolved history is only marked as seen, never mailed,
        // so enabling this feature does not e-mail customers about old requests.
        $initKey = 'proxtree_rotwatch_init_' . $server->id;
        $seedOnly = SafeCache::get($initKey) === null;

        foreach ($rotations as $rotation) {
            $rotationId = (string) ($rotation['id'] ?? '');
            if ($rotationId === '') {
                continue;
            }

            $status = (string) ($rotation['status'] ?? '');
            $instanceId = (string) ($rotation['proxy_instance_id'] ?? '');

            try {
                if ($status === 'pending') {
                    $this->handlePending($server, $client, $rotationId, $instanceId, $rotation);
                } elseif (in_array($status, ['accepted', 'denied', 'no_slots'], true)) {
                    $this->handleResolved($rotationId, $instanceId, $status, $seedOnly);
                }
            } catch (Throwable $e) {
                SafeLog::warning('ProxTree: rotation ' . $rotationId . ' handling failed: ' . $e->getMessage());
            }
        }

        if ($seedOnly) {
            SafeCache::put($initKey, true, now()->addYears(5));
        }
    }

    private function handlePending(Server $server, ControlPlaneClient $client, string $rotationId, string $instanceId, array $rotation): void
    {
        if (!$this->once('proxtree_rot_pending_' . $rotationId)) {
            return;
        }

        $service = $this->serviceFor($instanceId);
        $policy = $service ? ProxTreeProvisioner::planConfig($service->product)['rotation_policy'] : 'manual';

        // Fallback for `auto` plans: the dashboard normally accepts instantly;
        // this catches requests whose immediate accept failed.
        if ($service && $policy === 'auto') {
            try {
                ProxTreeProvisioner::acceptRotation($client, $rotation + ['id' => $rotationId, 'proxy_instance_id' => $instanceId], (int) $server->id);
                SafeLog::info('ProxTree: auto-accepted rotation ' . $rotationId . ' for service ' . $service->id);

                return;
            } catch (ControlPlaneException $e) {
                SafeLog::warning('ProxTree: auto-accept of rotation ' . $rotationId . ' failed, alerting operator: ' . $e->getMessage());
            }
        }

        $reason = trim((string) ($rotation['reason'] ?? ''));
        Notifier::admin(
            $server,
            'New IP rotation request' . ($service ? ' (service #' . $service->id . ')' : ''),
            'A customer requested an IP rotation'
                . ($service ? ' for service #' . $service->id . ' (' . ($service->product->name ?? 'proxy') . ')' : '')
                . '.' . ($reason !== '' ? "\nReason: " . $reason : '')
                . "\nReview it in Admin → Extensions → ProxTree Rotations.",
            'rotation-' . $rotationId,
            30 * 86400,
        );
    }

    private function handleResolved(string $rotationId, string $instanceId, string $status, bool $seedOnly): void
    {
        if (!$this->once('proxtree_rot_final_' . $rotationId) || $seedOnly) {
            return;
        }

        $service = $this->serviceFor($instanceId);
        if (!$service?->user) {
            return;
        }

        $dashboard = route('proxtree.services.index', $service);
        $product = $service->product->name ?? 'your proxy';

        if ($status === 'accepted') {
            $binding = '';
            try {
                $synced = collect(ProxTreeProvisioner::syncInstancesFromControlPlane($service));
                $instance = $synced->firstWhere('id', $instanceId) ?? ($synced->count() === 1 ? $synced->first() : null);
                if ($instance) {
                    $binding = ($instance['ip'] ?? '') . ':' . ($instance['port'] ?? '');
                }
            } catch (Throwable $e) {
                // The e-mail is still useful without the address.
            }

            Notifier::user(
                $service->user,
                'Your IP rotation was completed',
                "Your IP rotation request for {$product} has been completed."
                    . ($binding !== '' ? "\n\nNew address: {$binding}\nYour username and password did not change." : '')
                    . "\n\nManage your proxies: {$dashboard}",
            );

            return;
        }

        Notifier::user(
            $service->user,
            'Your IP rotation request was not completed',
            $status === 'no_slots'
                ? "Your IP rotation request for {$product} could not be completed because no replacement IP is available right now. Your proxy keeps its current IP."
                : "Your IP rotation request for {$product} was declined. Your proxy keeps its current IP.",
        );
    }

    private function serviceFor(string $instanceId): ?Service
    {
        $serviceId = $instanceId !== '' ? ProxTreeProvisioner::serviceIdForInstance($instanceId) : null;

        return $serviceId
            ? Service::with('product.server', 'properties', 'user')->find($serviceId)
            : null;
    }

    /**
     * True the first time $key is seen. If the cache is unavailable returns
     * false (skip), because duplicate customer e-mails are worse than a miss.
     */
    private function once(string $key): bool
    {
        try {
            return Cache::add($key, 1, now()->addDays(60));
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
