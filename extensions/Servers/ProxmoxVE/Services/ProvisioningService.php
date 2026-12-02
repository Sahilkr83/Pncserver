<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Services;

use App\Models\Service;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpAddress;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpPool;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Node;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Server;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Template;

class ProvisioningService
{
    /**
     * Full provisioning pipeline for a new service:
     * node pick → VMID → IP allocation → full clone → resources → disk resize →
     * cloud-init → anti-spoof firewall → autostart → optional first boot.
     *
     * Rolls back (destroy VM, release IPs, drop row) on any mid-pipeline failure.
     *
     * @return array credentials/connection data merged into the new_server_created email
     *
     * @throws Exception on any failure (jobs are tries=1 — always throw, never return false)
     */
    public function provision(Service $service, array $settings, array $properties): array
    {
        if (Server::where('service_id', $service->id)->exists() || isset($properties['proxmoxve_vmid'])) {
            throw new Exception('Server already exists');
        }

        $cluster = Cluster::where('active', true)->find($settings['cluster'] ?? null);
        if (!$cluster) {
            throw new Exception('No active Proxmox VE cluster configured on this product');
        }

        $template = $this->resolveTemplate($cluster, $properties['template'] ?? $settings['template'] ?? null);

        $hostname = $this->sanitizeHostname($properties['hostname'] ?? null, $service->id);
        $username = 'root';
        $password = Str::password(16);

        $clusterService = new ClusterService($cluster);
        $pinnedNodeName = trim((string) ($settings['node'] ?? ''));

        if ($pinnedNodeName !== '') {
            $node = $cluster->nodes()->where('name', $pinnedNodeName)->where('enabled', true)->first();
            if (!$node) {
                throw new Exception('The node "' . $pinnedNodeName . '" configured on this product is not enabled on cluster "' . $cluster->name . '"');
            }
        } else {
            $node = $clusterService->selectNode([
                'cores' => (int) ($settings['cores'] ?? 1) * max(1, (int) ($settings['sockets'] ?? 1)),
                'memory' => (int) ($settings['memory'] ?? 0),
                'disk' => (int) ($settings['disk'] ?? 0),
            ]);
        }

        $vmid = $clusterService->nextVmid();

        $ipv4Count = max(0, (int) ($settings['ipv4'] ?? 0));
        $ipv6Count = max(0, (int) ($settings['ipv6'] ?? 0));

        // Pre-flight: refuse early when the product demands addresses the pools
        // cannot supply. prevent_purchase_if_no_ips defaults OFF so existing
        // products keep working.
        if ($this->toBool($settings['prevent_purchase_if_no_ips'] ?? false)) {
            $freeV4 = $this->freeAddressesForCounts($cluster, $node, 'ipv4');
            $freeV6 = $this->freeAddressesForCounts($cluster, $node, 'ipv6');

            if ($freeV4 < $ipv4Count || $freeV6 < $ipv6Count) {
                throw new Exception('This product is temporarily unavailable — not enough free IPv4 (' . $freeV4 . '/' . $ipv4Count . ') or IPv6 (' . $freeV6 . '/' . $ipv6Count . ') addresses left. Please try again later or contact support.');
            }
        }

        // Reserve the managed-server row up front so IP assignments have a
        // target. Two concurrent provisions can pick the same VMID — the
        // unique(cluster_id, vmid) index turns the loser's insert into a
        // QueryException; re-pick and retry instead of cloning a duplicate.
        $server = null;

        for ($attempt = 0; $attempt < 3 && $server === null; $attempt++) {
            try {
                $server = Server::create([
                    'service_id' => $service->id,
                    'cluster_id' => $cluster->id,
                    'node' => $node->name,
                    'vmid' => $vmid,
                    'template_id' => $template->id,
                    'hostname' => $hostname,
                    'username' => $username,
                    'status' => 'installing',
                    'ips' => [],
                ]);
            } catch (QueryException) {
                $vmid = $clusterService->nextVmid();
            }
        }

        if (!$server) {
            throw new Exception('Could not reserve a unique VMID on cluster "' . $cluster->name . '"');
        }

        $addresses = collect();

        try {
            $addresses = $this->allocateIps($server, $ipv4Count, $ipv6Count, $node);
            $this->ensureOvhMacs($node, $addresses);
            $this->cloneAndConfigure($server, $template, $settings, $password);
        } catch (Exception $e) {
            $this->rollback($server, $addresses);

            throw $e;
        }

        $this->persistServiceProperties($service, $server);

        $ipv4 = $addresses->first(fn (IpAddress $ip) => $ip->isIpv4());
        $ipv6 = $addresses->first(fn (IpAddress $ip) => $ip->isIpv6());

        return [
            'hostname' => $hostname,
            'username' => $username,
            'password' => $password,
            'ip' => $ipv4?->address,
            'ipv4' => $ipv4?->address,
            'ipv6' => $ipv6?->address,
            'ips' => $addresses->map(fn (IpAddress $ip) => $ip->address)->all(),
            'node' => $node->name,
            'vmid' => $vmid,
        ];
    }

