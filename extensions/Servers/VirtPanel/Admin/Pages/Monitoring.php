<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Pages;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource;
use Paymenter\Extensions\Servers\VirtPanel\Models\Alert;
use Paymenter\Extensions\Servers\VirtPanel\Models\DdosEvent;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Paymenter\Extensions\Servers\VirtPanel\Services\AdminNotifier;
use Paymenter\Extensions\Servers\VirtPanel\Services\DdosService;
use Paymenter\Extensions\Servers\VirtPanel\Services\ExtraIpService;
use Paymenter\Extensions\Servers\VirtPanel\Services\MonitorService;
use Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService;
use Throwable;

/**
 * Admin cockpit for the 2.5.0 monitoring suite: health checks, traffic
 * leaderboard, DDoS holds + history, alert log and IP pool stock.
 */
class Monitoring extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|\UnitEnum|null $navigationGroup = 'VirtPanel';

    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Monitoring';

    protected static ?string $title = 'Monitoring';

    protected static ?string $slug = 'virtpanel-monitoring';

    protected string $view = 'virtpanel::admin.monitoring';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && $user->hasPermission('admin.virtpanel.view');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runNow')
                ->label('Run monitor now')
                ->icon('heroicon-o-play')
                ->visible(fn () => $this->canUpdate())
                ->action(function () {
                    $stats = (new MonitorService)->run();

                    Notification::make()
                        ->title($stats['skipped'] ? 'Monitor skipped (disabled or already running)' : 'Monitor finished')
                        ->body($stats['skipped'] ? null : $stats['servers'] . ' servers checked, ' . $stats['errors'] . ' errors, ' . $stats['ddos'] . ' DDoS holds started.')
                        ->color($stats['errors'] > 0 ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }

    private function canUpdate(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && $user->hasPermission('admin.virtpanel.update');
    }

    /**
     * Release a DDoS hold early.
     */
    public function releaseHold(int $serverId): void
    {
        abort_unless($this->canUpdate(), 403);

        $server = Server::findOrFail($serverId);

        if (!$server->isUnderDdosHold()) {
            Notification::make()->title('No hold on this server')->warning()->send();

            return;
        }

        $ok = (new DdosService)->release($server, true);

        Notification::make()->title($ok ? 'Hold released' : 'Release failed — check the logs')->color($ok ? 'success' : 'danger')->send();
    }

    public function resetTraffic(int $serverId): void
    {
        abort_unless($this->canUpdate(), 403);

        (new TrafficService)->reset(Server::findOrFail($serverId));

        Notification::make()->title('Traffic counters reset')->success()->send();
    }

    public function toggleWhitelist(int $serverId): void
    {
        abort_unless($this->canUpdate(), 403);

        $server = Server::findOrFail($serverId);
        $server->update(['ddos_whitelisted' => !$server->ddos_whitelisted]);

        Notification::make()
            ->title($server->ddos_whitelisted ? 'Excluded from DDoS auto-protect' : 'DDoS auto-protect applies again')
            ->success()
            ->send();
    }

    protected function getViewData(): array
    {
        // A missing table / column (migrations not run after an upgrade) must not turn the whole
        // page into a bare 500: show what is wrong and how to fix it instead.
        try {
            return $this->buildViewData();
        } catch (Throwable $e) {
            report($e);

            return ['error' => $e->getMessage(), 'errorClass' => class_basename($e)];
        }
    }

    private function buildViewData(): array
    {
        $traffic = new TrafficService;

        // Heaviest users first; limits resolved per server (admin page, capped at 50).
        $top = Server::query()
            ->whereNotNull('service_id')
            ->orderByRaw('(traffic_in_bytes + traffic_out_bytes) desc')
            ->with(['service.product.settings', 'service.user'])
            ->limit(50)
            ->get()
            ->map(function (Server $server) use ($traffic) {
                $limitGb = $traffic->limitGb($server, $server->effectiveSettings());
                $used = $traffic->used($server);

                return [
                    'server' => $server,
                    'used' => $used,
                    'limitGb' => $limitGb,
                    'percent' => $limitGb > 0 ? round($used / ($limitGb * TrafficService::GIB) * 100, 1) : null,
                    'state' => $server->traffic_state ?: 'ok',
                    'url' => ServerResource::getUrl('view', ['record' => $server->id]),
                ];
            });

        $perNode = Server::query()
            ->whereNotNull('service_id')
            ->selectRaw('node, COUNT(*) as vms, SUM(traffic_in_bytes) as in_b, SUM(traffic_out_bytes) as out_b')
            ->groupBy('node')
            ->orderBy('node')
            ->get();

        $seconds = MonitorService::secondsSinceLastRun();
        $stats = Cache::get(MonitorService::STATS_KEY, []);
        $token = (string) Setting::get('monitor_cron_token', '');

        return [
            'health' => $this->healthChecks($seconds, $stats),
            'cronUrl' => $token !== '' ? url('/virtpanel/monitor/' . $token) : null,
            'holds' => Server::query()->whereIn('ddos_state', ['mitigating', 'review'])->with('service.user')->get(),
            'overLimit' => $top->filter(fn ($row) => $row['percent'] !== null && $row['percent'] >= 100)->values(),
            'top' => $top->take(10)->values(),
            'perNode' => $perNode,
            'events' => DdosEvent::query()->with('server')->latest('id')->limit(15)->get(),
            'alerts' => Alert::query()->with('server')->latest('id')->limit(25)->get(),
            'pools' => ExtraIpService::poolStock(),
            'human' => fn ($bytes) => TrafficService::human($bytes),
            'mode' => $traffic->mode(),
            'canUpdate' => $this->canUpdate(),
        ];
    }

    /**
     * @return Collection<int, array{label: string, level: string, detail: string}>
     */
    private function healthChecks(?int $secondsSinceRun, array $stats): Collection
    {
        $checks = collect();

        if (!(int) Setting::get('monitor_enabled', 1)) {
            $checks->push(['label' => 'Monitor', 'level' => 'warn', 'detail' => 'Disabled in VirtPanel → Settings.']);
        } elseif ($secondsSinceRun === null) {
            $checks->push(['label' => 'Monitor heartbeat', 'level' => 'bad', 'detail' => 'Never ran. Make sure the Paymenter cron (php artisan schedule:run every minute) is installed, or call the cron URL below every minute.']);
        } elseif ($secondsSinceRun > 300) {
            $checks->push(['label' => 'Monitor heartbeat', 'level' => 'bad', 'detail' => 'Last run ' . round($secondsSinceRun / 60) . ' minutes ago — the scheduler / cron looks stopped.']);
        } else {
            $checks->push(['label' => 'Monitor heartbeat', 'level' => 'ok', 'detail' => 'Last run ' . $secondsSinceRun . ' seconds ago.']);
        }

        if ($stats !== []) {
            $checks->push([
                'label' => 'Last run',
                'level' => ($stats['errors'] ?? 0) > 0 ? 'warn' : 'ok',
                'detail' => ($stats['clusters'] ?? 0) . ' clusters, ' . ($stats['servers'] ?? 0) . ' servers, ' . ($stats['errors'] ?? 0) . ' errors.',
            ]);
        }

        $checks->push([
            'label' => 'DDoS auto-protect',
            'level' => (int) Setting::get('ddos_enabled', 0) ? 'ok' : 'warn',
            'detail' => (int) Setting::get('ddos_enabled', 0)
                ? 'Inbound enabled: ' . Setting::get('ddos_threshold_mbps', 500) . ' Mbps for ' . Setting::get('ddos_sustain_minutes', 3) . ' min → ' . Setting::get('ddos_action', 'disconnect') . '.'
                : 'Inbound disabled (enable it in VirtPanel → Settings).',
        ]);

        $outOn = (int) Setting::get('ddos_out_enabled', 0) === 1;
        $checks->push([
            'label' => 'Outbound traffic protection',
            'level' => $outOn ? 'ok' : 'warn',
            'detail' => $outOn
                ? 'Enabled: stops a VPS sending over ' . Setting::get('ddos_out_threshold_mbps', 300) . ' Mbps for ' . Setting::get('ddos_out_sustain_minutes', 3) . ' min.'
                : 'Disabled (enable it in VirtPanel → Settings).',
        ]);

        $hasEmail = AdminNotifier::recipients() !== [];
        $checks->push([
            'label' => 'Admin notifications',
            'level' => $hasEmail ? 'ok' : 'warn',
            'detail' => $hasEmail ? 'E-mail to ' . implode(', ', AdminNotifier::recipients()) . '.' : 'No admin alert e-mail set — you will not be told about DDoS, downtime or low IP stock (VirtPanel → Settings).',
        ]);

        try {
            $unpolled = Server::query()->whereNotNull('service_id')->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('last_polled_at')->orWhere('last_polled_at', '<', now()->subMinutes(10)))
                ->count();

            $checks->push([
                'label' => 'Servers being measured',
                'level' => $unpolled === 0 ? 'ok' : 'warn',
                'detail' => $unpolled === 0 ? 'All active servers were measured in the last 10 minutes.' : $unpolled . ' active server(s) have not been measured recently (VM missing on the cluster, cluster unreachable or monitor not running).',
            ]);
        } catch (Throwable) {
            // monitoring columns not migrated yet
        }

        return $checks;
    }
}
