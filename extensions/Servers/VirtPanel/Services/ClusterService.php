<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Exception;
use Illuminate\Support\Collection;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;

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
     * Refresh ext_virtpanel_nodes from the live cluster inventory.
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
     * Disk-image storage to use on a node: the cluster default while it has room,
     * otherwise the next storage that still has enough free space.
     */
    public function storageFor(Node $node, int $neededGb = 0): string
    {
        $candidates = $this->storageCandidates($node, $neededGb);

        if (empty($candidates)) {
            throw new Exception('No disk-image storage found on node "' . $node->name . '"');
        }

        return $candidates[0];
    }

    /** A disk that is this full (percent) is never used for new VMs. */
    public const STORAGE_MAX_USED_PERCENT = 90;

    /**
     * Disk-image storages of this cluster for the admin picker:
     * name => ['pct' => highest used % over the nodes, 'free' => smallest free bytes].
     * Read live from Proxmox, falling back to the last node sync.
     *
     * @return array<string, array{pct: float, free: float}>
     */
    public function detectDisks(): array
    {
        $rows = [];

        try {
            foreach ((new ProxmoxApiClient($this->cluster))->clusterResources('storage') as $r) {
                if (!str_contains($r['content'] ?? '', 'images') || !isset($r['storage'])) {
                    continue;
                }
                if (($r['status'] ?? 'available') !== 'available') {
                    continue;
                }
                $rows[] = [$r['storage'], (float) ($r['maxdisk'] ?? 0), (float) ($r['disk'] ?? 0)];
            }
        } catch (\Throwable $e) {
            $rows = [];
        }

        if (empty($rows)) {
            foreach ($this->cluster->nodes()->get() as $node) {
                foreach ((array) ($node->storage ?? []) as $r) {
                    if (str_contains($r['content'] ?? '', 'images')) {
                        $rows[] = [$r['storage'], (float) ($r['maxdisk'] ?? 0), (float) ($r['disk'] ?? 0)];
                    }
                }
            }
        }

        $out = [];
        foreach ($rows as [$name, $max, $used]) {
            $pct = $max > 0 ? $used / $max * 100 : 0.0;
            $free = max(0.0, $max - $used);
            $out[$name] = isset($out[$name])
                ? ['pct' => max($out[$name]['pct'], $pct), 'free' => min($out[$name]['free'], $free)]
                : ['pct' => $pct, 'free' => $free];
        }
        ksort($out);

        return $out;
    }

    /**
     * Ordered list of disk-image storages to try for a new disk of $neededGb GB.
     *
     * - Disks that are 90% or more full are never used.
     * - When the admin picked disks (default + up to 2 more) only those are used,
     *   in that order; with nothing picked every disk is eligible, most free space first.
     * - A disk without enough free space for the new VM is skipped.
     *
     * Free space is read live from Proxmox and falls back to the last node sync.
     *
     * @return string[]
     *
     * @throws Exception when disks exist but none of them is usable
     */
    public function storageCandidates(Node $node, int $neededGb = 0): array
    {
        $needed = max(0, $neededGb) * 1024 ** 3 + 1024 ** 3; // +1 GiB safety reserve
        $images = $node->diskStorages();

        $rows = []; // name => [free bytes, used %]

        try {
            $live = (new ProxmoxApiClient($this->cluster))->get(
                '/nodes/' . $node->name . '/storage',
                ['content' => 'images'],
                null,
                true
            );

            foreach ((array) $live as $row) {
                if (!isset($row['storage'])) {
                    continue;
                }
                if ((isset($row['enabled']) && !$row['enabled']) || (isset($row['active']) && !$row['active'])) {
                    continue;
                }
                $total = (float) ($row['total'] ?? 0);
                $used = (float) ($row['used'] ?? 0);
                $rows[$row['storage']] = [
                    (float) ($row['avail'] ?? max(0, $total - $used)),
                    $total > 0 ? $used / $total * 100 : 0.0,
                ];
            }
        } catch (\Throwable $e) {
            $rows = [];
        }

        if (empty($rows)) {
            foreach ((array) ($node->storage ?? []) as $row) {
                if (in_array($row['storage'] ?? null, $images, true)) {
                    $max = (float) ($row['maxdisk'] ?? 0);
                    $used = (float) ($row['disk'] ?? 0);
                    $rows[$row['storage']] = [max(0.0, $max - $used), $max > 0 ? $used / $max * 100 : 0.0];
                }
            }
        }

        if (empty($rows)) {
            return $images; // nothing known about free space: let Proxmox decide
        }

        // Admin selection (default storage + fallbacks); empty = every disk is eligible.
        $selected = array_values(array_unique(array_filter(array_merge(
            [$this->cluster->default_storage],
            (array) ($this->cluster->fallback_storages ?? [])
        ))));
        $selected = array_values(array_intersect($selected, array_keys($rows)));

        $pool = $selected !== [] ? $selected : array_keys($rows);

        $usable = array_values(array_filter($pool, fn ($name) => $rows[$name][1] < self::STORAGE_MAX_USED_PERCENT
            && $rows[$name][0] >= $needed));

        if ($usable === []) {
            throw new Exception(
                'No disk with enough free space on node "' . $node->name . '" (disks that are '
                . self::STORAGE_MAX_USED_PERCENT . '% or more full are not used): ' . implode(', ', $pool)
            );
        }

        if ($selected === []) {
            usort($usable, fn ($a, $b) => $rows[$b][0] <=> $rows[$a][0]); // most free space first
        }

        return $usable; // selected disks keep the admin's priority order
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
