<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use App\Models\Product;
use Exception;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

class StockService
{
    /**
     * Check whether a product can be deployed on a cluster/node given the
     * optional per-node stock limits. When no node is supplied, the check
     * passes if at least one enabled node in the cluster can fit the product.
     *
     * @param  array  $settings  product settings (cores, sockets, memory, disk)
     * @param  Node|null  $node  exact node when pinned, null when placement is free
     *
     * @throws Exception when stock is exhausted
     */
    public function assertCanDeploy(array $settings, Cluster $cluster, ?Node $node = null): void
    {
        $cores = (int) ($settings['cores'] ?? 1) * max(1, (int) ($settings['sockets'] ?? 1));
        $memory = (int) ($settings['memory'] ?? 0);
        $disk = (int) ($settings['disk'] ?? 0);

        $nodes = $node !== null ? collect([$node]) : $cluster->nodes()->where('enabled', true)->get();

        $available = false;
        $reasons = [];

        foreach ($nodes as $candidate) {
            if (!$candidate->hasStock()) {
                $available = true;
                break;
            }

            try {
                $this->assertNodeCanFit($candidate, $cores, $memory, $disk);
                $available = true;
                break;
            } catch (Exception $e) {
                $reasons[] = $candidate->name . ': ' . $e->getMessage();
            }
        }

        if (!$available) {
            throw new Exception('Out of stock: ' . ($reasons !== [] ? implode('; ', array_slice($reasons, 0, 3)) : 'no nodes available'));
        }
    }

    /**
     * Verify that a specific node can accept one more VM with the given specs.
     *
     * @throws Exception when the node is full
     */
    public function assertNodeCanFit(Node $node, int $cores, int $memory, int $disk): void
    {
        if (!$node->hasStock()) {
            return;
        }

        $usage = $this->nodeUsage($node);

        if ($node->stock_max_vms !== null && $usage['vms'] >= $node->stock_max_vms) {
            throw new Exception('maximum VM count reached (' . $usage['vms'] . '/' . $node->stock_max_vms . ')');
        }

        if ($node->stock_max_cpu_cores !== null && ($usage['cores'] + $cores) > $node->stock_max_cpu_cores) {
            throw new Exception('not enough CPU cores (' . ($usage['cores'] + $cores) . '/' . $node->stock_max_cpu_cores . ')');
        }

        if ($node->stock_max_memory_mib !== null && ($usage['memory'] + $memory) > $node->stock_max_memory_mib) {
            throw new Exception('not enough memory (' . ($usage['memory'] + $memory) . '/' . $node->stock_max_memory_mib . ' MiB)');
        }

        if ($node->stock_max_disk_gb !== null && ($usage['disk'] + $disk) > $node->stock_max_disk_gb) {
            throw new Exception('not enough disk (' . ($usage['disk'] + $disk) . '/' . $node->stock_max_disk_gb . ' GiB)');
        }
    }

    /**
     * Aggregate resource usage of managed servers on a node.
     *
     * For servers with a service/product, resource values come from the
     * product settings. Admin/orphan servers can store their own resource
     * footprint in the server row (stock_cores, stock_memory, stock_disk).
     */
    public function nodeUsage(Node $node): array
    {
        $servers = Server::where('cluster_id', $node->cluster_id)
            ->where('node', $node->name)
            ->whereIn('status', ['installing', 'active', 'suspended', 'orphan', 'admin'])
            ->with('service.product.settings')
            ->get();

        $vms = 0;
        $cores = 0;
        $memory = 0;
        $disk = 0;

        foreach ($servers as $server) {
            $vms++;

            if ($server->service_id && $server->service?->product) {
                $settings = $server->service->product->settings->pluck('value', 'key');
                $cores += (int) ($settings['cores'] ?? 0) * max(1, (int) ($settings['sockets'] ?? 1));
                $memory += (int) ($settings['memory'] ?? 0);
                $disk += (int) ($settings['disk'] ?? 0);
            } else {
                $cores += (int) ($server->stock_cores ?? 0);
                $memory += (int) ($server->stock_memory ?? 0);
                $disk += (int) ($server->stock_disk ?? 0);
            }
        }

        return [
            'vms' => $vms,
            'cores' => $cores,
            'memory' => $memory,
            'disk' => $disk,
        ];
    }

    /**
     * Format a human-readable stock summary for a node.
     */
    public function summary(Node $node): string
    {
        if (!$node->hasStock()) {
            return 'Unlimited';
        }

        $usage = $this->nodeUsage($node);

        $parts = [];
        if ($node->stock_max_vms !== null) {
            $parts[] = 'VMs ' . $usage['vms'] . '/' . $node->stock_max_vms;
        }
        if ($node->stock_max_cpu_cores !== null) {
            $parts[] = 'CPU ' . $usage['cores'] . '/' . $node->stock_max_cpu_cores;
        }
        if ($node->stock_max_memory_mib !== null) {
            $parts[] = 'Mem ' . $usage['memory'] . '/' . $node->stock_max_memory_mib;
        }
        if ($node->stock_max_disk_gb !== null) {
            $parts[] = 'Disk ' . $usage['disk'] . '/' . $node->stock_max_disk_gb;
        }

        return $parts !== [] ? implode(' · ', $parts) : 'Unlimited';
    }
}
