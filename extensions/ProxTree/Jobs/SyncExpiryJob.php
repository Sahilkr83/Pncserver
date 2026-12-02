<?php

namespace Paymenter\Extensions\Servers\ProxTree\Jobs;

use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeLog;
use Throwable;

class SyncExpiryJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public int $serviceId) {}

    public function uniqueId(): string
    {
        return 'proxtree-sync-expiry-' . $this->serviceId;
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(): void
    {
        $service = Service::with('product.server', 'properties')->find($this->serviceId);

        if (!$service || $service->product?->server?->extension !== 'ProxTree') {
            return;
        }

        if (ProxTreeProvisioner::instances($service) === []) {
            return;
        }

        // The control plane requires a future expires_at; expired services are swept there.
        if (!$service->expires_at || $service->expires_at->isPast()) {
            return;
        }

        ProxTreeProvisioner::extend($service);
    }

    public function failed(?Throwable $exception): void
    {
        SafeLog::error('ProxTree: expiry sync failed permanently for service ' . $this->serviceId . ($exception ? ': ' . $exception->getMessage() : ''));
    }
}
