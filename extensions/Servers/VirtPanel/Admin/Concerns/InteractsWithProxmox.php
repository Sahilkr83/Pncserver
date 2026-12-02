<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Concerns;

use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Services\ProxmoxApiClient;

/**
 * Shared helpers for the VirtPanel admin resources/pages: cached live data
 * lookups (never raw API calls in render paths) and theme-proof HTML widgets.
 *
 * Every lookup caches FAILURES for the same short TTL as successes — a dead
 * cluster must cost one connect-timeout per TTL window, not one per table row.
 */
trait InteractsWithProxmox
{
    /**
     * Per-request memo of live node inventories, keyed by cluster id.
     *
     * @var array<int, array<string, array>>
     */
    private static array $liveNodeCache = [];

    /**
     * Live PVE node inventory for a cluster keyed by node name (cached 15s).
     * Empty array when the cluster is unreachable — callers fall back to the
     * last-synced database values.
     */
    protected static function liveNodes(Cluster $cluster): array
    {
        if (!array_key_exists($cluster->id, self::$liveNodeCache)) {
            $result = Cache::remember('virtpanel_admin_nodes_' . $cluster->id, 15, function () use ($cluster) {
                try {
                    return collect((new ProxmoxApiClient($cluster))->clusterResources('node'))
                        ->keyBy('node')
                        ->all();
                } catch (Exception) {
                    return ['__unreachable' => true];
                }
            });

            self::$liveNodeCache[$cluster->id] = $result === ['__unreachable' => true] ? [] : $result;
        }

        return self::$liveNodeCache[$cluster->id];
    }

    /**
     * Live QEMU inventory of a cluster keyed by vmid (cached 15s, failures
     * included). One API call covers a whole table page — never per-row calls.
     *
     * @return array<int, array> empty when the cluster is unreachable
     */
    protected static function liveVms(Cluster $cluster): array
    {
        static $memo = [];

        if (!array_key_exists($cluster->id, $memo)) {
            $result = Cache::remember('virtpanel_admin_vms_' . $cluster->id, 15, function () use ($cluster) {
                try {
                    return collect((new ProxmoxApiClient($cluster))->clusterResources('vm'))
                        ->where('type', 'qemu')
                        ->keyBy('vmid')
                        ->all();
                } catch (Exception) {
                    return ['__unreachable' => true];
                }
            });

            $memo[$cluster->id] = $result === ['__unreachable' => true] ? [] : $result;
        }

        return $memo[$cluster->id];
    }

    /**
     * Live status of one managed server (cached 10s, failures included).
     * Null when the node/cluster is unreachable.
     */
    protected static function liveVmStatus(Server $server): ?array
    {
        static $memo = [];

        if (!array_key_exists($server->id, $memo)) {
            $memo[$server->id] = Cache::remember('virtpanel_admin_vmstatus_' . $server->id, 10, function () use ($server) {
                try {
                    return $server->api()->vmStatus($server->node, $server->vmid);
                } catch (Exception) {
                    return [];
                }
            }) ?: null;
        }

        return $memo[$server->id];
    }

    /**
     * VM config of one managed server (cached 10s, failures included).
     * Empty array when unreachable.
     */
    protected static function vmConfig(Server $server): array
    {
        static $memo = [];

        if (!array_key_exists($server->id, $memo)) {
            $memo[$server->id] = Cache::remember('virtpanel_admin_vmconfig_' . $server->id, 10, function () use ($server) {
                try {
                    return $server->api()->get('/nodes/' . $server->node . '/qemu/' . $server->vmid . '/config') ?? [];
                } catch (Exception) {
                    return [];
                }
            });
        }

        return $memo[$server->id];
    }

    /**
     * Small HTML usage bar for tables/infolists. Inline styles + Filament CSS
     * variables so it renders correctly in every panel theme (light & dark).
     */
    protected static function usageBar(?float $percent, string $label = ''): HtmlString
    {
        if ($percent === null) {
            return new HtmlString('<span style="opacity:.6;font-size:.75rem">n/a</span>');
        }

        $percent = max(0, min(100, $percent));
        $color = $percent >= 90 ? 'var(--danger-500)' : ($percent >= 70 ? 'var(--warning-500)' : 'var(--primary-500)');
        $label = $label !== '' ? $label : number_format($percent, 1) . '%';

        return new HtmlString(
            '<div style="display:flex;align-items:center;gap:.5rem;min-width:9rem">'
            . '<div style="flex:1;height:.5rem;border-radius:9999px;background:rgba(127,127,127,.25);overflow:hidden">'
            . '<div style="height:100%;width:' . $percent . '%;background-color:' . $color . '"></div>'
            . '</div>'
            . '<span style="font-size:.75rem;white-space:nowrap;opacity:.75">' . e($label) . '</span>'
            . '</div>'
        );
    }

    protected static function humanBytes(int|float $bytes): string
    {
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB'];
        $bytes = max(0, (float) $bytes);
        $power = $bytes > 0 ? (int) floor(log($bytes, 1024)) : 0;
        $power = min($power, count($units) - 1);

        return round($bytes / (1024 ** $power), $power >= 3 ? 1 : 0) . ' ' . $units[$power];
    }

    protected static function humanUptime(int $seconds): string
    {
        if ($seconds <= 0) {
            return '—';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return ($days > 0 ? $days . 'd ' : '') . $hours . 'h ' . $minutes . 'm';
    }
}
