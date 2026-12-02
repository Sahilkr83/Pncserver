<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\VirtPanel\Models\Alert;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Throwable;

/**
 * The once-a-minute heartbeat: one /cluster/resources call per cluster feeds
 *
 *   - traffic accounting + limit enforcement
 *   - DDoS auto-protect (detect, release)
 *   - resource / downtime alerts
 *   - node, storage and IP-pool warnings for the admin
 *
 * Triggered by the Laravel scheduler (registered in VirtPanel::boot) or by the
 * token-protected cron URL for installs that cannot use the scheduler.
 */
class MonitorService
{
    public const HEARTBEAT_KEY = 'virtpanel_monitor_heartbeat';

    public const STATS_KEY = 'virtpanel_monitor_stats';

    /**
     * @return array{servers: int, errors: int, ddos: int, clusters: int, skipped: bool}
     */
    public function run(): array
    {
        $stats = ['servers' => 0, 'errors' => 0, 'ddos' => 0, 'clusters' => 0, 'skipped' => false];

        if (!Setting::tableExists() || !(int) Setting::get('monitor_enabled', 1)) {
            $stats['skipped'] = true;

            return $stats;
        }

        $lock = Cache::lock('virtpanel_monitor', 240);

        if (!$lock->get()) {
            $stats['skipped'] = true;

            return $stats;
        }

        try {
            try {
                (new SuspensionSync)->reconcile();
            } catch (Throwable $e) {
                report($e);
            }

            foreach (Cluster::where('active', true)->get() as $cluster) {
                $stats['clusters']++;
                $this->runCluster($cluster, $stats);
            }

            $this->checkIpStock();
            $this->checkIpHealth();

            Cache::forever(self::HEARTBEAT_KEY, now()->timestamp);
            Cache::forever(self::STATS_KEY, $stats);
        } finally {
            $lock->release();
        }

        return $stats;
    }

    private function runCluster(Cluster $cluster, array &$stats): void
    {
        try {
            $resources = collect((new ProxmoxApiClient($cluster))->get('/cluster/resources', [], null, true) ?? []);
        } catch (Throwable $e) {
            $stats['errors']++;
            report($e);

            return;
        }

        $this->checkNodesAndStorage($cluster, $resources);

        $vms = $resources->filter(fn ($row) => ($row['type'] ?? '') === 'qemu' && isset($row['vmid']))->keyBy('vmid');

        $servers = Server::query()
            ->where('cluster_id', $cluster->id)
            ->whereNotNull('service_id')
            ->where(function ($query) {
                $query->where('status', 'active')->orWhereIn('traffic_state', ['suspended', 'review']);
            })
            ->with(['service.product.settings', 'cluster'])
            ->get();

        foreach ($servers as $server) {
            $vm = $vms->get($server->vmid);

            if (!$vm) {
                continue;
            }

            try {
                $stats['servers']++;
                $this->processServer($server, $vm, $stats);
            } catch (Throwable $e) {
                $stats['errors']++;
                report($e);
            }
        }
    }

    private function processServer(Server $server, array $vm, array &$stats): void
    {
        if (!empty($vm['node']) && $vm['node'] !== $server->node) {
            $server->update(['node' => $vm['node']]);
        }

        $settings = $server->effectiveSettings();
        $traffic = new TrafficService;
        $ddos = new DdosService;

        // 1. A hold that has run its time comes off first.
        $ddos->releaseExpired($server);

        // 2. Traffic accounting (always, also while held: the counters must stay in step)
        $delta = ['mbps_in' => 0.0, 'mbps_out' => 0.0, 'cycle_reset' => false];
        if ((int) Setting::get('traffic_enabled', 1) || (int) Setting::get('ddos_enabled', 0) || (int) Setting::get('ddos_out_enabled', 0)) {
            $delta = $traffic->account($server, (int) ($vm['netin'] ?? 0), (int) ($vm['netout'] ?? 0));
        }

        // 3. DDoS detection on the inbound rate of the last minute
        if (($vm['status'] ?? '') === 'running' && $ddos->detect($server, $settings, (float) $delta['mbps_in'], (float) $delta['mbps_out'])) {
            $stats['ddos']++;

            return;
        }

        // 4. Traffic limit
        if ((int) Setting::get('traffic_enabled', 1)) {
            $traffic->enforce($server, $settings, (bool) $delta['cycle_reset']);
        }

        // 5. Resource / downtime alerts (not while the VM is deliberately held offline)
        if (!$server->isUnderDdosHold() && $server->status === 'active') {
            (new AlertService)->evaluate($server, $vm);
        }
    }

