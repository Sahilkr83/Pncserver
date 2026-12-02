<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Paymenter\Extensions\Servers\VirtPanel\Models\Alert;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Throwable;

/**
 * Resource / downtime alerts and the single dispatch point every notice goes
 * through (history row + customer e-mail).
 */
class AlertService
{
    /**
     * Record an alert and tell the customer through the channels they enabled.
     *
     * @param  array<string, string>  $rows  label => value lines for the mail
     * @param  string|null  $prefKey  customer preference that gates the customer channels
     *                                (null = system notice, always delivered)
     * @param  string|null  $advice  "What you can do" text shown in its own box in the mail
     */
    public function dispatch(Server $server, string $type, string $severity, string $title, string $intro, array $rows = [], ?string $prefKey = null, ?string $advice = null): void
    {
        try {
            Alert::record($server, $type, $severity, $intro, $rows);

            $prefs = $server->alertPreferences();

            if ($prefKey !== null && !($prefs['enabled'] && !empty($prefs[$prefKey]))) {
                return;
            }

            (new CustomerMailService)->sendNotice(
                $server,
                $title,
                $title,
                $intro,
                ['Server' => $server->hostname] + $rows + ['Time' => now()->toDayDateTimeString() . ' (' . config('app.timezone') . ')'],
                $severity,
                $prefs['extra_email'] !== '' ? $prefs['extra_email'] : null,
                false,
                $advice,
            );

        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Evaluate one VM against the customer's thresholds. Called once a minute with
     * the VM row from /cluster/resources.
     */
    public function evaluate(Server $server, array $vm): void
    {
        if (!(int) Setting::get('alerts_enabled', 1)) {
            return;
        }

        $prefs = $server->alertPreferences();
        $status = $vm['status'] ?? 'unknown';
        $now = now()->timestamp;
        $sustain = max(1, (int) Setting::get('alert_sustain_minutes', 5));
        $cooldown = max(1, (int) Setting::get('alert_cooldown_minutes', 60)) * 60;

        $meta = [];

        if ($status === 'running') {
            // Recovery notice after a downtime alert
            if ($server->meta('down_alerted')) {
                $this->dispatch(
                    $server,
                    'down',
                    'info',
                    $server->hostname . ' is back online',
                    'Good news — your server ' . $server->hostname . ' is running again. No action is needed from you.',
                    [],
                    'down',
                    'If you did not expect the downtime, check your logs for crashes or out-of-memory kills. Turn on Auto-restart on the Alerts page to have the server started automatically next time.',
                );
                $meta['down_alerted'] = null;
            }
            $meta['down_count'] = 0;

            $cpu = round((float) ($vm['cpu'] ?? 0) * 100, 1);
            $mem = !empty($vm['maxmem']) ? round(((float) ($vm['mem'] ?? 0)) / (float) $vm['maxmem'] * 100, 1) : 0.0;

            foreach (['cpu' => $cpu, 'mem' => $mem] as $kind => $value) {
                $threshold = (int) $prefs[$kind . '_threshold'];
                $over = $value >= $threshold ? ((int) $server->meta($kind . '_over', 0)) + 1 : 0;
                $meta[$kind . '_over'] = $over;

                if ($over >= $sustain && !empty($prefs[$kind]) && $this->cooledDown($server, $kind, $now, $cooldown)) {
                    $label = $kind === 'cpu' ? 'CPU' : 'Memory';

                    $this->dispatch(
                        $server,
                        $kind === 'cpu' ? 'cpu' : 'memory',
                        'warning',
                        'High ' . ($kind === 'cpu' ? 'CPU' : 'memory') . ' usage on ' . $server->hostname,
                        'The ' . strtolower($label) . ' usage of your server ' . $server->hostname . ' has been at or above your alert level of ' . $threshold . '% for at least ' . $sustain . ' minutes (now ' . $value . '%).',
                        [$label . ' usage now' => $value . '%', 'Your alert level' => $threshold . '%'],
                        $kind,
                        $kind === 'cpu'
                            ? 'Find the process that is using the CPU (run "top" or "htop" on the server). If this load is normal for your workload, consider upgrading to a plan with more CPU. You can change the alert level or switch this alert off on the Alerts page.'
                            : 'Find the programs using the most memory (run "free -h" or "htop") and restart anything that keeps growing. If it happens regularly, upgrade to a plan with more RAM. You can change the alert level on the Alerts page.',
                    );

                    $meta['last_' . $kind] = $now;
                }
            }

            // Disk needs the QEMU guest agent, so it is sampled less often.
            if (!empty($prefs['disk']) && ($now - (int) $server->meta('disk_checked', 0)) >= 1800) {
                $meta['disk_checked'] = $now;

                try {
                    $disk = (new VmService($server))->diskUsage();

                    if ($disk['known'] && $disk['total'] > 0) {
                        $pct = round($disk['used'] / $disk['total'] * 100, 1);
                        $threshold = (int) $prefs['disk_threshold'];

                        if ($pct >= $threshold && $this->cooledDown($server, 'disk', $now, $cooldown)) {
                            $this->dispatch(
                                $server,
                                'disk',
                                'warning',
                                'Disk is almost full on ' . $server->hostname,
                                'The disk of your server ' . $server->hostname . ' is ' . $pct . '% full (your alert level is ' . $threshold . '%). When a disk is completely full, services and databases can stop working.',
                                ['Disk usage' => $pct . '%', 'Used' => TrafficService::human($disk['used']), 'Total' => TrafficService::human($disk['total'])],
                                'disk',
                                'Free up space: look for big files with "du -sh /*", clear old logs and caches, and remove unused packages or backups stored on the server. If you need more room, upgrade to a plan with a larger disk.',
                            );

                            $meta['last_disk'] = $now;
                        }
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }
        } else {
            $this->handleDown($server, $status, $prefs, $meta, $now);
        }

        $server->setMeta($meta);
    }

    /**
     * VM not running: count minutes, alert once, optionally restart.
     */
    private function handleDown(Server $server, string $status, array $prefs, array &$meta, int $now): void
    {
        // Intentionally stopped (customer/admin power action, DDoS hold) → no alert.
        if ($server->meta('expected', 'running') === 'stopped' || $server->isUnderDdosHold() || $status === 'unknown') {
            $meta['down_count'] = 0;

            return;
        }

        $down = ((int) $server->meta('down_count', 0)) + 1;
        $meta['down_count'] = $down;

        if ($down < max(1, (int) Setting::get('alert_down_minutes', 3))) {
            return;
        }

        if (!$server->meta('down_alerted')) {
            $this->dispatch(
                $server,
                'down',
                'critical',
                $server->hostname . ' is down',
                'Your server ' . $server->hostname . ' is not running, and it was not stopped from your control panel. It may have crashed or run out of memory.',
                ['Status' => ucfirst($status)],
                'down',
                'Open the server page, check the console and start the server if it is stopped. Switch on Auto-restart on the Alerts page so it is started again automatically (at most 3 times per hour). If it keeps going down, contact support.',
            );

            (new AdminNotifier)->notifyAdmin('vm_down', 'VPS down: ' . $server->hostname, 'VMID ' . $server->vmid . ' on ' . $server->node . ' is ' . $status . ' but was not stopped from the panel.', 'warning');

            $meta['down_alerted'] = true;
        }

        $this->maybeRestart($server, $prefs, $meta, $now);
    }

    /**
     * Auto-restart (customer opt-in, admin switch, max 3 starts per hour).
     */
    private function maybeRestart(Server $server, array $prefs, array &$meta, int $now): void
    {
        if (empty($prefs['auto_restart']) || !(int) Setting::get('alert_auto_restart_allowed', 1)) {
            return;
        }

        $recent = array_values(array_filter(
            (array) $server->meta('restarts', []),
            fn ($ts) => ($now - (int) $ts) < 3600,
        ));

        if (count($recent) >= 3) {
            $meta['restarts'] = $recent;

            return;
        }

        try {
            (new VmService($server))->powerAsync('start');

            $recent[] = $now;
            $meta['restarts'] = $recent;
            $meta['down_count'] = 0;

            $this->dispatch(
                $server,
                'restart',
                'info',
                $server->hostname . ' was restarted automatically',
                'Your server ' . $server->hostname . ' stopped unexpectedly, so Auto-restart started it again. It should be reachable again in a minute or two.',
                ['Restarts in the last hour' => (string) count($recent) . ' of 3'],
                'down',
                'If this keeps happening, check the console and your system logs for crashes or out-of-memory kills. After 3 restarts in an hour the server is no longer restarted automatically.',
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function cooledDown(Server $server, string $kind, int $now, int $cooldown): bool
    {
        return ($now - (int) $server->meta('last_' . $kind, 0)) >= $cooldown;
    }
}