    /**
     * Reinstall: stop → destroy → re-clone the (new) template onto the same
     * VMID/node → re-apply resources + cloud-init → re-pin firewall → start.
     *
     * @param  callable|null  $onProgress  optional stage reporter for UI progress
     *                                     ('stopping'|'destroying'|'cloning'|'configuring'|'starting')
     * @return string the new root password (caller notifies the user)
     */
    public function reinstall(Server $server, array $settings, ?Template $template = null, ?callable $onProgress = null): string
    {
        $template ??= $server->template;

        if (!$template || !$template->enabled || $template->cluster_id !== $server->cluster_id) {
            throw new Exception('No OS template available for reinstall');
        }

        $server->update(['status' => 'installing']);

        $vm = new VmService($server);
        $onProgress !== null && $onProgress('stopping');
        $vm->stopIfRunning();

        $onProgress !== null && $onProgress('destroying');
        $api = $server->api();
        $upid = $api->delete($vm->qemuPath(), ['purge' => 1, 'destroy-unreferenced-disks' => 1]);
        if (ProxmoxApiClient::isTask($upid)) {
            $api->waitForTask($server->node, $upid, 300);
        }

        $password = Str::password(16);

        $this->cloneAndConfigure($server->fresh(), $template, $settings, $password, $onProgress);

        $server->update(['template_id' => $template->id]);

        return $password;
    }

    /**
     * Clone the template and apply the full VM configuration.
     *
     * @param  callable|null  $onProgress  optional stage reporter (see reinstall())
     *
     * @throws Exception
     */
    private function cloneAndConfigure(Server $server, Template $template, array $settings, string $password, ?callable $onProgress = null): void
    {
        $cluster = $server->cluster;
        $api = $server->api();
        $clusterService = new ClusterService($cluster);
        $vm = new VmService($server);

        $nodeModel = $cluster->nodes()->where('name', $server->node)->first();

        // 1. Full clone of the template onto the target node
        $onProgress !== null && $onProgress('cloning');
        $cloneParams = [
            'newid' => $server->vmid,
            'name' => $server->hostname,
            'full' => 1,
        ];
        if ($template->node !== $server->node) {
            $cloneParams['target'] = $server->node;
        }
        if ($nodeModel && $storage = $this->storageOrNull($clusterService, $nodeModel)) {
            $cloneParams['storage'] = $storage;
        }

        $upid = $api->post('/nodes/' . $template->node . '/qemu/' . $template->vmid . '/clone', $cloneParams);
        if (ProxmoxApiClient::isTask($upid)) {
            $server->recordTask($upid, 'clone');
            // The clone task runs on the template's node (the endpoint above),
            // not on the target node
            $api->waitForTask($template->node, $upid, 300);
        }

        // 2. Resources (cores/sockets/cpu model/limits/memory/balloon) + guest agent
        $onProgress !== null && $onProgress('configuring');
        $vm->applyResources([
            'cores' => $settings['cores'] ?? 1,
            'sockets' => $settings['sockets'] ?? 1,
            'cpu' => $settings['cpu'] ?? 'x86-64-v2-AES',
            'cpulimit' => $settings['cpulimit'] ?? 0,
            'cpuunits' => $settings['cpuunits'] ?? 100,
            'memory' => $settings['memory'] ?? 512,
            'balloon' => $this->toBool($settings['balloon'] ?? true),
        ]);
        $vm->updateConfig(['agent' => 1, 'description' => 'Paymenter service #' . $server->service_id]);

        // 3. Network + cloud-init
        $addresses = $server->ipAddresses()->with('pool')->get();
        $pool = $addresses->first()?->pool
            ?? IpPool::where('cluster_id', $cluster->id)->where('enabled', true)->first();

        $vm->updateConfig($this->networkConfig($settings, $pool, $addresses, $password, $template->cloudinit, $server->username));

        // 4. Grow the root disk to the product size (never shrink)
        $diskGb = (int) ($settings['disk'] ?? 0);
        $config = $vm->getConfig();
        $bootDisk = $vm->bootDisk($config);
        if ($diskGb > 0 && $bootDisk) {
            $current = $vm->diskSizeGb($config[$bootDisk] ?? null) ?? max((int) $template->min_disk_gb, 0);
            if ($diskGb > $current) {
                $vm->resizeDisk($bootDisk, $diskGb . 'G');
            }
        }

        // 5. Anti-spoof firewall when the pool asks for it
        if ($pool?->firewall && $addresses->isNotEmpty()) {
            (new FirewallService($server))->setupAntiSpoof($addresses->all());
        }

        // 6. Autostart (onboot) + optional first boot
        if ($this->toBool($settings['autostart'] ?? false)) {
            $vm->updateConfig(['onboot' => 1]);
        }

        $server->update([
            'status' => 'active',
            'ips' => $addresses->map(fn (IpAddress $ip) => [
                'id' => $ip->id,
                'address' => $ip->address,
                'gateway' => $ip->gateway ?? $ip->pool?->gateway,
                'netmask' => $ip->pool?->netmask,
                'type' => $ip->isIpv4() ? 'ipv4' : 'ipv6',
            ])->values()->all(),
            'last_synced_at' => now(),
        ]);

        if ($this->toBool($settings['start_after_create'] ?? false)) {
            $onProgress !== null && $onProgress('starting');
            $vm->start();
        }
    }

