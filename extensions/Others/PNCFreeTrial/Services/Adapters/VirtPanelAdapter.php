<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Services\Adapters;

use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Service;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\Trial;
use Paymenter\Extensions\Servers\VirtPanel\Exceptions\ProxmoxApiException;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server as VpServer;
use Paymenter\Extensions\Servers\VirtPanel\Services\ProxmoxApiClient;
use Throwable;

/**
 * VirtPanel (Proxmox VE) adapter.
 *
 * Uses VirtPanel's own createServer / suspendServer / terminateServer through
 * ExtensionHelper. terminateServer() stops the VM, deletes it with purge,
 * waits for the Proxmox task, releases its IPs and removes the VirtPanel record.
 *
 * Verification asks Proxmox directly (uncached) whether the VMID still exists.
 */
class VirtPanelAdapter implements TrialAdapter
{
    public function key(): string
    {
        return 'virtpanel';
    }

    public function label(): string
    {
        return 'VirtPanel (Proxmox VPS)';
    }

    public function capabilities(): array
    {
        return ['create' => true, 'suspend' => true, 'delete' => true, 'verify_deletion' => true, 'status' => true];
    }

    public function supportsProduct(Product $product): bool
    {
        return class_exists(VpServer::class) && $product->server?->extension === 'VirtPanel';
    }

    public function create(Trial $trial, Service $service): void
    {
        ExtensionHelper::createServer($service);
    }

    public function suspend(Trial $trial, Service $service): void
    {
        ExtensionHelper::suspendServer($service);
    }

    public function captureRefs(Trial $trial, Service $service): array
    {
        $server = VpServer::where('service_id', $service->id)->first();

        return $server
            ? ['server_id' => $server->id, 'vmid' => (int) $server->vmid, 'node' => (string) $server->node, 'cluster_id' => $server->cluster_id]
            : [];
    }

    public function delete(Trial $trial, Service $service): void
    {
        // Idempotent: if the VirtPanel record is already gone, nothing is destroyed twice.
        if (!VpServer::where('service_id', $service->id)->exists()) {
            return;
        }

        ExtensionHelper::terminateServer($service);
    }

    public function verifyDeleted(Trial $trial, Service $service, array $refs): ?bool
    {
        if (VpServer::where('service_id', $service->id)->exists()) {
            return false;
        }

        // No refs captured means we cannot ask Proxmox: do not claim confirmation.
        if (empty($refs['vmid']) || empty($refs['node']) || empty($refs['cluster_id'])) {
            return null;
        }

        $cluster = Cluster::find($refs['cluster_id']);
        if (!$cluster) {
            return null;
        }

        try {
            $api = new ProxmoxApiClient($cluster);
            $api->get("/nodes/{$refs['node']}/qemu/{$refs['vmid']}/status/current", [], null, true);

            return false; // Proxmox still knows this VMID.
        } catch (ProxmoxApiException $e) {
            // Proxmox answers 404 / "does not exist" for a missing VM. Anything else = unknown.
            if ($e->statusCode === 404 || stripos($e->getMessage(), 'does not exist') !== false) {
                return true;
            }

            return null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function status(Trial $trial, Service $service): ?string
    {
        $refs = $this->captureRefs($trial, $service);
        if (!$refs || !($cluster = Cluster::find($refs['cluster_id']))) {
            return null;
        }

        try {
            $data = (new ProxmoxApiClient($cluster))->get("/nodes/{$refs['node']}/qemu/{$refs['vmid']}/status/current", [], null, true);

            return $data['status'] ?? null;
        } catch (Throwable $e) {
            return null;
        }
    }
}
