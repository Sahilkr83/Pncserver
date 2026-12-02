<?php

namespace Paymenter\Extensions\Servers\ProxTree\Listeners;

use App\Events\Invoice\Paid;
use App\Models\Service;
use Paymenter\Extensions\Servers\ProxTree\Jobs\SyncExpiryJob;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Throwable;

class ExtendOnInvoicePaid
{
    /**
     * Renewals never call the server extension — core only bumps expires_at.
     * Extend the proxy instance expiry on the control plane to match.
     */
    public function handle(Paid $event): void
    {
        try {
            $invoice = $event->invoice->loadMissing('items');

            foreach ($invoice->items as $item) {
                if ($item->reference_type !== Service::class) {
                    continue;
                }

                $service = Service::with('product.server', 'properties')->find($item->reference_id);

                if (!$service || $service->product?->server?->extension !== 'ProxTree') {
                    continue;
                }

                if (ProxTreeProvisioner::instances($service) === []) {
                    // First payment: instances don't exist yet — CreateJob handles those.
                    continue;
                }

                SyncExpiryJob::dispatch($service->id);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