    /**
     * net0 + cloud-init (ipconfig0/credentials/nameserver) config payload.
     *
     * Dual-stack addresses share one NIC: ip=<v4>/<prefix>,gw=...,ip6=<v6>/<prefix>,gw6=...
     *
     * @param  Collection<int, IpAddress>  $addresses
     */
    private function networkConfig(array $settings, ?IpPool $pool, Collection $addresses, string $password, bool $cloudinit, string $username): array
    {
        // OVH failover IPs route to the NIC's MAC: pin net0 to the vMAC of the
        // primary IPv4 when one was issued (see ensureOvhMacs)
        $mac = $addresses->first(fn (IpAddress $ip) => $ip->isIpv4() && !empty($ip->mac))?->mac;

        $net = ($settings['nic_model'] ?? 'virtio') . ($mac ? '=' . $mac : '') . ',bridge=' . ($pool->bridge ?? 'vmbr0');

        if ($pool?->vlan) {
            $net .= ',tag=' . $pool->vlan;
        }
        if ($pool?->mtu) {
            $net .= ',mtu=' . $pool->mtu;
        }
        if ((int) ($settings['ratelimit'] ?? 0) > 0) {
            $net .= ',rate=' . (int) $settings['ratelimit'];
        }
        if ($pool?->firewall) {
            $net .= ',firewall=1';
        }

        $config = ['net0' => $net];

        if (!$cloudinit) {
            return $config;
        }

        $config['ciuser'] = $username;
        $config['cipassword'] = $password;

        $ipconfig = [];
        $ipv4 = $addresses->first(fn (IpAddress $ip) => $ip->isIpv4());
        $ipv6 = $addresses->first(fn (IpAddress $ip) => $ip->isIpv6());

        if ($ipv4) {
            $prefix = $ipv4->pool?->prefix() ?? 24;
            $gateway = $ipv4->gateway ?? $ipv4->pool?->gateway;
            $ipconfig[] = 'ip=' . $ipv4->address . '/' . $prefix . ($gateway ? ',gw=' . $gateway : '');
        }
        if ($ipv6) {
            $prefix = $ipv6->pool?->netmask ? $ipv6->pool->prefix() : 64;
            $gateway = $ipv6->gateway ?? $ipv6->pool?->gateway;
            $ipconfig[] = 'ip6=' . $ipv6->address . '/' . $prefix . ($gateway ? ',gw6=' . $gateway : '');
        }

        if ($ipconfig !== []) {
            $config['ipconfig0'] = implode(',', $ipconfig);
        }

        $dns = $pool?->dnsServers() ?? [];
        if ($dns !== []) {
            $config['nameserver'] = implode(' ', $dns);
        }

        return $config;
    }

