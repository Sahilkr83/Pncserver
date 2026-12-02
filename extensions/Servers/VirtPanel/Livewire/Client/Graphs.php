<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Models\Service;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Servers\VirtPanel\Services\MetricsService;

class Graphs extends Component
{
    protected const PERMISSION = 'graphs';

    /**
     * Timeframes exposed as tabs in the UI (subset of MetricsService::TIMEFRAMES).
     */
    public const TIMEFRAME_TABS = ['hour', 'day', 'week', 'month'];

    #[Url('tf', except: 'hour')]
    public string $timeframe = 'hour';

    /**
     * Chart series as [timestamp_ms, value] pairs, consumed by ApexCharts
     * via $wire.graphData and the `virtpanel:graphs-data` browser event.
     */
    public array $graphData = [];

    public ?string $graphError = null;

    public function mount(Service $service): void
    {
        parent::mount($service);

        if (!$this->server->cluster->feature('graphs')) {
            abort(404);
        }

        if (!in_array($this->timeframe, self::TIMEFRAME_TABS, true)) {
            $this->timeframe = 'hour';
        }

        if ($this->server->status === 'active') {
            $this->loadData();
        }
    }

    public function setTimeframe(string $timeframe): void
    {
        if (!in_array($timeframe, self::TIMEFRAME_TABS, true)) {
            return;
        }

        if ($timeframe === $this->timeframe) {
            return;
        }

        $this->timeframe = $timeframe;
        $this->loadData();
    }

    /**
     * Load RRD metrics (cached 60s by MetricsService) and push them to the charts.
     */
    public function loadData(): void
    {
        try {
            $points = (new MetricsService($this->server))->rrddata($this->timeframe);
        } catch (\Throwable $e) {
            report($e);
            $this->graphError = __('virtpanel::virtpanel.graphs_unavailable');
            // Clear the frontend loading state; the inline error card explains the rest.
            $this->dispatch('virtpanel:graphs-data', data: null);

            return;
        }

        $this->graphError = null;

        $series = [
            'cpu' => [],
            'mem' => [],
            'netin' => [],
            'netout' => [],
            'diskread' => [],
            'diskwrite' => [],
        ];

        foreach ($points as $point) {
            $time = $point['time'] * 1000; // ApexCharts datetime axis expects milliseconds

            $series['cpu'][] = [$time, $point['cpu']];
            $series['mem'][] = [$time, $point['mem'] !== null && !empty($point['maxmem'])
                ? round($point['mem'] / $point['maxmem'] * 100, 2)
                : null];
            $series['netin'][] = [$time, $point['netin']];
            $series['netout'][] = [$time, $point['netout']];
            $series['diskread'][] = [$time, $point['diskread']];
            $series['diskwrite'][] = [$time, $point['diskwrite']];
        }

        $this->graphData = $series;

        $this->dispatch('virtpanel:graphs-data', data: $series);
    }

    public function render()
    {
        return $this->page('graphs', __('virtpanel::virtpanel.graphs'));
    }
}
