<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use App\Models\Service;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Throwable;

/**
 * Keeps the VirtPanel server status in step with the Paymenter service.
 *
 * Paymenter only calls unsuspendServer() from its own Unsuspend button. When an
 * admin sets the service status to Active by hand, or extends the expiry date,
 * only the service row changes — the VirtPanel server stayed "suspended" and the
 * customer kept seeing the suspended screen. This class releases such a server.
 *
 * Holds placed by DDoS auto-protect or the traffic limit are NOT touched here:
 * the service is "active" during those, and they have their own release buttons.
 */
class SuspensionSync
{
    /**
     * Service model "updated" listener: status just became active.
     */
    public function onServiceUpdated(Service $service): void
    {
        if (!$service->wasChanged('status') || $service->status !== 'active') {
            return;
        }

        $this->release($service);
    }

    /**
     * True when the service's VPS is suspended by the service itself
     * (not by a DDoS / traffic hold).
     */
    public function isServiceSuspended(Service $service): bool
    {
        $server = Server::where('service_id', $service->id)->first();

        return $server !== null
            && $server->status === 'suspended'
            && !in_array($server->meta('suspended_by'), ['ddos', 'traffic'], true);
    }

    /**
     * Boot the VPS again and mark it active. Returns true when something changed.
     */
    public function release(Service $service): bool
    {
        $server = Server::where('service_id', $service->id)->first();

        if (!$server || $server->status !== 'suspended') {
            return false;
        }

        if (in_array($server->meta('suspended_by'), ['ddos', 'traffic'], true)) {
            return false;
        }

        try {
            (new VmService($server))->powerAsync('start');
        } catch (Throwable $e) {
            // Already running, or the node is unreachable: do not leave the
            // customer stuck on the suspended screen — they can still start it.
            logger()->warning('VirtPanel: unsuspend start failed for server #' . $server->id . ' — ' . $e->getMessage());
        }

        $server->update(['status' => 'active']);
        $server->setMeta(['suspended_by' => null, 'expected' => 'running', 'down_count' => 0]);

        return true;
    }

    /**
     * Safety net for the monitor: any server still suspended while its service
     * is active (e.g. the status was changed without model events).
     */
    public function reconcile(): int
    {
        $count = 0;

        Server::query()
            ->where('status', 'suspended')
            ->whereNotNull('service_id')
            ->where('updated_at', '<', now()->subMinutes(2))
            ->get()
            ->each(function (Server $server) use (&$count) {
                try {
                    $service = Service::find($server->service_id);

                    if ($service && $service->status === 'active' && $this->release($service)) {
                        $count++;
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            });

        return $count;
    }
}