    /**
     * Destroy the half-provisioned VM, release IPs and drop the row.
     *
     * @param  Collection<int, IpAddress>  $addresses
     */
    private function rollback(Server $server, Collection $addresses): void
    {
        try {
            $vm = new VmService($server);
            $vm->stopIfRunning();
            $upid = $server->api()->delete($vm->qemuPath(), ['purge' => 1, 'destroy-unreferenced-disks' => 1]);
            if (ProxmoxApiClient::isTask($upid)) {
                $server->api()->waitForTask($server->node, $upid, 120);
            }
        } catch (Exception $e) {
            report($e);
        }

        $this->releaseIps($addresses);
        $server->delete();
    }

    /**
     * Lock and assign free addresses from the pools available to the server's
     * node (node-bound pools plus cluster-wide pools; OVH nodes prefer
     * node-bound). OVH nodes may auto-purchase a failover IP first.
     *
     * @return Collection<int, IpAddress>
     *
     * @throws Exception when the pools cannot satisfy the requested counts
     */
    private function allocateIps(Server $server, int $ipv4Count, int $ipv6Count, ?Node $node = null): Collection
    {
        if ($ipv4Count === 0 && $ipv6Count === 0) {
            return collect();
        }

        $node ??= $server->cluster->nodes()->where('name', $server->node)->first();

        // OVH-enabled node without enough free IPv4: buy one BEFORE entering
        // the locking transaction (the order flow can take minutes)
        if ($ipv4Count > 0 && $node?->hasOvh() && $this->freeAddresses($server, $node, 'ipv4') < $ipv4Count) {
            $this->purchaseFailoverIp($server, $node);
        }

        return DB::transaction(function () use ($server, $ipv4Count, $ipv6Count, $node) {
            $pools = IpPool::where('cluster_id', $server->cluster_id)
                ->where('enabled', true)
                ->where(function ($query) use ($node) {
                    $query->whereNull('node_id');
                    if ($node) {
                        $query->orWhere('node_id', $node->id);
                    }
                })
                ->with(['addresses' => fn ($query) => $query->whereNull('assigned_server_id')->where('reserved', false)->lockForUpdate()])
                ->get();

            // OVH nodes drain their node-bound pools before cluster-wide ones
            if ($node?->hasOvh()) {
                $pools = $pools->sortByDesc(fn (IpPool $pool) => $pool->node_id === $node->id)->values();
            }

            $picked = collect();

            foreach ([['ipv4', $ipv4Count], ['ipv6', $ipv6Count]] as [$family, $count]) {
                for ($i = 0; $i < $count; $i++) {
                    $candidate = $pools->flatMap->addresses
                        ->first(fn (IpAddress $ip) => !$picked->contains($ip) && ($family === 'ipv4' ? $ip->isIpv4() : $ip->isIpv6()));

                    if (!$candidate) {
                        throw new Exception('Not enough free ' . $family . ' addresses in the IP pools available to node "' . $server->node . '"');
                    }

                    $picked->push($candidate);
                }
            }

            foreach ($picked as $ip) {
                $ip->update(['assigned_server_id' => $server->id]);
            }

            return $picked;
        });
    }

    /**
     * Non-locking count of free addresses of one family in the pools
     * available to a node (informational pre-check before an OVH purchase).
     */
    private function freeAddresses(Server $server, ?Node $node, string $family): int
    {
        return $this->freeAddressesForCounts($server->cluster, $node, $family);
    }

    /**
     * Free address count of one family for a cluster/node combination, without
     * needing a Server row (used by the pre-flight availability gate).
     */
    private function freeAddressesForCounts(Cluster $cluster, ?Node $node, string $family): int
    {
        return IpAddress::whereHas('pool', fn ($query) => $query
            ->where('cluster_id', $cluster->id)
            ->where('enabled', true)
            ->where(function ($nested) use ($node) {
                $nested->whereNull('node_id');
                if ($node) {
                    $nested->orWhere('node_id', $node->id);
                }
            }))
            ->whereNull('assigned_server_id')
            ->where('reserved', false)
            ->get()
            ->filter(fn (IpAddress $ip) => $family === 'ipv4' ? $ip->isIpv4() : $ip->isIpv6())
            ->count();
    }

