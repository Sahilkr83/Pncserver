<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Models\Service;
use Exception;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpAddress;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Node;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\FirewallService;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\OvhVmacService;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\VmService;

class Network extends Component
{
    use Concerns\ThrottlesActions;

    public bool $loaded = false;

    /** Assigned addresses (local DB, with pool context + OVH bookkeeping). */
    public array $addresses = [];

    /** Parsed net0 config from PVE (model/mac/bridge/vlan/rate/firewall). */
    public ?array $nic = null;

    /** Live interfaces reported by the QEMU guest agent. */
    public array $guestInterfaces = [];

    public bool $agentRunning = false;

    /** Anti-spoof state from the VM firewall options (null = could not read). */
    public ?array $antiSpoof = null;

    /** Cluster feature gate for reverse-DNS management (default off).
     * Locked — ovhAddress() trusts this flag, so the client must not flip it. */
    #[Locked]
    public bool $rdnsAllowed = false;

    /** Address the rDNS modal is open for (null = modal closed). */
    public ?int $rdnsAddressId = null;

    public string $rdnsHostname = '';

    public function mount(Service $service): void
    {
        parent::mount($service);

        if (!$this->server->cluster->feature('network_view')) {
            abort(404);
        }

        $this->rdnsAllowed = $this->server->cluster->feature('rdns', false);
    }

    /**
     * wire:init loader — keeps PVE calls out of the render path.
     */
    public function load(): void
    {
        $vm = new VmService($this->server);

        $this->loadAddresses();

        try {
            $config = $vm->getConfig();
            $this->nic = $this->parseNic($config['net0'] ?? null);
        } catch (Exception $e) {
            report($e);
            $this->nic = null;
        }

        try {
            $status = $vm->status();
            $this->agentRunning = (bool) ($status['agent'] ?? false);
        } catch (Exception $e) {
            report($e);
            $this->agentRunning = false;
        }

        $this->guestInterfaces = $this->agentRunning ? $vm->guestIps() : [];

        try {
            $options = (new FirewallService($this->server))->options();
            $this->antiSpoof = [
                'enabled' => (bool) ($options['enable'] ?? false),
                'ipfilter' => (bool) ($options['ipfilter'] ?? false),
                'macfilter' => (bool) ($options['macfilter'] ?? true),
            ];
        } catch (Exception $e) {
            report($e);
            $this->antiSpoof = null;
        }

        $this->loaded = true;
    }

    public function openReverseModal(int $addressId): void
    {
        $address = $this->ovhAddress($addressId);

        $this->rdnsAddressId = $address->id;
        $this->rdnsHostname = $address->rdns ?? '';
        $this->resetErrorBag('rdnsHostname');
    }

    public function cancelReverseModal(): void
    {
        $this->rdnsAddressId = null;
        $this->rdnsHostname = '';
    }

    public function saveReverse(): void
    {
        $address = $this->ovhAddress($this->rdnsAddressId);

        $this->throttle('rdns', 6, 60);

        $this->validate([
            'rdnsHostname' => ['required', 'string', 'max:253', 'regex:/^([a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]{2,63}\.?$/'],
        ], [], ['rdnsHostname' => __('proxmoxve::manage.network_rdns_hostname')]);

        try {
            (new OvhVmacService)->setReverse($address, $this->ovhNode(), trim($this->rdnsHostname));
        } catch (Exception $e) {
            $this->fail($e, 'update the reverse DNS');

            return;
        }

        $this->loadAddresses();
        $this->cancelReverseModal();

        $this->notify(__('proxmoxve::manage.network_rdns_saved'));
    }

    public function removeReverse(int $addressId): void
    {
        $address = $this->ovhAddress($addressId);

        $this->throttle('rdns', 6, 60);

        try {
            (new OvhVmacService)->removeReverse($address, $this->ovhNode());
        } catch (Exception $e) {
            $this->fail($e, 'remove the reverse DNS');

            return;
        }

        $this->loadAddresses();

        $this->notify(__('proxmoxve::manage.network_rdns_removed'));
    }

    /**
     * The assigned, OVH-managed address the rDNS actions may touch — the
     * feature gate and ownership are (re-)enforced here so crafted Livewire
     * calls cannot reach OVH for foreign or non-OVH addresses.
     *
     * @throws DisplayException
     */
    private function ovhAddress(?int $addressId): IpAddress
    {
        if (!$this->rdnsAllowed) {
            throw new DisplayException(__('proxmoxve::manage.network_rdns_not_allowed'));
        }

        $address = $addressId !== null
            ? $this->server->ipAddresses()->where('ovh_managed', true)->find($addressId)
            : null;

        if (!$address) {
            throw new DisplayException(__('proxmoxve::manage.network_rdns_not_ovh'));
        }

        return $address;
    }

    /**
     * The cluster node this server runs on, with its OVH binding.
     *
     * @throws DisplayException when the node is not OVH-enabled
     */
    private function ovhNode(): Node
    {
        $node = Node::where('cluster_id', $this->server->cluster_id)
            ->where('name', $this->server->node)
            ->first();

        if (!$node || !$node->hasOvh()) {
            throw new DisplayException(__('proxmoxve::manage.network_rdns_not_ovh'));
        }

        return $node;
    }

    /**
     * Refresh the address list (called on load and after every rDNS change).
     */
    private function loadAddresses(): void
    {
        $this->addresses = $this->server->ipAddresses()->with('pool')->get()
            ->map(fn (IpAddress $ip) => [
                'id' => $ip->id,
                'address' => $ip->address,
                'cidr' => $ip->cidr(),
                'gateway' => $ip->gateway ?? $ip->pool?->gateway,
                'pool' => $ip->pool?->name,
                'type' => $ip->isIpv4() ? 'ipv4' : 'ipv6',
                'primary' => $ip->address === $this->server->primaryIpv4() || $ip->address === $this->server->primaryIpv6(),
                'mac' => $ip->mac,
                'rdns' => $ip->rdns,
                'ovh_managed' => (bool) $ip->ovh_managed,
            ])->all();
    }

    /**
     * Parse a net0 config string ("virtio=BC:24:11:…,bridge=vmbr0,tag=100,rate=25")
     * into display fields.
     */
    private function parseNic(?string $net): ?array
    {
        if (!$net || !str_contains($net, '=')) {
            return null;
        }

        [$model, $mac] = explode('=', $net, 2);
        $parts = ['model' => $model, 'mac' => strtok($mac, ',')];

        foreach (explode(',', $net) as $piece) {
            if (str_contains($piece, '=')) {
                [$key, $value] = explode('=', $piece, 2);
                $parts[$key] = $value;
            }
        }

        return [
            'model' => $parts['model'] ?? null,
            'mac' => $parts['mac'] ?? null,
            'bridge' => $parts['bridge'] ?? null,
            'vlan' => $parts['tag'] ?? null,
            'rate' => $parts['rate'] ?? null,
            'firewall' => (bool) ($parts['firewall'] ?? false),
        ];
    }

    public function render()
    {
        return $this->page('network', __('proxmoxve::proxmoxve.network'));
    }
}
