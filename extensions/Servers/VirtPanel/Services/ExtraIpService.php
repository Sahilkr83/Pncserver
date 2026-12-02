<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Exception;
use Illuminate\Support\Collection;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Throwable;

/**
 * Multiple IPs per VPS.
 *
 * Every address beyond the primary one gets its own virtual NIC (net1, net2, …)
 * with its own cloud-init ipconfigN — the layout OVH virtual MACs need, and a
 * perfectly valid one on plain bridged networks. The primary pair (first IPv4 +
 * first IPv6) stays on net0 exactly as before.
 *
 * Extends ProvisioningService to reuse its pool locking, OVH purchase and vMAC
 * helpers.
 */
class ExtraIpService extends ProvisioningService
{
    /**
     * "nic" (apply extra addresses to the VM config) or "record" (bookkeeping only).
     */
    public function mode(): string
    {
        return (string) Setting::get('extra_ip_mode', 'nic') === 'record' ? 'record' : 'nic';
    }

    /**
     * Max total addresses for this server (product setting `max_ips`); 0 = unlimited.
     */
    public function limit(array $settings): int
    {
        return max(0, (int) ($settings['max_ips'] ?? 0));
    }

    /**
     * @throws Exception when adding $adding more addresses would exceed the product limit
     */
    public function assertWithinLimit(Server $server, array $settings, int $adding = 1): void
    {
        $limit = $this->limit($settings);

        if ($limit > 0 && $server->ipAddresses()->count() + $adding > $limit) {
            throw new Exception('This plan allows at most ' . $limit . ' IP addresses per server.');
        }
    }

    /**
     * Pick free pool addresses and attach them (customer purchase / upgrade flow).
     *
     * @return Collection<int, IpAddress>
     *
     * @throws Exception when the pools cannot satisfy the request
     */
    public function addFromPool(Server $server, int $ipv4, int $ipv6, array $settings = []): Collection
    {
        if ($ipv4 + $ipv6 <= 0) {
            return collect();
        }

        $this->assertWithinLimit($server, $settings, $ipv4 + $ipv6);

        $node = $server->cluster->nodes()->where('name', $server->node)->first();
        $addresses = $this->allocateIps($server, $ipv4, $ipv6, $node);

        try {
            if ($node) {
                $this->ensureOvhMacs($node, $addresses);
            }

            foreach ($addresses as $address) {
                $address->update(['is_extra' => true, 'nic_index' => null]);
            }

            $server->syncIpsSnapshot();

            foreach ($addresses as $address) {
                $this->applyToVm($server, $address->fresh('pool'));
            }
        } catch (Throwable $e) {
            // Keep the pool consistent: a failed OVH vMAC / config write returns the addresses.
            foreach ($addresses as $address) {
                try {
                    $this->detachFromVm($server, $address->fresh());
                } catch (Throwable) {
                    // best effort
                }
            }
            $this->releaseIps($addresses);
            $server->syncIpsSnapshot();

            throw $e;
        }

        return $addresses;
    }

    /**
     * Attach one specific, already-chosen free address (admin action).
     */
    public function attachSpecific(Server $server, IpAddress $address, array $settings = []): void
    {
        $this->assertWithinLimit($server, $settings);

        $node = $server->cluster->nodes()->where('name', $server->node)->first();

        $address->update(['assigned_server_id' => $server->id, 'is_extra' => true, 'nic_index' => null]);

        try {
            if ($node && $address->isIpv4()) {
                $this->ensureOvhMacs($node, collect([$address]));
            }

            $server->syncIpsSnapshot();
            $this->applyToVm($server, $address->fresh('pool'));
        } catch (Throwable $e) {
            $server->unassignAddress($address->fresh());

            throw $e;
        }
    }

    /**
     * Remove an extra address: drop its NIC, release it to the pool.
     */
    public function release(Server $server, IpAddress $address): void
    {
        if ($address->assigned_server_id !== $server->id) {
            return;
        }

        $this->detachFromVm($server, $address);
        $server->unassignAddress($address);
        $address->update(['nic_index' => null, 'is_extra' => false]);
    }

