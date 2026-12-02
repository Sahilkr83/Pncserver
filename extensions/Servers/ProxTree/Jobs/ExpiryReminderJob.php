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
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\ProxTree\Services\Notifier;
use Throwable;

/**
 * Daily 09:00. Only for servers with the setting `expiry_reminders` enabled.
 * One plain e-mail per service per threshold (7 days, 3 days) per expiry date.
 * It never renews, suspends or terminates anything: lifecycle stays with
 * Paymenter's own billing.
 */
class ExpiryReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    private const THRESHOLDS_DAYS = [3, 7];

    public function handle(): void
    {
        foreach (Server::where('extension', 'ProxTree')->get() as $server) {
            $flag = Notifier::settingsFor($server)['expiry_reminders'] ?? false;
            if (!($flag === true || $flag === 1 || in_array(strtolower((string) $flag), ['1', 'true', 'on', 'yes'], true))) {
                continue;
            }

            Service::where('status', Service::STATUS_ACTIVE)
                ->whereNotNull('expires_at')
                ->whereBetween('expires_at', [now(), now()->addDays(max(self::THRESHOLDS_DAYS))])
                ->whereIn('product_id', Product::where('server_id', $server->id)->select('id'))
                ->with('product', 'user')
                ->chunkById(100, function ($services) {
                    foreach ($services as $service) {
                        try {
                            $this->remind($service);
                        } catch (Throwable $e) {
                            report($e);
                        }
                    }
                });
        }
    }

    private function remind(Service $service): void
    {
        $hoursLeft = now()->diffInHours($service->expires_at, false);
        $threshold = null;
        foreach (self::THRESHOLDS_DAYS as $days) { // ascending: smallest matching window wins
            if ($hoursLeft <= $days * 24) {
                $threshold = $days;
                break;
            }
        }
        if ($threshold === null || !$service->user) {
            return;
        }

        // Once per service + threshold + expiry date. Cache down => skip (no duplicate mails).
        try {
            $key = 'proxtree_expiry_rem_' . $service->id . '_' . $threshold . '_' . $service->expires_at->timestamp;
            if (!Cache::add($key, 1, now()->addDays(60))) {
                return;
            }
        } catch (Throwable $e) {
            return;
        }

        Notifier::user(
            $service->user,
            'Your proxy service expires on ' . $service->expires_at->toFormattedDateString(),
            'Your ' . ($service->product->name ?? 'proxy') . " service expires on {$service->expires_at->toDayDateTimeString()} (in about {$threshold} days or less)."
                . "\n\nIf you have already paid the renewal invoice you can ignore this message. Otherwise please pay it before the expiry date to keep your proxies running."
                . "\n\nManage your proxies: " . route('proxtree.services.index', $service),
        );
    }
}
