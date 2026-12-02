<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

class MetricsService
{
    public const TIMEFRAMES = ['hour', 'day', 'week', 'month', 'year'];

    private ProxmoxApiClient $api;

    public function __construct(public readonly Server $server)
    {
        $this->api = $server->api();
    }

    /**
     * RRD metrics for graphs, normalized and cached 60s per server/timeframe.
     *
     * Each point: ['time' => unix, 'cpu' => percent 0-100, 'mem'/'maxmem'/'disk'/'maxdisk' => bytes,
     *              'netin'/'netout'/'diskread'/'diskwrite' => bytes/sec]
     *
     * @return array<int, array<string, float|int|null>>
     */
    public function rrddata(string $timeframe = 'hour', string $cf = 'AVERAGE'): array
    {
        if (!in_array($timeframe, self::TIMEFRAMES, true)) {
            throw new InvalidArgumentException('Invalid timeframe: ' . $timeframe);
        }

        if (!in_array($cf, ['AVERAGE', 'MAX'], true)) {
            throw new InvalidArgumentException('Invalid consolidation function: ' . $cf);
        }

        return Cache::remember('virtpanel_rrd_' . $this->server->id . '_' . $timeframe . '_' . $cf, 60, function () use ($timeframe, $cf) {
            $raw = $this->api->get($this->qemuPath() . '/rrddata', ['timeframe' => $timeframe, 'cf' => $cf]) ?? [];

            return collect($raw)
                ->filter(fn ($point) => isset($point['time']))
                ->map(fn ($point) => [
                    'time' => (int) $point['time'],
                    'cpu' => isset($point['cpu']) ? round((float) $point['cpu'] * 100, 2) : null,
                    'mem' => $point['mem'] ?? null,
                    'maxmem' => $point['maxmem'] ?? null,
                    'disk' => $point['disk'] ?? null,
                    'maxdisk' => $point['maxdisk'] ?? null,
                    'netin' => $point['netin'] ?? null,
                    'netout' => $point['netout'] ?? null,
                    'diskread' => $point['diskread'] ?? null,
                    'diskwrite' => $point['diskwrite'] ?? null,
                ])
                ->values()
                ->all();
        });
    }

    /**
     * Instantaneous usage snapshot for meters (cached 10s via the API client).
     *
     * @return array{status: string, cpu: float, mem: int, maxmem: int, uptime: int}
     */
    public function currentUsage(): array
    {
        $status = (new VmService($this->server))->status();

        return [
            'status' => $status['status'] ?? 'unknown',
            'cpu' => isset($status['cpu']) ? round((float) $status['cpu'] * 100, 1) : 0.0,
            'mem' => (int) ($status['mem'] ?? 0),
            'maxmem' => (int) ($status['maxmem'] ?? 0),
            'uptime' => (int) ($status['uptime'] ?? 0),
        ];
    }

    private function qemuPath(): string
    {
        return '/nodes/' . $this->server->node . '/qemu/' . $this->server->vmid;
    }
}
