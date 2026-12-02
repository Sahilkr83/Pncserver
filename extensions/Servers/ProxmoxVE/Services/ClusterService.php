<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Services;

use Exception;
use Illuminate\Support\Collection;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Node;

class ClusterService
{
    private ProxmoxApiClient $api;

    public function __construct(public readonly Cluster $cluster)
    {
        $this->api = new ProxmoxApiClient($cluster);
    }

    public function api(): ProxmoxApiClient
    {
        return $this->api;
    }

    /**
     * Pick the best node for a new VM.
     *
     * @param  array  $requirements  ['cores' => int, 'memory' => MiB int, 'disk' => GiB int]
     *
     * @throws Exception when no enabled node has capacity
     */
    public function selectNode(array $requirements = []): Node
    {
        $nodes = Node::where('cluster_id', $this->cluster->id)->where('enabled', true)->get();

        if ($nodes->isEmpty()) {
            throw new Exception('No enabled nodes on cluster "' . $this->cluster->name . '" — run a node sync first');
        }

        $live = $this->liveNodeStats();

        $candidates = $nodes->filter(fn (Node $node) => $this->nodeFits($node, $requirements, $live[$node->name] ?? null));

        if ($candidates->isEmpty()) {
            throw new Exception('No node with sufficient capacity on cluster "' . $this->cluster->name . '"');
        }

        return match ($this->cluster->node_strategy) {
            'fill-first' => $candidates->sortByDesc('vm_count')->first(),
            'most-free' => $this->mostFree($candidates, $live),
            'random' => $candidates->random(),
            default => $candidates->sortBy(fn (Node $node) => $this->maxVms()
                ? $node->vm_count / $this->maxVms()
                : $node->vm_count)->first(),
        };
    }

    /**
     * Refresh ext_proxmoxve_nodes from the live cluster inventory.
     */
    public function syncNodes(): void
    {
        $resources = $this->api->clusterResources();

        $pveNodes = collect($resources)->where('type', 'node');
        $vms = collect($resources)->whereIn('type', ['qemu', 'lxc']);
        $storages = collect($resources)->where('type', 'storage');

        $seen = [];

        foreach ($pveNodes as $pveNode) {
            $name = $pveNode['node'];
            $seen[] = $name;

            $storage = $storages->where('node', $name)->map(fn ($s) => [
                'storage' => $s['storage'],
                'content' => $s['content'] ?? '',
                'shared' => (bool) ($s['shared'] ?? false),
                'maxdisk' => $s['maxdisk'] ?? 0,
                'disk' => $s['disk'] ?? 0,
            ])->values()->all();

            Node::updateOrCreate(
                ['cluster_id' => $this->cluster->id, 'name' => $name],
                [
                    'status' => $pveNode['status'] ?? 'unknown',
                    'maxcpu' => (int) ($pveNode['maxcpu'] ?? 0),
                    'maxmem' => (int) ($pveNode['maxmem'] ?? 0),
                    'maxdisk' => (int) ($pveNode['maxdisk'] ?? 0),
                    'storage' => $storage,
                    'vm_count' => $vms->where('node', $name)->count(),
                    'last_synced_at' => now(),
                ]
            );
        }

        // Nodes that vanished from the cluster are marked offline, never silently
        // deleted. An empty inventory means the API returned nothing usable (e.g.
        // insufficient token permissions) — do not mass-offline every node then.
        if ($seen !== []) {
            Node::where('cluster_id', $this->cluster->id)
                ->whereNotIn('name', $seen)
                ->update(['status' => 'offline']);
        }
    }

    /**
     * Next free VMID for this cluster. Best-effort only: a concurrent provision
     * can pick the same ID — the unique(cluster_id, vmid) index plus the retry
     * in ProvisioningService::provision() arbitrates that race.
     */
    public function nextVmid(): int
    {
        $candidate = $this->api->nextVmid();

        $usedRemote = collect($this->api->clusterResources('vm'))->pluck('vmid')->filter()->map(fn ($id) => (int) $id);
        $usedLocal = $this->cluster->servers()->pluck('vmid');

        $guard = 0;

        while (($usedRemote->contains($candidate) || $usedLocal->contains($candidate)) && $guard++ < 10000) {
            $candidate++;
        }

        if ($guard >= 10000) {
            throw new Exception('Could not allocate a free VMID on cluster "' . $this->cluster->name . '"');
        }

        return $candidate;
    }