    /**
     * Make the VM config carry one additional address (extra NIC + cloud-init).
     * No-op in "record" mode, for the primary NIC and for addresses already applied.
     */
    public function applyToVm(Server $server, IpAddress $address): void
    {
        if ($this->mode() === 'record' || $address->nic_index !== null) {
            return;
        }

        // The first address of a family is that family's primary: it lives on net0 and
        // is applied by cloud-init at (re)install time, exactly like before.
        $others = $server->ipAddresses()->where('id', '!=', $address->id)->get()
            ->filter(fn (IpAddress $ip) => $address->isIpv4() ? $ip->isIpv4() : $ip->isIpv6());

        if ($others->isEmpty()) {
            $address->update(['nic_index' => 0]);
            $server->syncAntiSpoof();

            return;
        }

        $vm = new VmService($server);
        $config = $vm->getConfig();

        $primary = NicService::parse(is_string($config['net0'] ?? null) ? $config['net0'] : null);
        if (!$primary) {
            throw new Exception('The VM has no net0 interface to copy settings from');
        }

        $index = NicService::nextIndex($config);
        $pool = $address->pool;

        $options = [];
        $options['bridge'] = $pool->bridge ?? ($primary['options']['bridge'] ?? 'vmbr0');
        if ($pool?->vlan) {
            $options['tag'] = (string) $pool->vlan;
        } elseif (isset($primary['options']['tag']) && !$pool) {
            $options['tag'] = $primary['options']['tag'];
        }
        if ($pool?->mtu) {
            $options['mtu'] = (string) $pool->mtu;
        }
        if (!empty($primary['options']['rate'])) {
            $options['rate'] = $primary['options']['rate'];
        }
        if ($pool?->firewall || !empty($primary['options']['firewall'])) {
            $options['firewall'] = '1';
        }

        MacService::ensure($address);

        $update = ['net' . $index => NicService::build([
            'model' => $primary['model'],
            'mac' => $address->isIpv4() && !empty($address->mac) ? $address->mac : null,
            'options' => $options,
        ])];

        if ($server->template?->cloudinit) {
            $update['ipconfig' . $index] = $this->ipconfigFor($address, $primary, $config);
        }

        $vm->updateConfig($update);

        $address->update(['nic_index' => $index]);

        // The ipfilter ipset is per NIC: re-pin all of them.
        $server->syncAntiSpoof();
    }

    /**
     * Remove the NIC an address lives on.
     */
    public function detachFromVm(Server $server, IpAddress $address): void
    {
        if ($address->nic_index === null || (int) $address->nic_index === 0) {
            return;
        }

        $index = (int) $address->nic_index;

        try {
            (new VmService($server))->updateConfig(['delete' => 'net' . $index . ',ipconfig' . $index]);
        } catch (Throwable $e) {
            // The VM may already be gone or the key absent — releasing the IP must still work.
            report($e);
        }
    }

    /**
     * Apply extras while a VM is being (re)built: every address beyond the first
     * IPv4 and first IPv6 gets a NIC. Called from cloneAndConfigure().
     *
     * @param  Collection<int, IpAddress>  $addresses
     */
    public function applyProvisionExtras(Server $server, Collection $addresses): void
    {
        if ($this->mode() === 'record') {
            return;
        }

        $firstV4 = $addresses->first(fn (IpAddress $ip) => $ip->isIpv4());
        $firstV6 = $addresses->first(fn (IpAddress $ip) => $ip->isIpv6());

        foreach ($addresses as $address) {
            if ($address->id === $firstV4?->id || $address->id === $firstV6?->id) {
                $address->update(['nic_index' => 0]);

                continue;
            }

            // A rebuilt VM has no extra NICs yet
            $address->update(['nic_index' => null]);
            $this->applyToVm($server, $address->fresh('pool'));
        }
    }

    /**
     * cloud-init ipconfigN value for one extra address. A gateway is only set when
     * the address's gateway differs from the primary one, so the guest keeps a
     * single default route in the common same-subnet case.
     */
    private function ipconfigFor(IpAddress $address, array $primary, array $config): string
    {
        $gateway = $address->gateway ?? $address->pool?->gateway;
        $primaryGateway = null;

        if (is_string($config['ipconfig0'] ?? null) && preg_match($address->isIpv4() ? '/gw=([^,]+)/' : '/gw6=([^,]+)/', $config['ipconfig0'], $m)) {
            $primaryGateway = $m[1];
        }

        $withGateway = $gateway && $gateway !== $primaryGateway;

        if ($address->isIpv4()) {
            $prefix = $address->pool?->prefix() ?? 24;

            return 'ip=' . $address->address . '/' . $prefix . ($withGateway ? ',gw=' . $gateway : '');
        }

        $prefix = $address->pool?->netmask ? $address->pool->prefix() : 64;

        return 'ip6=' . $address->address . '/' . $prefix . ($withGateway ? ',gw6=' . $gateway : '');
    }

    /**
     * Grow the server's address count to the numbers the (upgraded) product or
     * configurable option asks for. It only ever adds addresses: lowering an
     * option never removes an IP on its own (releasing one is a deliberate act —
     * from the Network tab when enabled, or by an administrator).
     *
     * @return array{added: int}
     */
    public function syncToCounts(Server $server, int $wantV4, int $wantV6, array $settings): array
    {
        $result = ['added' => 0];

        foreach (['ipv4' => $wantV4, 'ipv6' => $wantV6] as $family => $want) {
            $current = $server->ipAddresses()->get()->filter(fn (IpAddress $ip) => $family === 'ipv4' ? $ip->isIpv4() : $ip->isIpv6());
            $diff = $want - $current->count();

            if ($diff > 0) {
                $added = $this->addFromPool($server, $family === 'ipv4' ? $diff : 0, $family === 'ipv6' ? $diff : 0, $settings);
                $result['added'] += $added->count();
            }
        }

        return $result;
    }

    /**
     * Pool ids that currently have free addresses left (used by the admin dashboard).
     */
    public static function poolStock(): Collection
    {
        return IpPool::with('node')->get()->map(fn (IpPool $pool) => [
            'id' => $pool->id,
            'name' => $pool->name,
            'free' => $pool->freeAddressesCount(),
            'total' => $pool->addresses()->count(),
            'enabled' => (bool) $pool->enabled,
        ]);
    }
}
