<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Exception;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

/**
 * "Detect from clusters": read every running cluster and put the IPs (and the MAC each VM really
 * uses) of ALL its VMs into IP Storage — customer VMs, orphan VMs and VMs the panel does not track.
 *
 * Read-only on Proxmox: only the VM config (cloud-init ipconfigN + netN MAC) and, when the guest
 * agent is on, the guest's own interfaces are read. Nothing is changed on any VM or firewall.
 *
 * What happens with every IP found:
 *  - VM tracked by the panel: the IP is linked to that VM (created in IP Storage if it is unknown);
 *  - VM not tracked by the panel: the IP is created in IP Storage "not in pool" and RESERVED, and an
 *    IP that sits free in a pool is reserved too, so it is never handed to a second VM (duplicate IP);
 *  - an IP already used by another VM is counted as a conflict and left alone;
 *  - the stored MAC is never overwritten: the MAC found on the VM is saved next to it, so differences show.
 */
class ClusterIpScanService
{
    /**
     * @return array{clusters: int, vms: int, found: int, created: int, updated: int, protected: int, conflicts: int, mac_differs: int, no_ip: int, errors: array<int, string>}
     */
    public function scan(?Cluster $only = null): array
    {
        $result = [
            'clusters' => 0, 'vms' => 0, 'found' => 0, 'created' => 0, 'updated' => 0,
            'protected' => 0, 'conflicts' => 0, 'mac_differs' => 0, 'no_ip' => 0, 'errors' => [],
        ];

        $clusters = $only ? collect([$only]) : Cluster::where('active', true)->get();

        foreach ($clusters as $cluster) {
            try {
                $api = new ProxmoxApiClient($cluster);
                $vms = $api->clusterResources('vm');
            } catch (Exception $e) {
                $result['errors'][] = $cluster->name . ': ' . $e->getMessage();

                continue;
            }

            $result['clusters']++;
            $tracked = Server::where('cluster_id', $cluster->id)->get()->keyBy('vmid');

            foreach ($vms as $vm) {
                $vmid = (int) ($vm['vmid'] ?? 0);

                if (($vm['type'] ?? '') !== 'qemu' || $vmid <= 0 || !empty($vm['template']) || empty($vm['node'])) {
                    continue;
                }

                $result['vms']++;
                $node = (string) $vm['node'];

                try {
                    $config = $api->get("/nodes/{$node}/qemu/{$vmid}/config", [], null, true) ?? [];
                } catch (Exception $e) {
                    $result['errors'][] = $cluster->name . '/' . $vmid . ': ' . $e->getMessage();

                    continue;
                }

                $found = $this->fromConfig($config);

                if (($vm['status'] ?? '') === 'running') {
                    $found = $this->addGuestIps($api, $node, $vmid, $config, $found);
                }

                if ($found === []) {
                    $result['no_ip']++;

                    continue;
                }

                $name = (string) ($vm['name'] ?? $config['name'] ?? ('vm-' . $vmid));
                $server = $tracked->get($vmid);

                foreach ($found as $address => $info) {
                    $result['found']++;
                    $this->store($result, $cluster, $vmid, $name, $server, (string) $address, $info);
                }

                if ($server) {
                    $this->refreshSnapshot($server);
                }
            }
        }

        return $result;
    }

