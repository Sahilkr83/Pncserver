<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpRotationRequest;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

class IpRotationService
{
    /**
     * Create a rotation request for each selected IP address.
     * One active (pending) request per IP is allowed at a time.
     *
     * @param  User  $user
     * @param  array<int>  $ipAddressIds
     *
     * @throws Exception when an IP already has a pending request or does not belong to the server
     */
    public function request(Server $server, $user, array $ipAddressIds): Collection
    {
        $ipAddressIds = array_unique(array_filter(array_map('intval', $ipAddressIds)));

        if ($ipAddressIds === []) {
            throw new Exception('No IP addresses selected for rotation.');
        }

        $addresses = $server->ipAddresses()->whereIn('id', $ipAddressIds)->get();

        if ($addresses->count() !== count($ipAddressIds)) {
            throw new Exception('One or more selected IPs do not belong to this server.');
        }

        $existingPending = IpRotationRequest::whereIn('ip_address_id', $ipAddressIds)
            ->where('status', 'pending')
            ->pluck('ip_address_id')
            ->all();

        if ($existingPending !== []) {
            throw new Exception('Some selected IPs already have a pending rotation request.');
        }

        $now = now();
        $rows = $addresses->map(fn (IpAddress $ip) => [
            'server_id' => $server->id,
            'user_id' => $user->id,
            'ip_address_id' => $ip->id,
            'old_ip' => $ip->address,
            'status' => 'pending',
            'requested_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        IpRotationRequest::insert($rows);

        return IpRotationRequest::where('server_id', $server->id)
            ->where('user_id', $user->id)
            ->whereIn('ip_address_id', $ipAddressIds)
            ->where('status', 'pending')
            ->get();
    }

    /**
     * Cancel pending requests created by the user for this server.
     */
    public function cancel(Server $server, $user, array $requestIds): int
    {
        return IpRotationRequest::where('server_id', $server->id)
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->whereIn('id', array_map('intval', $requestIds))
            ->update([
                'status' => 'cancelled',
                'resolved_at' => now(),
            ]);
    }

    /**
     * Approve pending requests by assigning replacement IPs from the chosen pool.
     *
     * @param  Collection<int, IpRotationRequest>  $requests
     * @param  array<int, int>  $replacements  [request_id => new_ip_address_id]
     *
     * @throws Exception on missing free IPs, mismatched pool, or PVE failure
     */
    public function approve(Collection $requests, IpPool $pool, array $replacements): array
    {
        $requests = $requests->keyBy('id');
        $result = ['updated' => 0, 'errors' => []];

        DB::transaction(function () use ($requests, $pool, $replacements, &$result) {
            $wantedCount = count($replacements);

            $freeIps = IpAddress::where('ip_pool_id', $pool->id)
                ->whereNull('assigned_server_id')
                ->where('reserved', false)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($freeIps->count() < $wantedCount) {
                throw new Exception('Not enough free IP addresses in the selected pool (' . $freeIps->count() . ' free, ' . $wantedCount . ' needed).');
            }

            foreach ($replacements as $requestId => $newIpId) {
                $request = $requests->get((int) $requestId);
                $newIp = $freeIps->get((int) $newIpId);

                if (!$request || !$request->isPending()) {
                    $result['errors'][] = 'Request #' . $requestId . ' is no longer pending.';

                    continue;
                }

                if (!$newIp) {
                    $result['errors'][] = 'Replacement IP for request #' . $requestId . ' is no longer free.';

                    continue;
                }

                // Each replacement is its own savepoint: a failure mid-swap
                // rolls that request back completely instead of leaving the
                // address detached but the row still pending.
                try {
                    DB::transaction(fn () => $this->applyReplacement($request, $newIp, $pool));
                    $result['updated']++;
                } catch (Exception $e) {
                    $result['errors'][] = $request->old_ip . ': ' . $e->getMessage();
                }
            }
        });

        return $result;
    }

    /**
     * Deny pending requests.
     */
    public function deny(Collection $requests, ?string $notes = null): int
    {
        return $requests->where('status', 'pending')->each(function (IpRotationRequest $request) use ($notes) {
            $request->update([
                'status' => 'denied',
                'admin_notes' => $notes,
                'resolved_at' => now(),
            ]);
        })->count();
    }

    /**
     * Execute the swap: detach old IP, attach new IP, update PVE cloud-init.
     */
    private function applyReplacement(IpRotationRequest $request, IpAddress $newIp, IpPool $pool): void
    {
        $server = $request->server;
        $oldIp = $request->ipAddress;

        if ((int) $newIp->ip_pool_id !== (int) $pool->id) {
            throw new Exception('Selected replacement IP does not belong to the chosen pool.');
        }

        // The replacement must stay in the same address family: swapping an
        // IPv4 for an IPv6 silently strips the guest of its routable v4 address.
        if ($newIp->isIpv4() !== $oldIp->isIpv4()) {
            throw new Exception(
                'Replacement IP must be an ' . ($oldIp->isIpv4() ? 'IPv4' : 'IPv6')
                . ' address to match ' . $oldIp->address . '.'
            );
        }

        if ($newIp->assigned_server_id !== null || $newIp->reserved) {
            throw new Exception('Replacement IP ' . $newIp->address . ' is no longer available.');
        }

        $server->unassignAddress($oldIp);
        $server->assignAddress($newIp);

        // Push updated net0/ipconfig0 to Proxmox so the guest learns the new address
        // on next boot or reinstall.
        $addresses = $server->ipAddresses()->with('pool')->get();
        MacService::ensureMany($addresses);
        $vm = new VmService($server);
        $config = $vm->getConfig();

        $net0 = $config['net0'] ?? 'virtio,bridge=' . ($pool->bridge ?? 'vmbr0');
        $mac = $addresses->first(fn (IpAddress $ip) => $ip->isIpv4() && !empty($ip->mac))?->mac;

        $parts = explode(',', $net0);
        $model = $parts[0] ?? 'virtio';

        $net = $model . ($mac ? '=' . $mac : '') . ',bridge=' . ($pool->bridge ?? 'vmbr0');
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

        $templateCloudinit = $server->template?->cloudinit ?? false;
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

        $request->update([
            'status' => 'approved',
            'new_ip_address_id' => $newIp->id,
            'new_ip' => $newIp->address,
            'ip_pool_id' => $pool->id,
            'resolved_at' => now(),
        ]);
    }
}
