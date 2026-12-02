<?php

namespace Paymenter\Extensions\Others\ControlX\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\ControlX\ControlX;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Paymenter\Extensions\Others\ControlX\Models\VpsAccess;
use Paymenter\Extensions\Others\ControlX\Models\VpsMetric;

/** JSON feed for the graphs on the VPS detail page (admin session required). */
class DashboardController extends Controller
{
    /** range => [seconds back, bucket size in seconds] */
    private const RANGES = [
        '1h' => [3600, 30],
        '24h' => [86400, 600],
        '7d' => [604800, 3600],
    ];

    public function series(Request $request, int $vps): JsonResponse
    {
        abort_unless(Auth::check(), 403);

        $range = (string) $request->query('range', 'live');
        abort_unless($range === 'live' || isset(self::RANGES[$range]), 422, 'Invalid range');

        $row = MonitoredVps::findOrFail($vps);
        // Admins with the view permission, or a user who was given access to exactly this VPS.
        abort_unless(ControlX::can('admin.controlx.view') || VpsAccess::forUser(Auth::id(), $row->id), 403);

        if ($range === 'live') {
            return $this->live($row);
        }

        [$span, $bucket] = self::RANGES[$range];

        $end = intdiv(time(), $bucket) * $bucket;
        $start = $end - $span + $bucket;

        $driver = DB::connection()->getDriverName();
        $expr = in_array($driver, ['mysql', 'mariadb'], true)
            ? "FLOOR(ts / {$bucket}) * {$bucket}"
            : "(ts / {$bucket}) * {$bucket}";

        $rows = VpsMetric::query()
            ->where('vps_id', $row->id)
            ->where('ts', '>=', $start)
            ->selectRaw("{$expr} as bucket, AVG(cpu_percent) as cpu, AVG(ram_used) as ram_used, MAX(ram_total) as ram_total, AVG(rx_bps) as rx, AVG(tx_bps) as tx")
            ->groupByRaw($expr)
            ->orderByRaw($expr)
            ->get()
            ->keyBy(fn ($r) => (int) $r->bucket);

        $labels = $cpu = $ram = $rx = $tx = [];
        for ($t = $start; $t <= $end; $t += $bucket) {
            $labels[] = $t;
            $r = $rows->get($t);
            $cpu[] = $r ? round((float) $r->cpu, 2) : null;
            $ram[] = ($r && $r->ram_total > 0) ? round((float) $r->ram_used / (float) $r->ram_total * 100, 2) : null;
            $rx[] = ($r && $r->rx !== null) ? (int) round((float) $r->rx) : null;
            $tx[] = ($r && $r->tx !== null) ? (int) round((float) $r->tx) : null;
        }

        return response()->json([
            'range' => $range,
            'bucket' => $bucket,
            'labels' => $labels,
            'cpu' => $cpu,
            'ram' => $ram,
            'rx' => $rx,
            'tx' => $tx,
        ])->header('Cache-Control', 'no-store');
    }

    /** Live view: last 10 minutes as raw samples (no bucketing), so every new sample shows up at once. */
    private function live(MonitoredVps $row): JsonResponse
    {
        $samples = VpsMetric::query()
            ->where('vps_id', $row->id)
            ->where('ts', '>=', time() - 600)
            ->orderBy('ts')
            ->get(['ts', 'cpu_percent', 'ram_used', 'ram_total', 'rx_bps', 'tx_bps']);

        $labels = $cpu = $ram = $rx = $tx = [];
        $prev = null;
        foreach ($samples as $m) {
            $ts = (int) $m->ts;
            if ($prev !== null && $ts - $prev > 30) {
                // Visible gap in the line when the VPS sent nothing for a while.
                $labels[] = $prev + 1;
                $cpu[] = $ram[] = $rx[] = $tx[] = null;
            }
            $labels[] = $ts;
            $cpu[] = round((float) $m->cpu_percent, 2);
            $ram[] = $m->ram_total > 0 ? round((float) $m->ram_used / (float) $m->ram_total * 100, 2) : null;
            $rx[] = $m->rx_bps !== null ? (int) round((float) $m->rx_bps) : null;
            $tx[] = $m->tx_bps !== null ? (int) round((float) $m->tx_bps) : null;
            $prev = $ts;
        }

        return response()->json([
            'range' => 'live',
            'bucket' => 0,
            'labels' => $labels,
            'cpu' => $cpu,
            'ram' => $ram,
            'rx' => $rx,
            'tx' => $tx,
        ])->header('Cache-Control', 'no-store');
    }
}