    /**
     * "Scan" / "Scan all IPs": look again at the IPs that are ALREADY in IP Storage and bring their data up to date.
     * Nothing is added to IP Storage and nothing is changed on Proxmox (read-only).
     *
     *  - IP found on a VM: the VM, cluster, VMID and the VM's real MAC are saved. An IP used by a VM the panel does
     *    not manage is reserved so it is never given out twice (same rules as the full scan).
     *  - IP that was found on a VM before and that VM no longer exists: the VM link is removed. If the scan itself
     *    had reserved the IP (not managed by the panel, not assigned to a customer VM) it is set free again.
     *  - A VM that still exists but whose IP cannot be read now (guest agent off, DHCP) is left untouched and counted
     *    as "unconfirmed" — nothing is freed on a guess. A cluster that cannot be read changes nothing either.
     *
     * @param  iterable<IpAddress>  $ips
     * @return array{checked: int, clusters: int, vms: int, found: int, created: int, updated: int, protected: int, conflicts: int, mac_differs: int, freed: int, cleared: int, unconfirmed: int, errors: array<int, string>}
     */
    public function refresh(iterable $ips): array
    {
        $rows = collect($ips)->filter(fn ($row) => $row instanceof IpAddress)->values();

        $result = [
            'checked' => $rows->count(), 'clusters' => 0, 'vms' => 0, 'found' => 0, 'created' => 0, 'updated' => 0,
            'protected' => 0, 'conflicts' => 0, 'mac_differs' => 0, 'freed' => 0, 'cleared' => 0, 'unconfirmed' => 0, 'errors' => [],
        ];

        if ($rows->isEmpty()) {
            return $result;
        }

        // One IP: look at the VM it was last seen on (or that it is assigned to) first — one VM instead of the whole cluster.
        if ($rows->count() === 1 && $this->refreshQuick($rows->first(), $result)) {
            return $result;
        }

        $wanted = $rows->mapWithKeys(fn (IpAddress $row) => [$this->normalize($row->address) => true])->all();
        $seen = [];
        $vmExists = [];
        $clusterOk = [];

        foreach (Cluster::where('active', true)->get() as $cluster) {
            try {
                $api = new ProxmoxApiClient($cluster);
                $vms = $api->clusterResources('vm');
            } catch (Exception $e) {
                $result['errors'][] = $cluster->name . ': ' . $e->getMessage();

                continue;
            }

            $result['clusters']++;
            $clusterOk[$cluster->id] = true;
            $tracked = Server::where('cluster_id', $cluster->id)->get()->keyBy('vmid');

            foreach ($vms as $vm) {
                $vmid = (int) ($vm['vmid'] ?? 0);

                if (($vm['type'] ?? '') !== 'qemu' || $vmid <= 0 || !empty($vm['template']) || empty($vm['node'])) {
                    continue;
                }

                $vmExists[$cluster->id . ':' . $vmid] = true;
                $result['vms']++;

                try {
                    [$found, $config] = $this->readVm($api, $vm);
                } catch (Exception $e) {
                    $result['errors'][] = $cluster->name . '/' . $vmid . ': ' . $e->getMessage();

                    continue;
                }

                $mine = array_intersect_key($found, $wanted);

                if ($mine === []) {
                    continue;
                }

                $name = (string) ($vm['name'] ?? $config['name'] ?? ('vm-' . $vmid));
                $server = $tracked->get($vmid);

                foreach ($mine as $address => $info) {
                    $result['found']++;
                    $seen[(string) $address] = true;
                    $this->store($result, $cluster, $vmid, $name, $server, (string) $address, $info);
                }

                if ($server) {
                    $this->refreshSnapshot($server);
                }
            }
        }

        foreach ($rows as $row) {
            if (isset($seen[$this->normalize($row->address)])) {
                continue;
            }

            // Never seen on a VM: nothing to bring up to date.
            if (empty($row->detected_cluster_id) || empty($row->detected_vmid)) {
                continue;
            }

            $clusterId = (int) $row->detected_cluster_id;

            // Cluster not readable, or the VM is still there but its IP cannot be read now: keep everything as it is.
            if (empty($clusterOk[$clusterId]) || isset($vmExists[$clusterId . ':' . (int) $row->detected_vmid])) {
                $result['unconfirmed']++;

                continue;
            }

            // The VM is gone.
            $update = ['detected_cluster_id' => null, 'detected_vmid' => null, 'detected_vm' => null, 'detected_mac' => null, 'detected_at' => null];

            if ($row->assigned_server_id === null && $row->reserved && $this->isScanNote($row->note)) {
                $update['reserved'] = false;
                $update['note'] = null;
                $result['freed']++;
            } else {
                $result['cleared']++;
            }

            $row->update($update);
        }

        return $result;
    }

    /** One-line summary of a refresh for notifications. */
    public static function describeRefresh(array $r): string
    {
        if ($r['clusters'] === 0) {
            return 'No cluster could be read, nothing was changed.';
        }

        $parts = [$r['checked'] . ' IP(s) checked', $r['found'] . ' found on a VM'];

        if ($r['protected'] > 0) {
            $parts[] = $r['protected'] . ' reserved (used by a VM outside the panel)';
        }
        if ($r['freed'] > 0) {
            $parts[] = $r['freed'] . ' set free again (their VM is gone)';
        }
        if ($r['cleared'] > 0) {
            $parts[] = $r['cleared'] . ' VM link removed (their VM is gone)';
        }
        if ($r['conflicts'] > 0) {
            $parts[] = $r['conflicts'] . ' used by another VM (left alone)';
        }
        if ($r['mac_differs'] > 0) {
            $parts[] = $r['mac_differs'] . ' MAC(s) differ from the VM';
        }
        if ($r['unconfirmed'] > 0) {
            $parts[] = $r['unconfirmed'] . ' could not be confirmed (VM still exists, IP not readable — guest agent off?)';
        }

        return implode(', ', $parts) . '.';
    }

