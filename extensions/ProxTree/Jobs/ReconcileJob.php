<?php

namespace Paymenter\Extensions\Servers\ProxTree\Jobs;

use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeLog;
use Throwable;

class ReconcileJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    /**
     * Stop starting new work this many seconds in, so a slow/unreachable
     * control plane can never push the job past the queue's retry_after.
     */
    private const TIME_BUDGET = 60;

    public function handle(): void
    {
        $serverIds = Server::where('extension', 'ProxTree')->pluck('id');

        if ($serverIds->isEmpty()) {
            return;
        }

        $startedAt = microtime(true);

        Service::where('status', Service::STATUS_ACTIVE)
            ->whereIn('product_id', Product::whereIn('server_id', $serverIds)->select('id'))
            ->with('product.server', 'properties')
            ->chunkById(50, function ($services) use ($startedAt) {
                foreach ($services as $service) {
                    if (microtime(true) - $startedAt > self::TIME_BUDGET) {
                        return false;
                    }

                    $instances = ProxTreeProvisioner::instances($service);
                    if ($instances === []) {
                        continue;
                    }

                    try {
                        $client = ProxTreeProvisioner::clientFor($service);
                    } catch (Throwable $e) {
                        SafeLog::warning('ProxTree: reconcile skipped service ' . $service->id . ': ' . $e->getMessage());

                        continue;
                    }

                    foreach ($instances as $instance) {
                        try {
                            $status = $client->proxyStatus($instance['id']);

                            $remoteExpiry = $status['instance']['expires_at'] ?? null;
                            if ($remoteExpiry && $service->expires_at && !$service->expires_at->isPast()) {
                                $drift = abs((int) Carbon::parse($remoteExpiry)->diffInSeconds($service->expires_at, false));
                                if ($drift > 300) {
                                    $client->extend($instance['id'], $service->expires_at->toRfc3339String());
                                    SafeLog::info('ProxTree: re-extended instance ' . $instance['id'] . ' of service ' . $service->id . ' (expiry drift ' . $drift . 's)');
                                }
                            }
                        } catch (ControlPlaneException $e) {
                            if ($e->isNotFound()) {
                                // Drift: active locally, gone remotely. Never auto-reprovision.
                                SafeLog::error('ProxTree drift: instance ' . $instance['id'] . ' of active service ' . $service->id . ' no longer exists on the control plane');

                                continue;
                            }
                            SafeLog::warning('ProxTree: reconcile status failed for instance ' . $instance['id'] . ': ' . $e->getMessage());
                        }
                    }
                }
            });
    }
}
