<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Throwable;

/**
 * Monthly traffic accounting per VPS.
 *
 * Proxmox only exposes cumulative netin/netout counters that restart from zero
 * whenever the VM boots, so usage is built from per-minute deltas. The cycle
 * restarts on the monthly anniversary of the service's creation date.
 */
class TrafficService
{
    public const GIB = 1073741824;

    /** 'review' = the server is stopped for an admin to review; the old 'suspend' value is treated as 'review'. */
    public const ACTIONS = ['warn', 'throttle', 'review'];

    /** States in which a restriction is active. 'suspended' is the old name of 'review'. */
    public const RESTRICTED_STATES = ['throttled', 'suspended', 'review'];

    public static function human(int|float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $value = max(0, (float) $bytes);
        $i = 0;

        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }

        return round($value, $i === 0 ? 0 : 2) . ' ' . $units[$i];
    }

    /**
     * Which direction counts against the limit (admin setting).
     */
    public function mode(): string
    {
        $mode = (string) Setting::get('traffic_count_mode', 'out');

        return in_array($mode, ['both', 'out', 'in'], true) ? $mode : 'out';
    }

    public function billable(int $in, int $out): int
    {
        return match ($this->mode()) {
            'in' => $in,
            'both' => $in + $out,
            default => $out,
        };
    }

    public function used(Server $server): int
    {
        return $this->billable((int) $server->traffic_in_bytes, (int) $server->traffic_out_bytes);
    }

    /**
     * Limit in GB for this server: admin override, then product, then global default. 0 = unlimited.
     */
    public function limitGb(Server $server, array $settings): int
    {
        $base = $this->baseLimitGb($server, $settings);

        // Extra bandwidth only makes sense on top of a real limit.
        return $base > 0 ? $base + max(0, (int) $server->traffic_extra_gb) : $base;
    }

    /**
     * The limit without the extra bandwidth: admin override, then product, then global default. 0 = unlimited.
     */
    public function baseLimitGb(Server $server, array $settings): int
    {
        if ($server->traffic_limit_override_gb !== null) {
            return (int) $server->traffic_limit_override_gb;
        }

        $product = (int) ($settings['traffic_limit_gb'] ?? 0);

        return $product > 0 ? $product : (int) Setting::get('traffic_default_limit_gb', 0);
    }

    public function actionFor(array $settings): string
    {
        $action = (string) ($settings['traffic_action'] ?? '');
        $action = $action === 'suspend' ? 'review' : $action;

        if (in_array($action, self::ACTIONS, true)) {
            return $action;
        }

        $default = (string) Setting::get('traffic_default_action', 'warn');
        $default = $default === 'suspend' ? 'review' : $default;

        return in_array($default, self::ACTIONS, true) ? $default : 'warn';
    }

    /**
     * Start of the current monthly cycle.
     */
    public function cycleStart(Server $server): Carbon
    {
        $anchor = ($server->service?->created_at ?? $server->created_at ?? now())->copy()->startOfDay();
        $now = now();

        $months = (($now->year - $anchor->year) * 12) + ($now->month - $anchor->month);
        $start = $anchor->copy()->addMonthsNoOverflow($months);

        if ($start->gt($now)) {
            $start = $anchor->copy()->addMonthsNoOverflow($months - 1);
        }

        return $start->lt($anchor) ? $anchor : $start;
    }

    public function cycleEnd(Server $server): Carbon
    {
        return $this->cycleStart($server)->copy()->addMonthNoOverflow();
    }

    /**
     * Add the delta since the last poll to the counters.
     *
     * @return array{in: int, out: int, mbps_in: float, mbps_out: float, cycle_reset: bool}
     */
    public function account(Server $server, int $netin, int $netout): array
    {
        $now = now();
        $result = ['in' => 0, 'out' => 0, 'mbps_in' => 0.0, 'mbps_out' => 0.0, 'cycle_reset' => false];

        $cycle = $this->cycleStart($server);
        $storedCycle = $server->traffic_cycle_start;

        $inTotal = (int) $server->traffic_in_bytes;
        $outTotal = (int) $server->traffic_out_bytes;

        if ($storedCycle !== null && $cycle->gt($storedCycle)) {
            $inTotal = 0;
            $outTotal = 0;
            $result['cycle_reset'] = true;
        }

        if ($server->last_netin !== null && $server->last_netout !== null) {
            $counterReset = $netin < (int) $server->last_netin || $netout < (int) $server->last_netout;

            // A restarted VM counts up from zero again: what it shows now is all new traffic.
            $inDelta = $netin >= (int) $server->last_netin ? $netin - (int) $server->last_netin : $netin;
            $outDelta = $netout >= (int) $server->last_netout ? $netout - (int) $server->last_netout : $netout;

            $result['in'] = max(0, $inDelta);
            $result['out'] = max(0, $outDelta);

            if (!$counterReset && $server->last_polled_at) {
                $elapsed = max(1, abs($now->timestamp - $server->last_polled_at->timestamp));
                $result['mbps_in'] = round($result['in'] * 8 / $elapsed / 1_000_000, 2);
                $result['mbps_out'] = round($result['out'] * 8 / $elapsed / 1_000_000, 2);
            }
        }

        $inTotal += $result['in'];
        $outTotal += $result['out'];

        $server->quietUpdate([
            'traffic_in_bytes' => $inTotal,
            'traffic_out_bytes' => $outTotal,
            'last_netin' => $netin,
            'last_netout' => $netout,
            'last_polled_at' => $now,
            'traffic_cycle_start' => $storedCycle === null || $result['cycle_reset'] ? $cycle : $storedCycle,
        ]);

        if ($result['in'] > 0 || $result['out'] > 0) {
            $this->addDaily($server, $result['in'], $result['out']);
        }

        return $result;
    }

    private function addDaily(Server $server, int $in, int $out): void
    {
        try {
            $date = now()->toDateString();
            $row = DB::table('ext_virtpanel_traffic_daily')->where('server_id', $server->id)->where('date', $date)->first();

            if ($row) {
                DB::table('ext_virtpanel_traffic_daily')->where('id', $row->id)->update([
                    'in_bytes' => $row->in_bytes + $in,
                    'out_bytes' => $row->out_bytes + $out,
                ]);
            } else {
                DB::table('ext_virtpanel_traffic_daily')->insert(['server_id' => $server->id, 'date' => $date, 'in_bytes' => $in, 'out_bytes' => $out]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Daily usage for the last N days (oldest first), zero-filled.
     *
     * @return array<int, array{date: string, in: int, out: int}>
     */
    public function daily(Server $server, int $days = 30): array
    {
        $since = now()->subDays($days - 1)->toDateString();

        $rows = DB::table('ext_virtpanel_traffic_daily')
            ->where('server_id', $server->id)
            ->where('date', '>=', $since)
            ->get()
            ->keyBy(fn ($row) => substr((string) $row->date, 0, 10));

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $row = $rows->get($date);
            $out[] = ['date' => $date, 'in' => (int) ($row->in_bytes ?? 0), 'out' => (int) ($row->out_bytes ?? 0)];
        }

        return $out;
    }

    /**
     * Compare usage with the limit and apply warn / throttle / suspend.
     */
    public function enforce(Server $server, array $settings, bool $cycleReset = false): void
    {
        if ($cycleReset) {
            // Extra bandwidth bought for one cycle ends with it (unless the admin made it permanent).
            if ((int) $server->traffic_extra_gb > 0 && !$server->traffic_extra_permanent) {
                $server->update(['traffic_extra_gb' => 0]);
            }

            $this->restore($server, 'new billing cycle');
            $server->setMeta(['traffic_warned' => null, 'traffic_limited' => null]);
        }

        $limitGb = $this->limitGb($server, $settings);
        $state = $server->traffic_state ?: 'ok';

        if ($limitGb <= 0) {
            if ($state !== 'ok' || $server->meta('traffic_limited') || $server->meta('traffic_warned')) {
                $this->restore($server, 'limit removed');
                $server->setMeta(['traffic_warned' => null, 'traffic_limited' => null]);
            }

            return;
        }

        $limit = $limitGb * self::GIB;
        $used = $this->used($server);
        $pct = $used / $limit * 100;
        $warnPct = max(1, min(99, (int) Setting::get('traffic_warn_percent', 80)));

        // Limit raised (or usage reset) → lift any restriction
        if ($pct < 100 && in_array($state, self::RESTRICTED_STATES, true)) {
            $this->restore($server, 'usage below limit');
            $server->setMeta(['traffic_limited' => null]);
        }

        if ($pct < $warnPct && ($server->meta('traffic_warned') || $server->meta('traffic_limited'))) {
            $server->setMeta(['traffic_warned' => null, 'traffic_limited' => null]);
        }

        $alerts = new AlertService;

        if ($pct >= $warnPct && $pct < 100 && !$server->meta('traffic_warned')) {
            $server->setMeta(['traffic_warned' => true]);

            $alerts->dispatch(
                $server,
                'traffic',
                'warning',
                'You have used ' . (int) $pct . '% of your monthly traffic',
                'Your server ' . $server->hostname . ' has used ' . self::human($used) . ' of its ' . $limitGb . ' GB monthly traffic allowance. Nothing is limited yet.',
                ['Used' => self::human($used), 'Allowance' => $limitGb . ' GB', 'Resets on' => $this->cycleEnd($server)->toFormattedDateString()],
                'traffic',
                'Reduce large downloads, backups or transfers for the rest of this period, or ask us to raise your traffic allowance before it runs out.',
            );
        }

        if ($pct >= 100 && !$server->meta('traffic_limited')) {
            $action = $this->actionFor($settings);
            $server->setMeta(['traffic_limited' => true, 'traffic_warned' => true]);

            $this->apply($server, $action);

            $effect = match ($action) {
                'throttle' => 'Your network speed is now limited to ' . (int) Setting::get('traffic_throttle_mbps', 10) . ' Mbps until the traffic resets.',
                'review' => 'Your server has been switched off and is waiting for review. It stays off until extra bandwidth is added or the traffic resets.',
                default => 'Your server keeps running, but please increase your traffic allowance to avoid restrictions.',
            };

            $alerts->dispatch(
                $server,
                'traffic',
                'critical',
                'Traffic limit reached on ' . $server->hostname,
                'Your server ' . $server->hostname . ' has used its whole ' . $limitGb . ' GB monthly traffic allowance. ' . $effect,
                ['Used' => self::human($used), 'Allowance' => $limitGb . ' GB', 'Resets on' => $this->cycleEnd($server)->toFormattedDateString()],
                null,
                'Contact support to increase your traffic allowance, or wait until it resets on ' . $this->cycleEnd($server)->toFormattedDateString() . '.',
            );

            (new AdminNotifier)->notifyAdmin('traffic_limit', 'Traffic limit reached: ' . $server->hostname, self::human($used) . ' of ' . $limitGb . ' GB used — action: ' . $action . ($action === 'review' ? ' (server stopped, needs your review: add extra bandwidth or reset the traffic in VirtPanel → Bandwidth).' : '.'), 'warning');
        }
    }

    private function apply(Server $server, string $action): void
    {
        try {
            if ($action === 'throttle') {
                $mbps = max(1, (int) Setting::get('traffic_throttle_mbps', 10));
                $previous = (new NicService($server))->setOptionOnAll('rate', (string) round($mbps / 8, 3));

                $server->setMeta(['traffic_prev_rate' => $previous]);
                $server->quietUpdate(['traffic_state' => 'throttled']);
            } elseif ($action === 'review' || $action === 'suspend') {
                (new VmService($server))->powerAsync('stop');

                // Stopped and locked: the customer cannot start it again until extra bandwidth is added
                // or the traffic resets (enforce() lifts it by itself then).
                $server->update(['status' => 'suspended', 'traffic_state' => 'review']);
                $server->setMeta(['suspended_by' => 'traffic']);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Undo throttle / traffic suspension.
     */
    public function restore(Server $server, string $reason = ''): void
    {
        $state = $server->traffic_state ?: 'ok';

        try {
            if ($state === 'throttled') {
                $previous = (array) $server->meta('traffic_prev_rate', []);
                (new NicService($server))->restoreOption('rate', array_map(fn ($v) => $v === null ? null : (string) $v, $previous));
                $server->setMeta(['traffic_prev_rate' => null]);
            } elseif (in_array($state, ['suspended', 'review'], true) && $server->meta('suspended_by') === 'traffic') {
                (new VmService($server))->powerAsync('start');
                $server->update(['status' => 'active']);
                $server->setMeta(['suspended_by' => null]);
            }
        } catch (Throwable $e) {
            report($e);

            return;
        }

        if ($state !== 'ok') {
            $server->quietUpdate(['traffic_state' => 'ok']);

            (new AlertService)->dispatch(
                $server,
                'traffic',
                'info',
                'Traffic restrictions removed on ' . $server->hostname,
                'The traffic restriction on your server ' . $server->hostname . ' has been lifted (' . ($reason ?: 'reset') . '). Your server works normally again.',
                [],
                null,
            );
        }
    }

    /**
     * Admin action: zero the counters of the current cycle and lift restrictions.
     */
    public function reset(Server $server): void
    {
        $this->restore($server, 'reset by an administrator');

        $server->quietUpdate(['traffic_in_bytes' => 0, 'traffic_out_bytes' => 0]);
        $server->setMeta(['traffic_warned' => null, 'traffic_limited' => null]);
    }
}
