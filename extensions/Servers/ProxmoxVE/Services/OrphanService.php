<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Services;

use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Server;

class OrphanService
{
    /**
     * Scan every active cluster for QEMU VMs that are not tracked in
     * ext_proxmoxve_servers and import them as orphan servers.
     *
     * @return array{imported: int, skipped: int, errors: array<string>}
     */
    public function discover(): array
    {
        $result = ['imported' => 0, 'skipped' => 0, 'errors' => []];

        foreach (Cluster::where('active', true)->get() as $cluster) {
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

                // Skip templates.
                if (!empty($vm['template'])) {
                    continue;
                }

                $node = $vm['node'] ?? 'unknown';
                $hostname = $this->hostname($cluster, $node, $vmid) ?? ('orphan-' . $vmid);

                try {
                    Server::create([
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
                } catch (Exception $e) {
                    $result['errors'][] = $cluster->name . '/vmid ' . $vmid . ': ' . $e->getMessage();
                }
            }
        }

        return $result;
    }

    /**
     * Assign an orphan server to a user/product, creating the Service link.
     *
     * @throws Exception
     */
    public function transfer(Server $server, User $user, \App\Models\Product $product, ?array $properties = null): Service
    {
        if (!$server->isOrphan()) {
            throw new Exception('This server is not an orphan.');
        }

        return DB::transaction(function () use ($server, $user, $product, $properties) {
            $currency = config('settings.currency', 'USD');

            $service = Service::create([
                'user_id' => $user->id,
                'product_id' => $product->id,
                'status' => 'active',
                'currency_code' => $currency,
                'price' => 0,
                'quantity' => 1,
            ]);

            $server->update([
                'service_id' => $service->id,
                'status' => 'active',
            ]);

            $map = [
                'proxmoxve_server_id' => ['ProxmoxVE Server ID', $server->id],
                'proxmoxve_vmid' => ['ProxmoxVE VMID', $server->vmid],
                'proxmoxve_node' => ['ProxmoxVE Node', $server->node],
                'proxmoxve_cluster_id' => ['ProxmoxVE Cluster ID', $server->cluster_id],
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
