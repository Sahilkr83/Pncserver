<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;

class OrphanService
{
    /**
     * Reconcile the orphan records with what really exists on Proxmox.
     *
     *  - VM no longer exists on its cluster  → the stale orphan row is removed (its IPs become free).
     *    It is NOT added to the "removed" list, so a new VM that later gets the same VMID is discovered normally.
     *  - VM exists but is now a different VM (name changed, e.g. the VMID was reused) → hostname / node are
     *    refreshed, the old IP links are dropped and the IPs are detected again.
     * Customer and admin VMs are never touched. A cluster that cannot be read is skipped completely.
     *
     * @return array{removed: int, updated: int, errors: array<string>}
     */
    public function syncWithProxmox(?int $clusterId = null): array
    {
        $result = ['removed' => 0, 'updated' => 0, 'errors' => []];

        $clusters = Cluster::where('active', true)
            ->when($clusterId, fn ($q) => $q->where('id', $clusterId))
            ->get();

        foreach ($clusters as $cluster) {
            try {
                $resources = (new ProxmoxApiClient($cluster))->clusterResources();
            } catch (Exception $e) {
                $result['errors'][] = $cluster->name . ': ' . $e->getMessage();

                continue;
            }

            $onlineNodes = [];
            $vms = [];
            foreach ($resources as $r) {
                $type = $r['type'] ?? '';
                if ($type === 'node' && ($r['status'] ?? '') === 'online') {
                    $onlineNodes[(string) ($r['node'] ?? '')] = true;
                } elseif ($type === 'qemu') {
                    $vms[(int) ($r['vmid'] ?? 0)] = $r;
                }
            }

            // Empty / broken answer: never delete anything on the strength of it.
            if ($onlineNodes === []) {
                $result['errors'][] = $cluster->name . ': no online node in the answer, skipped';

                continue;
            }

            $orphans = $this->orphanQuery()->where('cluster_id', $cluster->id)->get();

            foreach ($orphans as $server) {
                $vm = $vms[(int) $server->vmid] ?? null;

                if ($vm === null || !empty($vm['template'])) {
                    // Only trust "gone" when the node it lived on is online and was answered.
                    if (!isset($onlineNodes[(string) $server->node])) {
                        continue;
                    }

                    try {
                        DB::transaction(function () use ($server) {
                            IpAddress::where('assigned_server_id', $server->id)->update([
                                'nic_index' => null,
                                'is_extra' => false,
                            ]);
                            // FK is nullOnDelete: the IPs of the deleted VM become free again.
                            $server->delete();
                        });
                        $result['removed']++;

                        Log::info('VirtPanel: stale orphan removed (VM no longer exists on Proxmox)', [
                            'cluster_id' => $cluster->id,
                            'vmid' => $server->vmid,
                            'hostname' => $server->hostname,
                        ]);
                    } catch (\Throwable $e) {
                        report($e);
                        $result['errors'][] = $cluster->name . '/vmid ' . $server->vmid . ': ' . $e->getMessage();
                    }

                    continue;
                }

                $name = (string) ($vm['name'] ?? '');
                $node = (string) ($vm['node'] ?? $server->node);
                $renamed = $name !== '' && $name !== $server->hostname;

                if (!$renamed && $node === $server->node) {
                    continue;
                }

                try {
                    if ($renamed) {
                        IpAddress::where('assigned_server_id', $server->id)->update([
                            'assigned_server_id' => null,
                            'nic_index' => null,
                            'is_extra' => false,
                        ]);
                    }

                    $server->update([
                        'hostname' => $renamed ? $name : $server->hostname,
                        'node' => $node,
                    ]);
                    $result['updated']++;

                    if ($renamed) {
                        try {
                            $this->detectIps($server->fresh());
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }
                } catch (\Throwable $e) {
                    report($e);
                    $result['errors'][] = $cluster->name . '/vmid ' . $server->vmid . ': ' . $e->getMessage();
                }
            }
        }

        return $result;
    }

    /** Orphan VMs only (no customer, not an admin VM). */
    private function orphanQuery()
    {
        return Server::query()->where(function ($q) {
            $q->where(function ($inner) {
                $inner->whereNull('service_id')->where('status', '!=', 'admin');
            })->orWhere('status', 'orphan');
        })->whereNull('service_id');
    }

    /**
     * Scan the active clusters (or only $clusterId) for QEMU VMs that are not tracked in
     * ext_virtpanel_servers and import them as orphan servers.
     *
     * @return array{imported: int, skipped: int, errors: array<string>}
     */
    public function discover(bool $includeRemoved = false, ?int $clusterId = null): array
    {
        $result = ['imported' => 0, 'skipped' => 0, 'errors' => [], 'ips' => 0, 'removed' => 0, 'updated' => 0];

        // VMs an admin removed from the panel on purpose stay hidden unless asked for.
        if ($includeRemoved) {
            $this->clearIgnored($clusterId);
        }

        // Drop orphan rows whose VM was deleted on Proxmox first, so a reused VMID is picked up as a new VM.
        $sync = $this->syncWithProxmox($clusterId);
        $result['removed'] = $sync['removed'];
        $result['updated'] = $sync['updated'];
        $result['errors'] = array_merge($result['errors'], $sync['errors']);

        $ignored = $this->ignored();

        $clusters = Cluster::where('active', true)
            ->when($clusterId, fn ($q) => $q->where('id', $clusterId))
            ->get();

        foreach ($clusters as $cluster) {
            try {
                $vms = (new ProxmoxApiClient($cluster))->clusterResources('vm');
            } catch (Exception $e) {
                $result['errors'][] = $cluster->name . ': ' . $e->getMessage();

                continue;
            }

            $trackedVmids = Server::where('cluster_id', $cluster->id)->pluck('vmid')->all();

            foreach ($vms as $vm) {
                if (($vm['type'] ?? '') !== 'qemu') {
                    continue;
                }

                $vmid = (int) ($vm['vmid'] ?? 0);
                if ($vmid <= 0 || in_array($vmid, $trackedVmids, true)) {
                    continue;
                }

                if (in_array($cluster->id . ':' . $vmid, $ignored, true)) {
                    $result['skipped']++;

                    continue;
                }

                // Skip templates.
                if (!empty($vm['template'])) {
                    continue;
                }

                $node = $vm['node'] ?? 'unknown';
                $hostname = $this->hostname($cluster, $node, $vmid) ?? ('orphan-' . $vmid);

                try {
                    $server = Server::create([
                        'service_id' => null,
                        'cluster_id' => $cluster->id,
                        'node' => $node,
                        'vmid' => $vmid,
                        'template_id' => null,
                        'hostname' => $hostname,
                        'username' => 'root',
                        'status' => 'orphan',
                        'ips' => null,
                    ]);
                    $result['imported']++;

                    // The VM's IPs go to IP Storage right away (best effort).
                    try {
                        $detected = $this->detectIps($server);
                        $result['ips'] += $detected['linked'] + $detected['created'];
                    } catch (\Throwable $e) {
                        report($e);
                    }
                } catch (Exception $e) {
                    $result['errors'][] = $cluster->name . '/vmid ' . $vmid . ': ' . $e->getMessage();
                }
            }
        }

        return $result;
    }

    /**
     * Read the IPs an orphan VM really uses (cloud-init ipconfigN, plus the guest agent when it is
     * on) and put them into IP Storage assigned to this VM:
     *  - an IP that is already stored (in a pool or not) and free → marked as used by this VM;
     *  - an IP that is not stored anywhere → created "not in pool", with the VM's own MAC;
     *  - an IP used by another VM → counted as a conflict, left alone.
     * Nothing is changed on Proxmox, and the firewall is not touched.
     *
     * @return array{found: int, linked: int, created: int, conflicts: int, mac_differs: int}
     */
    public function detectIps(Server $server): array
    {
        $result = ['found' => 0, 'linked' => 0, 'created' => 0, 'conflicts' => 0, 'mac_differs' => 0];

        $vm = new VmService($server);
        $config = $vm->getConfig();
        $found = [];

        // 1) cloud-init: ipconfig0 → net0, ipconfig1 → net1 …
        foreach ($config as $key => $value) {
            if (!is_string($value) || !preg_match('/^ipconfig(\d+)$/', $key, $m)) {
                continue;
            }

            $index = (int) $m[1];
            $net = $config['net' . $index] ?? null;
            $mac = NicService::parse(is_string($net) ? $net : null)['mac'] ?? null;

            foreach (['ip' => 'gw', 'ip6' => 'gw6'] as $ipKey => $gwKey) {
                if (!preg_match('/(?:^|,)' . $ipKey . '=([^,\/]+)/', $value, $ip) || !filter_var($ip[1], FILTER_VALIDATE_IP)) {
                    continue; // dhcp / auto / empty
                }

                $gateway = preg_match('/(?:^|,)' . $gwKey . '=([^,]+)/', $value, $gw) ? $gw[1] : null;
                $found[$ip[1]] ??= ['gateway' => $gateway, 'mac' => $mac, 'nic' => $index];
            }
        }

        // 2) guest agent: what the VM really has. Public IPs and IPs we already know only —
        //    private ones are usually Docker / VPN interfaces inside the guest.
        try {
            $agent = (string) ($config['agent'] ?? '');

            if ($agent !== '' && ($agent[0] === '1' || str_contains($agent, 'enabled=1'))) {
                foreach ($vm->guestIps() as $iface) {
                    if (strtolower((string) $iface['name']) === 'lo') {
                        continue;
                    }

                    foreach ($iface['addresses'] as $a) {
                        $addr = (string) ($a['address'] ?? '');

                        if (!filter_var($addr, FILTER_VALIDATE_IP) || isset($found[$addr])
                            || str_starts_with($addr, '127.') || str_starts_with($addr, '169.254.')
                            || $addr === '::1' || str_starts_with(strtolower($addr), 'fe80:')) {
                            continue;
                        }

                        $public = filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

                        if ($public || IpAddress::where('address', $addr)->exists()) {
                            $found[$addr] = ['gateway' => null, 'mac' => $iface['mac'] ?: null, 'nic' => null];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        foreach ($found as $address => $info) {
            $result['found']++;

            $mac = IpAddress::normalizeMac($info['mac']);
            if ($mac !== null && !preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $mac)) {
                $mac = null;
            }

            $rows = IpAddress::where('address', $address)->get();
            $row = $rows->firstWhere('assigned_server_id', $server->id) ?? $rows->first(fn (IpAddress $r) => $r->assigned_server_id === null);

            if ($rows->isNotEmpty() && !$row) {
                $result['conflicts']++;

                continue;
            }

            if ($row) {
                $update = ['assigned_server_id' => $server->id, 'nic_index' => $info['nic']];

                if (empty($row->mac) && $mac !== null && !MacService::isTaken($mac, $address)) {
                    $update['mac'] = $mac;
                } elseif ($mac !== null && !empty($row->mac) && strcasecmp($row->mac, $mac) !== 0) {
                    $result['mac_differs']++;
                }

                if (empty($row->gateway) && !empty($info['gateway'])) {
                    $update['gateway'] = $info['gateway'];
                }

                $row->update($update);
                $result['linked']++;

                continue;
            }

            IpAddress::create([
                'ip_pool_id' => null,
                'address' => $address,
                'gateway' => $info['gateway'],
                // The VM's own MAC when it is free to use, otherwise the model hook generates one.
                'mac' => $mac !== null && !MacService::isTaken($mac, $address) ? $mac : null,
                'assigned_server_id' => $server->id,
                'reserved' => false,
                'nic_index' => $info['nic'],
                'source' => 'orphan',
                'note' => 'Detected on orphan VM ' . $server->hostname,
            ]);
            $result['created']++;
        }

        $this->refreshSnapshot($server);

        return $result;
    }

    /** One-line summary of a detectIps() result for notifications. */
    public static function describe(array $r): string
    {
        if ($r['found'] === 0) {
            return 'No IP found in the VM config (no cloud-init IP and the guest agent is off or the VM is stopped).';
        }

        $text = $r['found'] . ' IP(s) found: ' . $r['linked'] . ' matched with stored IPs, ' . $r['created'] . ' added to IP Storage (not in a pool)';

        if ($r['conflicts'] > 0) {
            $text .= ', ' . $r['conflicts'] . ' already used by another VM';
        }
        if ($r['mac_differs'] > 0) {
            $text .= '. ' . $r['mac_differs'] . ' stored MAC(s) differ from the MAC the VM really uses';
        }

        return $text . '.';
    }

    /** Update the cached `ips` list of the server. Unlike syncIpsSnapshot() this never touches the firewall. */
    private function refreshSnapshot(Server $server): void
    {
        $server->update([
            'ips' => $server->ipAddresses()->with('pool')->get()->map(fn (IpAddress $ip) => [
                'id' => $ip->id,
                'address' => $ip->address,
                'gateway' => $ip->gateway ?? $ip->pool?->gateway,
                'netmask' => $ip->pool?->netmask,
                'type' => $ip->isIpv4() ? 'ipv4' : 'ipv6',
            ])->values()->all(),
        ]);
    }

    /**
     * Remove an orphan from the panel only. The VM itself is NOT touched on
     * Proxmox (no stop, no destroy, no disk or backup removal) — only the local
     * VirtPanel record goes away. The VM is remembered so "Discover orphans"
     * does not bring it straight back.
     *
     * @throws Exception when the server belongs to a customer or is an admin VM
     */
    public function forget(Server $server): void
    {
        if ($server->service_id !== null || $server->isAdmin() || !$server->isOrphan()) {
            throw new Exception('Only orphan VMs can be removed from the panel this way.');
        }

        DB::transaction(function () use ($server) {
            // The VM keeps running with its IPs: never let them look free (a duplicate IP breaks both VMs).
            IpAddress::where('assigned_server_id', $server->id)->update([
                'reserved' => true,
                'nic_index' => null,
                'is_extra' => false,
                'note' => 'Still used by removed VM ' . $server->hostname . ' (VMID ' . $server->vmid . ') — check before freeing',
            ]);

            $ignored = $this->ignored();
            $ignored[] = $server->cluster_id . ':' . $server->vmid;
            Setting::set('ignored_orphans', json_encode(array_values(array_unique($ignored))));

            // Frees any IP still marked as used by this record (FK is nullOnDelete).
            $server->delete();
        });

        Log::info('VirtPanel: orphan removed from panel (VM left untouched on Proxmox)', [
            'server_id' => $server->id,
            'cluster_id' => $server->cluster_id,
            'vmid' => $server->vmid,
        ]);
    }

    /**
     * "clusterId:vmid" pairs hidden from orphan discovery.
     *
     * @return array<int, string>
     */
    public function ignored(): array
    {
        $decoded = json_decode((string) Setting::get('ignored_orphans', '[]'), true);

        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    /** Un-hide removed VMs: all of them, or only those of one cluster. */
    public function clearIgnored(?int $clusterId = null): void
    {
        if (!$clusterId) {
            Setting::set('ignored_orphans', '[]');

            return;
        }

        $keep = array_values(array_filter(
            $this->ignored(),
            fn (string $pair) => !str_starts_with($pair, $clusterId . ':')
        ));

        Setting::set('ignored_orphans', json_encode($keep));
    }

    /**
     * Assign an orphan server to a user/product, creating the Service link.
     *
     * @throws Exception
     */
    public function transfer(Server $server, User $user, Product $product, ?array $properties = null, ?array $billing = null): Service
    {
        if ($server->service_id !== null || (!$server->isOrphan() && !$server->isAdmin())) {
            throw new Exception('This server already belongs to a customer.');
        }

        return DB::transaction(function () use ($server, $user, $product, $properties, $billing) {
            // Billing currency chosen by the admin; the shop default only when none was given.
            $currency = strtoupper(trim((string) ($billing['currency_code'] ?? ''))) ?: config('settings.currency', 'USD');

            $planId = !empty($billing['plan_id']) ? (int) $billing['plan_id'] : null;

            // No price typed in → take the plan's own price in the chosen currency.
            $price = isset($billing['price']) && $billing['price'] !== ''
                ? (float) $billing['price']
                : (float) ($this->planPrice($planId, $currency) ?? 0);

            $service = Service::create([
                'user_id' => $user->id,
                'product_id' => $product->id,
                'status' => 'active',
                'currency_code' => $currency,
                'price' => $price,
                'quantity' => 1,
                // Without a plan the customer's service page has no billing cycle to show.
                'plan_id' => !empty($billing['plan_id']) ? (int) $billing['plan_id'] : null,
                'expires_at' => !empty($billing['expires_at']) ? $billing['expires_at'] : null,
            ]);

            $server->update([
                'service_id' => $service->id,
                'status' => 'active',
            ]);

            $map = [
                'virtpanel_server_id' => ['VirtPanel Server ID', $server->id],
                'virtpanel_vmid' => ['VirtPanel VMID', $server->vmid],
                'virtpanel_node' => ['VirtPanel Node', $server->node],
                'virtpanel_cluster_id' => ['VirtPanel Cluster ID', $server->cluster_id],
            ];

            foreach ($map as $key => [$name, $value]) {
                $service->properties()->updateOrCreate(['key' => $key], ['name' => $name, 'value' => (string) $value]);
            }

            if ($properties !== null) {
                foreach ($properties as $key => $value) {
                    $service->properties()->updateOrCreate(['key' => $key], ['name' => $key, 'value' => (string) $value]);
                }
            }

            return $service;
        });
    }

    /**
     * Price of a billing plan in one currency, or null when the plan has no price in it
     * (or the lookup is not possible on this Paymenter version).
     */
    public function planPrice(?int $planId, string $currency): ?float
    {
        if (!$planId || $currency === '') {
            return null;
        }

        try {
            $plan = \App\Models\Plan::with('prices')->find($planId);
            $row = $plan?->prices?->first(fn ($p) => strtoupper((string) $p->currency_code) === strtoupper($currency));

            return $row !== null && $row->price !== null ? (float) $row->price : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Move a server that already belongs to a customer to another customer account.
     * The Paymenter service (billing, renewals, client-area access) follows the new owner.
     * Invoices that were already issued stay with the previous owner.
     *
     * @throws Exception
     */
    public function reassign(Server $server, User $newOwner): Service
    {
        $service = $server->service;

        if (!$service) {
            throw new Exception('This server has no service yet. Transfer it with a product instead.');
        }

        if ((int) $service->user_id === (int) $newOwner->id) {
            throw new Exception('This account already owns the server.');
        }

        return DB::transaction(function () use ($service, $newOwner, $server) {
            $previous = $service->user_id;

            $service->update(['user_id' => $newOwner->id]);

            Log::info('VirtPanel: server ownership transferred', [
                'server_id' => $server->id,
                'service_id' => $service->id,
                'from_user_id' => $previous,
                'to_user_id' => $newOwner->id,
            ]);

            return $service->refresh();
        });
    }

    private function hostname(Cluster $cluster, string $node, int $vmid): ?string
    {
        try {
            $config = (new ProxmoxApiClient($cluster))->get("/nodes/{$node}/qemu/{$vmid}/config", [], 5);
        } catch (Exception) {
            return null;
        }

        return $config['name'] ?? $config['hostname'] ?? null;
    }
}
