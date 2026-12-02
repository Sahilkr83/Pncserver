<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Models\Service;
use Carbon\Carbon;
use Livewire\Attributes\Url;
use Throwable;
use Paymenter\Extensions\Servers\VirtPanel\Services\MetricsService;
use Paymenter\Extensions\Servers\VirtPanel\Services\MonitorService;
use Paymenter\Extensions\Servers\VirtPanel\Services\TrafficPlanService;
use Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService;

/**
 * Monthly traffic usage: allowance bar, in/out totals, restriction state and a
 * 30-day chart. Read-only; the numbers come from the monitor (no PVE calls here).
 */
class Traffic extends Component
{
    protected const PERMISSION = 'traffic';

    public const TIMEFRAMES = ['hour', 'day', 'week', 'month'];

    #[Url('tf', except: 'month')]
    public string $timeframe = 'month';

    /** The "Request more bandwidth / traffic" popup. */
    public bool $showPlans = false;

    public function openPlans(): void
    {
        $this->showPlans = $this->isOwner;
    }

    public function closePlans(): void
    {
        $this->showPlans = false;
    }

    /** The customer picked one of the bandwidth plans. Only the owner may ask (it costs money). */
    public function requestPlan(int $planId): void
    {
        if (!$this->isOwner) {
            abort(403, __('virtpanel::manage.share_no_permission'));
        }

        $this->showPlans = false;

        try {
            $result = (new TrafficPlanService)->request($this->server, auth()->user(), $planId);
        } catch (Throwable $e) {
            report($e);
            $this->notify(__('virtpanel::manage.traffic_request_failed'), 'error');

            return;
        }

        if (!$result['ok']) {
            $this->notify(__('virtpanel::manage.traffic_request_' . $result['message']), 'error');

            return;
        }

        $this->server->refresh();
        $this->notify(__('virtpanel::manage.traffic_request_' . $result['message']));
    }

    public function setTimeframe(string $timeframe): void
    {
        if (in_array($timeframe, self::TIMEFRAMES, true)) {
            $this->timeframe = $timeframe;
        }
    }

    /**
     * Bars for the selected range. Hour / day come from the hypervisor's live network rates
     * (rate x interval); week / month are the daily totals that are counted for the allowance.
     *
     * @return array{buckets: array<int, array{label: string, in: int, out: int}>, in: int, out: int, peak: int, source: string, error: bool}
     */
    private function chart(TrafficService $traffic): array
    {
        $result = ['buckets' => [], 'in' => 0, 'out' => 0, 'peak' => 1, 'source' => 'quota', 'error' => false];

        if (in_array($this->timeframe, ['week', 'month'], true)) {
            foreach ($traffic->daily($this->server, $this->timeframe === 'week' ? 7 : 30) as $day) {
                $result['buckets'][] = [
                    'label' => Carbon::parse($day['date'])->format('M j'),
                    'in' => (int) $day['in'],
                    'out' => (int) $day['out'],
                ];
            }
        } else {
            $result['source'] = 'live';

            try {
                $points = array_values((new MetricsService($this->server))->rrddata($this->timeframe));
            } catch (Throwable $e) {
                report($e);
                $result['error'] = true;

                return $result;
            }

            $format = $this->timeframe === 'hour' ? 'H:i' : 'M j, H:i';

            foreach ($points as $i => $point) {
                // Seconds this point stands for: the distance to its neighbour.
                $step = isset($points[$i + 1]) ? $points[$i + 1]['time'] - $point['time'] : ($i > 0 ? $point['time'] - $points[$i - 1]['time'] : 60);
                $step = max(1, min($step, 86400));

                $result['buckets'][] = [
                    'label' => Carbon::createFromTimestamp($point['time'])->format($format),
                    'in' => (int) round(max(0, (float) ($point['netin'] ?? 0)) * $step),
                    'out' => (int) round(max(0, (float) ($point['netout'] ?? 0)) * $step),
                ];
            }
        }

        foreach ($result['buckets'] as $bucket) {
            $result['in'] += $bucket['in'];
            $result['out'] += $bucket['out'];
            $result['peak'] = max($result['peak'], $bucket['in'] + $bucket['out']);
        }

        return $result;
    }

    public function mount(Service $service): void
    {
        parent::mount($service);

        if (!$this->server->cluster->feature('traffic')) {
            abort(404);
        }
    }

    public function render()
    {
        $traffic = new TrafficService;
        $settings = $this->server->effectiveSettings();

        // Safety net: if the monitor has not measured this server for a while (cron missing),
        // take a reading now so the page is never stuck at zero.
        if (!$this->server->last_polled_at || $this->server->last_polled_at->lt(now()->subSeconds(90))) {
            (new MonitorService)->pollServer($this->server);
            $this->server->refresh();
        }

        $limitGb = $traffic->limitGb($this->server, $settings);
        $used = $traffic->used($this->server);
        $limit = $limitGb * TrafficService::GIB;
        $percent = $limit > 0 ? min(100, round($used / $limit * 100, 1)) : 0;

        $chart = $this->chart($traffic);

        return $this->page('traffic', __('virtpanel::virtpanel.traffic'))->with([
            'limitGb' => $limitGb,
            'usedBytes' => $used,
            'inBytes' => (int) $this->server->traffic_in_bytes,
            'outBytes' => (int) $this->server->traffic_out_bytes,
            'percent' => $percent,
            'mode' => $traffic->mode(),
            'action' => $traffic->actionFor($settings),
            'state' => $this->server->traffic_state ?: 'ok',
            'cycleStart' => $traffic->cycleStart($this->server),
            'cycleEnd' => $traffic->cycleEnd($this->server),
            'chart' => $chart,
            'lastPolled' => $this->server->last_polled_at,
            'plans' => $this->isOwner ? TrafficPlanService::plans() : [],
            'pendingRequest' => TrafficPlanService::pending($this->server),
            'autoApprove' => TrafficPlanService::autoApprove(),
            // Shown only while the admin has not set up any bandwidth plan yet.
            'buyUrl' => \Illuminate\Support\Facades\Route::has('services.upgrade') ? route('services.upgrade', $this->service) : null,
        ]);
    }
}
