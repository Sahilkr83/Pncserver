<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

class IpPoolMigrationService
{
    /**
     * Preview what would be migrated.
     *
     * @return array{assigned: Collection<int, IpAddress>, free_count: int, conflicts: Collection<int, string>}
     */
    public function preview(IpPool $source, IpPool $destination): array
    {
        $this->assertCompatible($source, $destination);

        $assigned = $source->addresses()->whereNotNull('assigned_server_id')->with('server')->get();
        $conflicts = $assigned
            ->filter(fn (IpAddress $ip) => $destination->addresses()->where('address', $ip->address)->exists())
            ->map(fn (IpAddress $ip) => $ip->address);

        return [
            'assigned' => $assigned,
            'free_count' => $source->addresses()->whereNull('assigned_server_id')->count(),
            'conflicts' => $conflicts,
        ];
    }

    /**
     * Migrate every assigned address from $source to $destination.
     *
     * For each assigned address:
     * - create the same address in the destination pool (preserve MAC, rdns, note, reserved flag),
     * - re-assign it to the same server,
     * - delete the source address,
     * - update the server's cached ips JSON,
     * - update the VM's cloud-init config so the guest picks up the new pool
     *   gateway/netmask/DNS on next boot or reinstall.
     *
     * Free (unassigned) addresses in the source pool are left untouched.
     *
     * @return array{migrated: int, failed: array<int, string>}
     *
     * @throws Exception on incompatible pools
     */
    public function migrate(IpPool $source, IpPool $destination): array
    {
        $this->assertCompatible($source, $destination);

        $assigned = $source->addresses()->whereNotNull('assigned_server_id')->with('server')->get();
        $migrated = 0;
        $failed = [];

        foreach ($assigned as $oldAddress) {
            try {
                DB::transaction(function () use ($oldAddress, $destination, &$migrated) {
                    $server = $oldAddress->server;

                    // Create destination address with the same IP + metadata
                    $newAddress = IpAddress::create([
                        'ip_pool_id' => $destination->id,
                        'address' => $oldAddress->address,
                        'gateway' => $oldAddress->gateway ?? $destination->gateway,
                        'mac' => $oldAddress->mac,
                        'rdns' => $oldAddress->rdns,
                        'ovh_managed' => $oldAddress->ovh_managed,
                        'assigned_server_id' => $oldAddress->assigned_server_id,
                        'reserved' => $oldAddress->reserved,
                        'note' => $oldAddress->note,
                    ]);

                    // Detach old (without triggering OVH release — we keep MAC/rdns)
                    $oldAddress->update(['assigned_server_id' => null]);
                    $oldAddress->delete();

                    if ($server) {
                        $server->syncIpsSnapshot();
                        $this->updateCloudInit($server, $destination);
                    }

                    $migrated++;
                });
            } catch (Exception $e) {
                $failed[] = $oldAddress->address . ': ' . $e->getMessage();
            }
        }

        return ['migrated' => $migrated, 'failed' => $failed];
    }

    /**
     * Rebuild net0 + ipconfig0 from the server's currently assigned addresses
     * and the destination pool's network settings, then push to PVE.
     */
    private function updateCloudInit(Server $server, IpPool $pool): void
    {
        $addresses = $server->ipAddresses()->with('pool')->get();

        if ($addresses->isEmpty()) {
            return;
        }

        $vm = new VmService($server);
        $config = $vm->getConfig();
        $templateCloudinit = $server->template?->cloudinit ?? false;

        // Keep the existing net0 model/bridge unless the destination pool says otherwise
        $net0 = $config['net0'] ?? 'virtio,bridge=vmbr0';
        $mac = $addresses->first(fn (IpAddress $ip) => $ip->isIpv4() && !empty($ip->mac))?->mac;

        $parts = explode(',', $net0);
        $model = $parts[0] ?? 'virtio';

        $net = $model . ($mac ? '=' . $mac : '') . ',bridge=' . $pool->bridge;
        if ($pool->vlan) {
            $net .= ',tag=' . $pool->vlan;
        }
        if ($pool->mtu) {
            $net .= ',mtu=' . $pool->mtu;
        }
        if ($pool->firewall) {
            $net .= ',firewall=1';
        }

        $params = ['net0' => $net];

        if ($templateCloudinit) {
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
                $params['ipconfig0'] = implode(',', $ipconfig);
            }

            $dns = $pool->dnsServers();
            if ($dns !== []) {
                $params['nameserver'] = implode(' ', $dns);
            }
        }

        $vm->updateConfig($params);
    }

    private function assertCompatible(IpPool $source, IpPool $destination): void
    {
        if ($source->id === $destination->id) {
            throw new Exception('Source and destination pool cannot be the same');
        }

        if ($source->cluster_id !== $destination->cluster_id) {
            throw new Exception('Source and destination pool must belong to the same cluster');
        }

        if (!$destination->enabled) {
            throw new Exception('Destination pool is disabled');
        }
    }
}
