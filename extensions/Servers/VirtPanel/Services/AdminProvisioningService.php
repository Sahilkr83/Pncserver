<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Template;

class AdminProvisioningService extends ProvisioningService
{
    /**
     * Create a Proxmox VM directly from the admin panel.
     *
     * The VM has no Paymenter service/product. It is tracked with status
     * 'admin' and consumes per-node stock like any other managed server.
     *
     * @param  array  $data  form payload from the Create VM action
     * @return array{server: Server, password: string}
     *
     * @throws Exception
     */
    public function create(array $data): array
    {
        $cluster = Cluster::where('active', true)->find($data['cluster_id'] ?? null);
        if (!$cluster) {
            throw new Exception('No active Proxmox VE cluster selected');
        }

        $template = Template::where('cluster_id', $cluster->id)
            ->where('enabled', true)
            ->find($data['template_id'] ?? null);

        if (!$template) {
            throw new Exception('No enabled OS template selected on cluster "' . $cluster->name . '"');
        }

        $cores = max(1, (int) ($data['cores'] ?? 1));
        $sockets = max(1, (int) ($data['sockets'] ?? 1));
        $memory = max(128, (int) ($data['memory'] ?? 512));
        $disk = max(1, (int) ($data['disk'] ?? 8));

        $clusterService = new ClusterService($cluster);
        $pinnedNodeName = trim((string) ($data['node'] ?? ''));

        if ($pinnedNodeName !== '') {
            $node = $cluster->nodes()->where('name', $pinnedNodeName)->where('enabled', true)->first();
            if (!$node) {
                throw new Exception('The selected node "' . $pinnedNodeName . '" is not enabled on cluster "' . $cluster->name . '"');
            }
        } else {
            $node = $clusterService->selectNode([
                'cores' => $cores * $sockets,
                'memory' => $memory,
                'disk' => $disk,
            ]);
        }

        $settings = [
            'cluster' => $cluster->id,
            'template' => $template->id,
            'cores' => $cores,
            'sockets' => $sockets,
            'cpu' => $data['cpu'] ?? 'x86-64-v2-AES',
            'cpulimit' => $data['cpulimit'] ?? 0,
            'cpuunits' => $data['cpuunits'] ?? 100,
            'memory' => $memory,
            'balloon' => true,
            'disk' => $disk,
            'nic_model' => $data['nic_model'] ?? 'virtio',
            'ratelimit' => (int) ($data['ratelimit'] ?? 0),
            'ipv4' => max(0, (int) ($data['ipv4'] ?? 0)),
            'ipv6' => max(0, (int) ($data['ipv6'] ?? 0)),
            'autostart' => (bool) ($data['autostart'] ?? false),
            'start_after_create' => (bool) ($data['start_after_create'] ?? true),
        ];

        (new StockService)->assertCanDeploy($settings, $cluster, $node);

        $hostname = $this->sanitizeHostname($data['hostname'] ?? null, 0);
        if ($hostname === 'server-0') {
            $hostname = 'admin-' . strtolower(Str::random(8));
        }

        $password = Str::password(16);

        $vmid = $clusterService->nextVmid();
        $server = null;

        for ($attempt = 0; $attempt < 3 && $server === null; $attempt++) {
            try {
                $server = Server::create([
                    'service_id' => null,
                    'cluster_id' => $cluster->id,
                    'node' => $node->name,
                    'vmid' => $vmid,
                    'template_id' => $template->id,
                    'hostname' => $hostname,
                    'username' => 'root',
                    'status' => 'installing',
                    'ips' => [],
                    'stock_cores' => $cores * $sockets,
                    'stock_memory' => $memory,
                    'stock_disk' => $disk,
                ]);
            } catch (QueryException) {
                $vmid = $clusterService->nextVmid();
            }
        }

        if (!$server) {
            throw new Exception('Could not reserve a unique VMID on cluster "' . $cluster->name . '"');
        }

        $this->provisionServer($server, $settings, $password, $node);

        return [
            'server' => $server->fresh(),
            'password' => $password,
        ];
    }
}