    /**
     * Fast path for one IP: read only the VM it was last seen on (or is assigned to).
     * Returns true when the IP was found there and updated; false means "do the full scan".
     */
    private function refreshQuick(IpAddress $ip, array &$result): bool
    {
        $ip->loadMissing('server');

        $clusterId = $ip->detected_cluster_id ?: $ip->server?->cluster_id;
        $vmid = (int) ($ip->detected_vmid ?: $ip->server?->vmid);

        if (!$clusterId || $vmid <= 0) {
            return false;
        }

        $cluster = Cluster::find($clusterId);

        if (!$cluster || !$cluster->active) {
            return false;
        }

        try {
            $api = new ProxmoxApiClient($cluster);
            $vm = collect($api->clusterResources('vm'))->first(
                fn ($row) => (int) ($row['vmid'] ?? 0) === $vmid && ($row['type'] ?? '') === 'qemu' && !empty($row['node'])
            );

            if (!$vm) {
                return false;
            }

            [$found, $config] = $this->readVm($api, $vm);
        } catch (\Throwable) {
            return false;
        }

        $address = $this->normalize($ip->address);

        if (!isset($found[$address])) {
            return false;
        }

        $server = Server::where('cluster_id', $cluster->id)->where('vmid', $vmid)->first();
        $name = (string) ($vm['name'] ?? $config['name'] ?? ('vm-' . $vmid));

        $result['clusters'] = 1;
        $result['vms'] = 1;
        $result['found'] = 1;
        $this->store($result, $cluster, $vmid, $name, $server, $address, $found[$address]);

        if ($server) {
            $this->refreshSnapshot($server);
        }

        return true;
    }

    /**
     * The IPs of one VM (cloud-init + guest agent) and its config. Throws when the config cannot be read.
     *
     * @return array{0: array<string, array{gateway: ?string, mac: ?string, nic: ?int}>, 1: array}
     */
    private function readVm(ProxmoxApiClient $api, array $vm): array
    {
        $vmid = (int) $vm['vmid'];
        $node = (string) $vm['node'];

        $config = $api->get("/nodes/{$node}/qemu/{$vmid}/config", [], null, true) ?? [];
        $found = $this->fromConfig($config);

        if (($vm['status'] ?? '') === 'running') {
            $found = $this->addGuestIps($api, $node, $vmid, $config, $found);
        }

        return [$found, $config];
    }

    /** True for the notes this scan writes itself when it reserves an IP (so a hand-written note is never touched). */
    private function isScanNote(?string $note): bool
    {
        return is_string($note) && (str_starts_with($note, 'In use by ') || str_starts_with($note, 'Found on '));
    }

    /** One-line summary for notifications. */
    public static function describe(array $r): string
    {
        if ($r['clusters'] === 0) {
            return 'No cluster could be read.';
        }

        $text = $r['found'] . ' IP(s) found on ' . $r['vms'] . ' VM(s) in ' . $r['clusters'] . ' cluster(s): '
            . $r['created'] . ' added to IP Storage, ' . $r['updated'] . ' already stored (updated)';

        if ($r['protected'] > 0) {
            $text .= ', ' . $r['protected'] . ' kept from being given out again';
        }
        if ($r['conflicts'] > 0) {
            $text .= ', ' . $r['conflicts'] . ' used by another VM (left alone)';
        }
        if ($r['mac_differs'] > 0) {
            $text .= '. ' . $r['mac_differs'] . ' stored MAC(s) differ from the VM\'s real MAC';
        }
        if ($r['no_ip'] > 0) {
            $text .= '. ' . $r['no_ip'] . ' VM(s) had no readable IP (DHCP, or guest agent off)';
        }

        return $text . '.';
    }

    /**
     * Static cloud-init IPs: ipconfig0 → net0, ipconfig1 → net1 …
     *
     * @return array<string, array{gateway: ?string, mac: ?string, nic: ?int}>
     */
    private function fromConfig(array $config): array
    {
        $found = [];

        foreach ($config as $key => $value) {
            if (!is_string($value) || !preg_match('/^ipconfig(\d+)$/', (string) $key, $m)) {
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
                $address = $this->normalize($ip[1]);
                $found[$address] ??= ['gateway' => $gateway, 'mac' => $mac, 'nic' => $index];
            }
        }

        return $found;
    }

