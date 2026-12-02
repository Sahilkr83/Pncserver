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
use Paymenter\Extensions\Servers\ProxTree\Services\Notifier;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeCache;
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

    private const CURSOR_KEY = 'proxtree_reconcile_cursor';

    /** Services without an expiry (one-time plans) are kept alive in 30-day steps. */
    private const NO_EXPIRY_STEP_DAYS = 30;

    private const NO_EXPIRY_RENEW_WITHIN_DAYS = 7;

    public function handle(): void
    {
        $serverIds = Server::where('extension', 'ProxTree')->pluck('id');

        if ($serverIds->isEmpty()) {
            return;
        }

        $startedAt = microtime(true);

        // Resumable: when the time budget runs out the next run continues after the
        // last service handled, so services at the end of the list are never starved
        // by a slow control plane. A full pass resets the cursor to the start.
        $cursor = (int) SafeCache::get(self::CURSOR_KEY, 0);
        $lastId = $cursor;
        $completed = true;

        Service::where('status', Service::STATUS_ACTIVE)
            ->where('id', '>', $cursor)
            ->whereIn('product_id', Product::whereIn('server_id', $serverIds)->select('id'))
            ->with('product.server', 'properties')
            ->chunkById(50, function ($services) use ($startedAt, &$lastId, &$completed) {
                foreach ($services as $service) {
                    if (microtime(true) - $startedAt > self::TIME_BUDGET) {
                        $completed = false;

                        return false;
                    }

                    $this->reconcile($service);
                    $lastId = $service->id;
                }
            });

        SafeCache::put(self::CURSOR_KEY, $completed ? 0 : $lastId, now()->addDay());
    }

    private function reconcile(Service $service): void
    {
        $instances = ProxTreeProvisioner::instances($service);
        if ($instances === []) {
            return;
        }

        try {
            $client = ProxTreeProvisioner::clientFor($service);
        } catch (Throwable $e) {
            SafeLog::warning('ProxTree: reconcile skipped service ' . $service->id . ': ' . $e->getMessage());

            return;
        }

        // One list call per service instead of one status call per instance.
        try {
            $remote = collect($client->proxies(['external_ref' => ProxTreeProvisioner::externalRef($service)])['instances'] ?? [])
                ->keyBy('id');
        } catch (Throwable $e) {
            SafeLog::warning('ProxTree: reconcile list failed for service ' . $service->id . ': ' . $e->getMessage());

            return;
        }

        foreach ($instances as $instance) {
            $fresh = $remote->get($instance['id'] ?? '');

            if (!$fresh) {
                // Drift: active locally, gone remotely. Never auto-reprovision.
                SafeLog::error('ProxTree drift: instance ' . $instance['id'] . ' of active service ' . $service->id . ' no longer exists on the control plane');
                Notifier::admin(
                    $service->product->server,
                    'Proxy instance missing on control plane',
                    'Service #' . $service->id . ' is active in Paymenter but its proxy instance ' . $instance['id']
                        . ' no longer exists on the control plane. It is not re-provisioned automatically — please investigate.',
                    'drift-' . $instance['id'],
                    86400,
                );

                continue;
            }

            $remoteExpiry = $fresh['expires_at'] ?? null;
            if (!$remoteExpiry) {
                continue;
            }

            try {
                if ($service->expires_at) {
                    // The control plane holds the service expiry PLUS the grace days.
                    $expected = ProxTreeProvisioner::cpExpiry($service);
                    if ($expected->isPast()) {
                        continue;
                    }

                    $drift = abs((int) Carbon::parse($remoteExpiry)->diffInSeconds($expected, false));
                    if ($drift > 300) {
                        $client->extend($instance['id'], $expected->toRfc3339String());
                        SafeLog::info('ProxTree: re-extended instance ' . $instance['id'] . ' of service ' . $service->id . ' (expiry drift ' . $drift . 's)');
                    }

                    continue;
                }

                // No expiry in Paymenter (one-time / lifetime plan) but the control
                // plane always needs one: keep the instance alive, otherwise it would
                // be swept 30 days after provisioning.
                if (Carbon::parse($remoteExpiry)->lt(now()->addDays(self::NO_EXPIRY_RENEW_WITHIN_DAYS))) {
                    $client->extend($instance['id'], now()->addDays(self::NO_EXPIRY_STEP_DAYS)->toRfc3339String());
                    SafeLog::info('ProxTree: kept instance ' . $instance['id'] . ' of service ' . $service->id . ' alive (no expiry set in Paymenter)');
                }
            } catch (ControlPlaneException $e) {
                SafeLog::warning('ProxTree: reconcile expiry update failed for instance ' . $instance['id'] . ': ' . $e->getMessage());
            }
        }
    }
}