    /**
     * Node offline / storage almost full → admin alert (once per hour per item).
     */
    private function checkNodesAndStorage(Cluster $cluster, $resources): void
    {
        foreach ($resources->where('type', 'node') as $node) {
            if (($node['status'] ?? 'online') !== 'online' && Cache::add('virtpanel_alert_node_' . $cluster->id . '_' . ($node['node'] ?? ''), 1, 3600)) {
                $message = 'Node ' . ($node['node'] ?? '?') . ' of cluster ' . $cluster->name . ' is not online.';
                Alert::record(null, 'node', 'critical', $message);
                (new AdminNotifier)->notifyAdmin('node_issue', 'Node offline: ' . ($node['node'] ?? '?'), $message, 'critical');
            }
        }

        foreach ($resources->where('type', 'storage') as $storage) {
            $max = (float) ($storage['maxdisk'] ?? 0);

            if ($max <= 0 || ($storage['status'] ?? 'available') !== 'available') {
                continue;
            }

            $pct = (float) ($storage['disk'] ?? 0) / $max * 100;

            if ($pct >= 90 && Cache::add('virtpanel_alert_storage_' . $cluster->id . '_' . ($storage['id'] ?? ''), 1, 6 * 3600)) {
                $message = 'Storage ' . ($storage['storage'] ?? '?') . ' on ' . ($storage['node'] ?? '?') . ' is ' . round($pct) . '% full.';
                Alert::record(null, 'storage', 'warning', $message);
                (new AdminNotifier)->notifyAdmin('node_issue', 'Storage almost full', $message, 'warning');
            }
        }
    }

    /**
     * IP problems (duplicates, wrong MACs, unusable IPs): checked every 15 minutes; new ones are e-mailed once.
     * With "Scan the IPs automatically" on, the read-only IP scan runs first on the queue (it checks afterwards).
     */
    private function checkIpHealth(): void
    {
        if (!Cache::add('virtpanel_ip_health_check', 1, 900)) {
            return;
        }

        try {
            $hours = max(0, (int) Setting::get('ip_auto_scan_hours', 0));

            if ($hours > 0 && Cache::add('virtpanel_ip_auto_scan', 1, $hours * 3600)) {
                \Paymenter\Extensions\Servers\VirtPanel\Jobs\ScanIpsJob::dispatch();

                return;
            }

            (new IpHealthService)->alertNew();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Low free-address warning per pool (checked every 30 minutes, repeated every 6 hours).
     */
    private function checkIpStock(): void
    {
        if (!Cache::add('virtpanel_ip_stock_check', 1, 1800)) {
            return;
        }

        $threshold = max(0, (int) Setting::get('low_ip_threshold', 5));

        foreach (IpPool::where('enabled', true)->get() as $pool) {
            $free = $pool->freeAddressesCount();

            if ($free <= $threshold && Cache::add('virtpanel_alert_ips_' . $pool->id, 1, 6 * 3600)) {
                $message = 'IP pool "' . $pool->name . '" has only ' . $free . ' free address(es) left.';
                Alert::record(null, 'ips', 'warning', $message);
                (new AdminNotifier)->notifyAdmin('low_ips', 'IP pool running low', $message, 'warning');
            }
        }
    }

    /**
     * Measure one server right now (traffic counters only). Used by the Traffic page as a
     * safety net when the once-a-minute monitor is not running (no cron): the Proxmox
     * counters are cumulative, so even occasional readings add up to the right total —
     * only traffic across a VM restart between two readings can be missed.
     */
    public function pollServer(Server $server): void
    {
        if (!(int) Setting::get('traffic_enabled', 1)) {
            return;
        }

        $lock = Cache::lock('virtpanel_poll_' . $server->id, 15);

        if (!$lock->get()) {
            return;
        }

        try {
            $server->refresh();
            $status = (new VmService($server))->status();

            (new TrafficService)->account($server, (int) ($status['netin'] ?? 0), (int) ($status['netout'] ?? 0));
        } catch (Throwable $e) {
            report($e);
        } finally {
            $lock->release();
        }
    }

    /**
     * Seconds since the last completed run, or null if it never ran.
     */
    public static function secondsSinceLastRun(): ?int
    {
        $last = Cache::get(self::HEARTBEAT_KEY);

        return $last ? max(0, now()->timestamp - (int) $last) : null;
    }
}