    /**
     * Buy a failover IP for an OVH node and add it to the node-bound pool.
     *
     * @throws Exception when no node-bound pool exists or the purchase fails
     */
    private function purchaseFailoverIp(Server $server, Node $node): void
    {
        $account = $node->ovhAccount;

        $pool = IpPool::where('cluster_id', $server->cluster_id)
            ->where('node_id', $node->id)
            ->where('enabled', true)
            ->first();

        if (!$pool) {
            throw new Exception('Node "' . $node->name . '" is OVH-enabled and out of IPv4 addresses, but has no node-bound IP pool — create one in the admin panel to receive OVH failover IPs');
        }

        if (!$account) {
            throw new Exception('Node "' . $node->name . '" is bound to an OVH account that no longer exists');
        }

        $ip = (new OvhOrderService)->purchaseFailoverIp($account, $node);

        IpAddress::create([
            'ip_pool_id' => $pool->id,
            'address' => $ip,
            'ovh_managed' => true,
            'note' => 'OVH auto-purchased at ' . now()->toDateTimeString(),
        ]);
    }

    /**
     * Create an OVH virtual MAC per IPv4 address on OVH-enabled nodes. The
     * primary MAC lands on net0 (see networkConfig); failures roll back the
     * whole provisioning run.
     *
     * @param  Collection<int, IpAddress>  $addresses
     *
     * @throws Exception
     */
    private function ensureOvhMacs(Node $node, Collection $addresses): void
    {
        if (!$node->hasOvh()) {
            return;
        }

        $vmac = new OvhVmacService;

        foreach ($addresses as $address) {
            if (!$address->isIpv4()) {
                continue;
            }

            if ($vmac->ensureMac($address, $node) === null) {
                throw new Exception('Failed to obtain an OVH virtual MAC for ' . $address->address);
            }
        }
    }

    /**
     * Release previously assigned addresses (terminate / rollback). OVH-managed
     * addresses get their vMAC + reverse DNS released first (best-effort).
     *
     * @param  Collection<int, IpAddress>|null  $addresses
     */
    public function releaseIps(?Collection $addresses = null, ?Server $server = null): void
    {
        $query = IpAddress::query();

        if ($addresses !== null) {
            $query->whereIn('id', $addresses->pluck('id'));
        } elseif ($server !== null) {
            $query->where('assigned_server_id', $server->id);
        } else {
            return;
        }

        $vmac = new OvhVmacService;

        foreach ($query->get() as $address) {
            if (!$address->ovh_managed && !$address->mac && !$address->rdns) {
                continue;
            }

            $owner = $server ?? $address->server;
            $node = $owner?->cluster->nodes()->where('name', $owner->node)->first();

            if ($node?->hasOvh()) {
                $vmac->releaseAll($address, $node);
            } else {
                $address->update(['mac' => null, 'rdns' => null, 'ovh_managed' => false]);
            }
        }

        $query->update(['assigned_server_id' => null]);
    }

    /**
     * Persist the canonical remote-ID properties on the service.
     */
    private function persistServiceProperties(Service $service, Server $server): void
    {
        $map = [
            'proxmoxve_server_id' => ['ProxmoxVE Server ID', $server->id],
            'proxmoxve_vmid' => ['ProxmoxVE VMID', $server->vmid],
            'proxmoxve_node' => ['ProxmoxVE Node', $server->node],
            'proxmoxve_cluster_id' => ['ProxmoxVE Cluster ID', $server->cluster_id],
        ];

        foreach ($map as $key => [$name, $value]) {
            $service->properties()->updateOrCreate(['key' => $key], ['name' => $name, 'value' => (string) $value]);
        }
    }

    private function resolveTemplate(Cluster $cluster, mixed $templateId): Template
    {
        $template = Template::where('cluster_id', $cluster->id)->where('enabled', true)->find($templateId);

        if (!$template) {
            throw new Exception('No enabled OS template configured for cluster "' . $cluster->name . '"');
        }

        return $template;
    }

    private function sanitizeHostname(?string $hostname, int $serviceId): string
    {
        $hostname = strtolower(trim((string) $hostname));
        $hostname = preg_replace('/[^a-z0-9-]/', '-', $hostname) ?? '';
        $hostname = trim(preg_replace('/-+/', '-', $hostname) ?? '', '-');

        return $hostname !== '' ? substr($hostname, 0, 63) : 'server-' . $serviceId;
    }

    private function storageOrNull(ClusterService $clusterService, Node $node): ?string
    {
        try {
            return $clusterService->storageFor($node);
        } catch (Exception) {
            return null;
        }
    }

    private function toBool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
