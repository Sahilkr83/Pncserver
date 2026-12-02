<?php

namespace Paymenter\Extensions\Servers\ProxTree\Jobs;

use App\Models\Server;
use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\Notifier;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeLog;
use Throwable;

/**
 * Every 10 minutes, only for servers with the setting `down_alerts` on (off by
 * default): checks the live status of every proxy that is supposed to be running.
 * After 2 failed checks in a row the customer gets ONE plain e-mail (at most one
 * per service per hour); when the proxy answers again a short "back online"
 * mail follows. Read-only: nothing is restarted, suspended or changed. If the
 * cache is unavailable the job does nothing, so nobody is ever mailed twice.
 */
class ProxyDownAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 170;

    private const FAILS_BEFORE_ALERT = 2;

    private const MAX_PER_RUN = 300;

    public function handle(): void
    {
        foreach (Server::where('extension', 'ProxTree')->get() as $server) {
            $flag = Notifier::settingsFor($server)['down_alerts'] ?? false;
            if (!($flag === true || $flag === 1 || in_array(strtolower(trim((string) $flag)), ['1', 'true', 'on', 'yes'], true))) {
                continue;
            }

            try {
                $this->checkServer($server);
            } catch (Throwable $e) {
                SafeLog::warning('ProxTree: down-alert run failed for server ' . $server->id . ': ' . $e->getMessage());
            }
        }
    }

    private function checkServer(Server $server): void
    {
        $client = ControlPlaneClient::forServer($server)->withTimeout(6);
        $started = microtime(true);
        $checked = 0;

        $listed = $client->allProxies()['instances'] ?? [];
        \Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner::healStoredIps($listed);

        foreach ($listed as $instance) {
            $id = (string) ($instance['id'] ?? '');
            $state = strtolower((string) ($instance['status'] ?? ''));
            if ($id === '' || in_array($state, ['suspended', 'stopped', 'expired', 'deleted', 'terminated', 'removed', 'failed'], true)) {
                continue;
            }
            if ($checked >= self::MAX_PER_RUN || (microtime(true) - $started) > 120) {
                break;
            }
            $checked++;

            try {
                $live = $client->proxyStatus($id)['live'] ?? null;
                $up = is_array($live) && ($live['reachable'] ?? false);
            } catch (Throwable $e) {
                $up = false;
            }

            $this->record($id, $up);
        }
    }

    private function record(string $instanceId, bool $up): void
    {
        try {
            $failKey = 'proxtree_down_fails_' . $instanceId;
            $mailKey = 'proxtree_down_mailed_' . $instanceId;

            if ($up) {
                $wasMailed = Cache::pull($mailKey);
                Cache::forget($failKey);
                if ($wasMailed) {
                    $this->mail($instanceId, false);
                }

                return;
            }

            $fails = (int) Cache::get($failKey, 0) + 1;
            Cache::put($failKey, $fails, now()->addDay());

            if ($fails >= self::FAILS_BEFORE_ALERT && !Cache::has($mailKey) && $this->mail($instanceId, true)) {
                Cache::put($mailKey, 1, now()->addDays(7));
            }
        } catch (Throwable $e) {
            // cache problem: do nothing rather than risk duplicate mails
        }
    }

    private function mail(string $instanceId, bool $down): bool
    {
        $serviceId = ProxTreeProvisioner::serviceIdForInstance($instanceId);
        $service = $serviceId ? Service::with('product', 'user')->find($serviceId) : null;
        if (!$service || !$service->user || $service->status !== Service::STATUS_ACTIVE) {
            return $down ? false : true;
        }

        if ($down && !Cache::add('proxtree_down_mail_svc_' . $service->id, 1, now()->addHour())) {
            return false; // already mailed this service within the hour; retry next run
        }

        $name = $service->product->name ?? 'proxy';
        $link = route('proxtree.services.index', $service);

        Notifier::user(
            $service->user,
            $down ? "A proxy in your {$name} service is not responding" : "Your {$name} proxy is back online",
            $down
                ? "One of the proxies in your {$name} service has not answered our checks for about 20 minutes."
                    . "\n\nWe are looking at it on our side. You can check its status or press Test in your proxy dashboard: {$link}"
                    . "\n\nIf it does not come back soon, please open a support ticket."
                : "The proxy that was not responding in your {$name} service is working again. Dashboard: {$link}",
        );

        return true;
    }
}
