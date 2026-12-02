<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Services\Adapters;

use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Service;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\Trial;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Throwable;

/**
 * ProxTree (proxy plans) adapter.
 *
 * terminateServer() deletes every stored proxy instance on the control plane
 * (a 404 counts as already gone) and clears the stored properties.
 * Verification asks the control plane for each captured instance id and
 * accepts only an explicit 404 as proof of deletion.
 */
class ProxTreeAdapter implements TrialAdapter
{
    public function key(): string
    {
        return 'proxtree';
    }

    public function label(): string
    {
        return 'ProxTree (Proxy)';
    }

    public function capabilities(): array
    {
        return ['create' => true, 'suspend' => true, 'delete' => true, 'verify_deletion' => true, 'status' => true];
    }

    public function supportsProduct(Product $product): bool
    {
        return class_exists(ProxTreeProvisioner::class) && $product->server?->extension === 'ProxTree';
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
        $ids = array_values(array_filter(array_column(ProxTreeProvisioner::instances($service), 'id')));

        return $ids ? ['instance_ids' => $ids] : [];
    }

    public function delete(Trial $trial, Service $service): void
    {
        // terminate() treats 404 as success, so a repeat call is harmless.
        ExtensionHelper::terminateServer($service);
    }

    public function verifyDeleted(Trial $trial, Service $service, array $refs): ?bool
    {
        $ids = $refs['instance_ids'] ?? [];
        if (!$ids) {
            return null; // nothing captured: cannot prove anything
        }

        try {
            $client = ProxTreeProvisioner::clientFor($service);
        } catch (Throwable $e) {
            return null;
        }

        $allGone = true;
        foreach ($ids as $id) {
            try {
                $client->proxyStatus($id);

                return false; // control plane still returns it
            } catch (ControlPlaneException $e) {
                if (!$e->isNotFound()) {
                    $allGone = false; // error other than 404: unknown
                }
            } catch (Throwable $e) {
                $allGone = false;
            }
        }

        return $allGone ? true : null;
    }

    public function status(Trial $trial, Service $service): ?string
    {
        $ids = $this->captureRefs($trial, $service)['instance_ids'] ?? [];
        if (!$ids) {
            return null;
        }

        try {
            $data = ProxTreeProvisioner::clientFor($service)->proxyStatus($ids[0]);

            return $data['status'] ?? null;
        } catch (Throwable $e) {
            return null;
        }
    }
}