    /**
     * Disk-image storage to use on a node (cluster default when valid).
     */
    public function storageFor(Node $node): string
    {
        $available = $node->diskStorages();

        if ($this->cluster->default_storage && in_array($this->cluster->default_storage, $available)) {
            return $this->cluster->default_storage;
        }

        if (!empty($available)) {
            return $available[0];
        }

        throw new Exception('No disk-image storage found on node "' . $node->name . '"');
    }

    /**
     * Backup storage to use on a node (cluster default when valid).
     */
    public function backupStorageFor(Node $node): string
    {
        $available = $node->backupStorages();

        if ($this->cluster->backup_storage && (in_array($this->cluster->backup_storage, $available) || empty($available))) {
            return $this->cluster->backup_storage;
        }

        return $available[0] ?? $this->cluster->backup_storage ?? 'local';
    }

    /**
     * Live per-node stats keyed by node name (empty array when the API is unreachable).
     */
    private function liveNodeStats(): array
    {
        try {
            return collect($this->api->clusterResources('node'))->keyBy('node')->all();
        } catch (Exception) {
            return [];
        }
    }

    /**
     * Capacity gate: VM-count limit plus CPU/memory fit against ratio-adjusted capacity.
     */
    private function nodeFits(Node $node, array $requirements, ?array $live): bool
    {
        if (($node->status ?? 'unknown') === 'offline') {
            return false;
        }

        $maxVms = $this->maxVms();

        if ($maxVms !== null && $node->vm_count >= $maxVms) {
            return false;
        }

        $cpuRatio = $this->cluster->allow_overcommit ? max(0.01, $this->cluster->cpu_overcommit_ratio) : 1.0;
        $memRatio = $this->cluster->allow_overcommit ? max(0.01, $this->cluster->mem_overcommit_ratio) : 1.0;

        $maxCpu = (int) ($live['maxcpu'] ?? $node->maxcpu);
        $maxMem = (int) ($live['maxmem'] ?? $node->maxmem);

        if ($maxCpu > 0 && isset($requirements['cores']) && $requirements['cores'] > $maxCpu * $cpuRatio) {
            return false;
        }

        if ($maxMem > 0 && isset($requirements['memory']) && $maxMem * $memRatio < $requirements['memory'] * 1048576) {
            return false;
        }

        // Live headroom check (only when we have fresh stats)
        if ($live !== null) {
            $usedMem = (int) ($live['mem'] ?? 0);
            $usedCpu = (float) ($live['cpu'] ?? 0) * max(1, $maxCpu);

            if (isset($requirements['memory']) && $maxMem > 0 && $usedMem + $requirements['memory'] * 1048576 > $maxMem * $memRatio) {
                return false;
            }

            if (isset($requirements['cores']) && $maxCpu > 0 && $usedCpu + $requirements['cores'] > $maxCpu * $cpuRatio) {
                return false;
            }
        }

        return true;
    }

    /**
     * Node with the most free (ratio-adjusted) memory.
     */
    private function mostFree(Collection $candidates, array $live): Node
    {
        $memRatio = $this->cluster->allow_overcommit ? max(0.01, $this->cluster->mem_overcommit_ratio) : 1.0;

        return $candidates->sortByDesc(function (Node $node) use ($live, $memRatio) {
            $stats = $live[$node->name] ?? null;

            if ($stats !== null) {
                return ((int) ($stats['maxmem'] ?? 0)) * $memRatio - (int) ($stats['mem'] ?? 0);
            }

            return $node->maxmem * $memRatio;
        })->first();
    }

    private function maxVms(): ?int
    {
        return $this->cluster->max_vms_per_node ?: null;
    }
}