    /**
     * IPs the guest really has (guest agent). Public IPs and IPs already in IP Storage only —
     * private ones are usually Docker / VPN interfaces inside the guest.
     *
     * @param  array<string, array{gateway: ?string, mac: ?string, nic: ?int}>  $found
     * @return array<string, array{gateway: ?string, mac: ?string, nic: ?int}>
     */
    private function addGuestIps(ProxmoxApiClient $api, string $node, int $vmid, array $config, array $found): array
    {
        $agent = (string) ($config['agent'] ?? '');

        if ($agent === '' || !($agent[0] === '1' || str_contains($agent, 'enabled=1'))) {
            return $found;
        }

        try {
            $result = $api->get("/nodes/{$node}/qemu/{$vmid}/agent/network-get-interfaces", [], null, true);
        } catch (\Throwable) {
            return $found; // agent not answering: the config IPs are all we have
        }

        foreach (($result['result'] ?? []) as $iface) {
            $name = strtolower((string) ($iface['name'] ?? ''));
            $mac = (string) ($iface['hardware-address'] ?? '');

            if ($name === 'lo') {
                continue;
            }

            foreach (($iface['ip-addresses'] ?? []) as $a) {
                $addr = (string) ($a['ip-address'] ?? '');

                if (!filter_var($addr, FILTER_VALIDATE_IP) || str_starts_with($addr, '127.') || str_starts_with($addr, '169.254.')
                    || $addr === '::1' || str_starts_with(strtolower($addr), 'fe80:')) {
                    continue;
                }

                $addr = $this->normalize($addr);

                if (isset($found[$addr])) {
                    // Same IP from cloud-init: the guest's own MAC is the real one.
                    $found[$addr]['mac'] = $mac !== '' ? $mac : $found[$addr]['mac'];

                    continue;
                }

                $public = filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

                if ($public || IpAddress::where('address', $addr)->exists()) {
                    $found[$addr] = ['gateway' => null, 'mac' => $mac !== '' ? $mac : null, 'nic' => null];
                }
            }
        }

        return $found;
    }

    /** @param  array{gateway: ?string, mac: ?string, nic: ?int}  $info */
    private function store(array &$result, Cluster $cluster, int $vmid, string $vmName, ?Server $server, string $address, array $info): void
    {
        $mac = IpAddress::normalizeMac($info['mac']);
        if ($mac !== null && !preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $mac)) {
            $mac = null;
        }

        $detected = [
            'detected_cluster_id' => $cluster->id,
            'detected_vmid' => $vmid,
            'detected_vm' => $vmName,
            'detected_mac' => $mac,
            'detected_at' => now(),
        ];

        $rows = IpAddress::where('address', $address)->get();

        if ($server) {
            $row = $rows->firstWhere('assigned_server_id', $server->id) ?? $rows->first(fn (IpAddress $r) => $r->assigned_server_id === null);
        } else {
            // Not a VM of the panel: an IP the panel hands to another VM is a conflict, anything else is just noted.
            $row = $rows->first(fn (IpAddress $r) => $r->assigned_server_id === null) ?? null;
        }

        if ($rows->isNotEmpty() && !$row) {
            $result['conflicts']++;

            return;
        }

        if ($row) {
            $update = $detected;

            if ($server) {
                $update['assigned_server_id'] = $server->id;
                $update['nic_index'] = $info['nic'] ?? $row->nic_index;
            } elseif (!$row->reserved) {
                // A VM outside the panel uses this IP: never give it out a second time.
                $update['reserved'] = true;
                $update['note'] = $row->note ?: 'In use by ' . $vmName . ' (VMID ' . $vmid . ', ' . $cluster->name . ') — not managed by the panel';
                $result['protected']++;
            }

            if (empty($row->mac) && $mac !== null && !MacService::isTaken($mac, $address)) {
                $update['mac'] = $mac;
            }

            if (empty($row->gateway) && !empty($info['gateway'])) {
                $update['gateway'] = $info['gateway'];
            }

            if ($mac !== null && !empty($row->mac) && strcasecmp($row->mac, $mac) !== 0) {
                $result['mac_differs']++;
            }

            $row->update($update);
            $result['updated']++;

            return;
        }

        IpAddress::create($detected + [
            'ip_pool_id' => null,
            'address' => $address,
            'gateway' => $info['gateway'],
            // The VM's own MAC when it is free to use, otherwise the model hook generates one.
            'mac' => $mac !== null && !MacService::isTaken($mac, $address) ? $mac : null,
            'assigned_server_id' => $server?->id,
            'reserved' => $server === null,
            'nic_index' => $server ? $info['nic'] : null,
            'source' => 'cluster',
            'note' => 'Found on ' . $cluster->name . ' · ' . $vmName . ' (VMID ' . $vmid . ')' . ($server ? '' : ' — not managed by the panel'),
        ]);
        $result['created']++;
    }

    /** Keep the cached `ips` list of a tracked server in step. Never touches the firewall. */
    private function refreshSnapshot(Server $server): void
    {
        try {
            $server->update([
                'ips' => $server->ipAddresses()->with('pool')->get()->map(fn (IpAddress $ip) => [
                    'id' => $ip->id,
                    'address' => $ip->address,
                    'gateway' => $ip->gateway ?? $ip->pool?->gateway,
                    'netmask' => $ip->pool?->netmask,
                    'type' => $ip->isIpv4() ? 'ipv4' : 'ipv6',
                ])->values()->all(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function normalize(string $ip): string
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? inet_ntop(inet_pton($ip)) : $ip;
    }
}
