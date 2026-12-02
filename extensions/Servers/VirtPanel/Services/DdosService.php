<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Paymenter\Extensions\Servers\VirtPanel\Models\DdosEvent;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Throwable;

/**
 * DDoS auto-protect: when a VPS receives more than the configured inbound
 * bandwidth for a sustained time, take it offline for a while (unplug its
 * virtual NICs, or stop it) and bring it back automatically.
 *
 * Repeated attacks escalate: strike 1 → step-1 duration, strike 2 → step-2
 * duration, strike N (max strikes) → VM stays stopped + suspended until an
 * administrator releases it.
 *
 * Note: this protects the node and the neighbours. Real mitigation of the
 * attack itself has to happen upstream (provider anti-DDoS / null route).
 */
class DdosService
{
    /**
     * Per-server switches shared by both directions: not excluded by an admin and not
     * switched off on the product (the "DDoS auto-protect" checkbox).
     */
    private function serverAllows(Server $server, array $settings): bool
    {
        if ($server->ddos_whitelisted) {
            return false;
        }

        $flag = $settings['ddos_protect'] ?? null;

        // Product checkbox: only an explicit "off" disables it (older products have no value).
        return !in_array($flag, ['0', 0, false, 'false'], true);
    }

    /**
     * Inbound protection (attack traffic arriving) is on for this server.
     */
    public function enabledFor(Server $server, array $settings): bool
    {
        return (int) Setting::get('ddos_enabled', 0) === 1 && $this->serverAllows($server, $settings);
    }

    /**
     * Outbound protection (the VPS sends too much) is on for this server.
     */
    public function outboundEnabledFor(Server $server, array $settings): bool
    {
        return (int) Setting::get('ddos_out_enabled', 0) === 1 && $this->serverAllows($server, $settings);
    }

    /**
     * Feed one minute of traffic rates. Returns true when a hold was started.
     *
     * Inbound  = attack traffic arriving: the VM is unplugged or stopped (admin choice).
     * Outbound = the VPS itself sends too much (abuse, a hacked server): the VM is stopped.
     */
    public function detect(Server $server, array $settings, float $mbpsIn, float $mbpsOut = 0.0): bool
    {
        if ($server->isUnderDdosHold()) {
            return false;
        }

        $inPeak = $this->track(
            $server,
            $this->enabledFor($server, $settings),
            $mbpsIn,
            (float) Setting::get('ddos_threshold_mbps', 500),
            max(1, (int) Setting::get('ddos_sustain_minutes', 3)),
            'ddos_over_count',
            'ddos_peak',
        );

        if ($inPeak !== null) {
            return $this->mitigate($server, $inPeak, 'in');
        }

        $outPeak = $this->track(
            $server,
            $this->outboundEnabledFor($server, $settings),
            $mbpsOut,
            (float) Setting::get('ddos_out_threshold_mbps', 300),
            max(1, (int) Setting::get('ddos_out_sustain_minutes', 3)),
            'ddos_out_over_count',
            'ddos_peak_out',
        );

        return $outPeak !== null && $this->mitigate($server, $outPeak, 'out');
    }

    /**
     * Count consecutive minutes above a threshold for one direction.
     *
     * @return float|null the peak rate once it has been over the threshold long enough, otherwise null
     */
    private function track(Server $server, bool $enabled, float $mbps, float $threshold, int $sustain, string $countColumn, string $peakKey): ?float
    {
        $count = (int) $server->{$countColumn};

        if (!$enabled || $mbps < $threshold) {
            if ($count > 0) {
                $server->setMeta([$peakKey => null]);
                $server->quietUpdate([$countColumn => 0]);
            }

            return null;
        }

        $count++;
        $peak = max((float) $server->meta($peakKey, 0), $mbps);

        $server->setMeta([$peakKey => $peak]);
        $server->quietUpdate([$countColumn => $count]);

        return $count >= $sustain ? $peak : null;
    }

    /**
     * Take the VM offline and record the event.
     */
    public function mitigate(Server $server, float $peakMbps, string $direction = 'in'): bool
    {
        $strikes = (int) $server->ddos_strikes;
        $resetHours = max(1, (int) Setting::get('ddos_strike_reset_hours', 24));

        if ($server->ddos_last_at && $server->ddos_last_at->lt(now()->subHours($resetHours))) {
            $strikes = 0;
        }

        $strikes++;

        $review = $strikes >= max(1, (int) Setting::get('ddos_max_strikes', 3));
        $action = (string) Setting::get('ddos_action', 'disconnect') === 'stop' ? 'stop' : 'disconnect';
        // A VPS that sends too much is stopped: unplugging it would leave the abuse running inside.
        if ($direction === 'out') {
            $action = 'stop';
        }
        $minutes = $strikes <= 1 ? (int) Setting::get('ddos_step1_minutes', 30) : (int) Setting::get('ddos_step2_minutes', 120);
        $minutes = max(1, $minutes);

        try {
            if ($review || $action === 'stop') {
                (new VmService($server))->powerAsync('stop');
                $action = 'stop';
            } else {
                (new NicService($server))->setLinkDown(true);
            }
        } catch (Throwable $e) {
            report($e);
            $server->quietUpdate(['ddos_over_count' => 0, 'ddos_out_over_count' => 0]);

            return false;
        }

        $until = $review ? null : now()->addMinutes($minutes);

        $event = DdosEvent::create([
            'server_id' => $server->id,
            'strike' => $strikes,
            'action' => $action,
            'direction' => $direction,
            'peak_mbps' => round($peakMbps, 2),
            'duration_minutes' => $review ? 0 : $minutes,
            'status' => $review ? 'review' : 'active',
            'started_at' => now(),
            'ends_at' => $until,
        ]);

        $server->quietUpdate([
            'ddos_state' => $review ? 'review' : 'mitigating',
            'ddos_until' => $until,
            'ddos_strikes' => $strikes,
            'ddos_last_at' => now(),
            'ddos_over_count' => 0,
            'ddos_out_over_count' => 0,
        ]);
        $server->setMeta(['ddos_action' => $action, 'ddos_direction' => $direction, 'ddos_event_id' => $event->id, 'ddos_peak' => null, 'ddos_peak_out' => null, 'expected' => $action === 'stop' ? 'stopped' : null]);

        if ($review) {
            $server->update(['status' => 'suspended']);
            $server->setMeta(['suspended_by' => 'ddos']);
        }

        $alerts = new AlertService;
        $out = $direction === 'out';
        $peakText = round($peakMbps) . ' Mbps ' . ($out ? 'outgoing' : 'incoming');

        if ($review) {
            $alerts->dispatch(
                $server,
                'ddos',
                'critical',
                $out ? $server->hostname . ' was stopped for sending too much traffic' : $server->hostname . ' was suspended after repeated DDoS attacks',
                $out
                    ? 'Your server ' . $server->hostname . ' kept sending far more traffic than allowed, which can mean abuse or a hacked server. It was stopped and our team has to review it before it can start again.'
                    : 'Your server ' . $server->hostname . ' was attacked again and again, so it was stopped to protect the network. Our team has to review it before it can start again.',
                ['Peak' => $peakText, 'Times in a row' => (string) $strikes, 'Status' => 'Stopped — waiting for review'],
                null,
                'Please contact support so we can review your server and bring it back. ' . ($out ? 'Meanwhile think about what could be sending the traffic: malware, an open proxy or mail relay, or a compromised password.' : 'Our team can also advise on stronger protection against these attacks.'),
            );
        } else {
            $alerts->dispatch(
                $server,
                'ddos',
                'critical',
                $out ? $server->hostname . ' was stopped: outgoing traffic too high' : 'DDoS attack detected on ' . $server->hostname,
                $out
                    ? 'Your server ' . $server->hostname . ' sent far more traffic than allowed, which can mean abuse or a hacked server. It was switched off for ' . $minutes . ' minutes and will start again by itself.'
                    : 'Your server ' . $server->hostname . ' received attack traffic. To protect the network it was ' . ($action === 'stop' ? 'switched off' : 'disconnected from the network') . ' for ' . $minutes . ' minutes and will come back by itself.',
                ['Peak' => $peakText, 'Back online at' => $until->toDayDateTimeString() . ' (' . config('app.timezone') . ')', 'Times in a row' => (string) $strikes],
                null,
                $out
                    ? 'You do not need to start the server yourself. Before it comes back, make sure it is clean: scan for malware, close open proxies or mail relays, and change your passwords. Repeated cases lead to a longer stop and a manual review.'
                    : 'You do not need to do anything — the server returns automatically. If the attacks continue, each hold gets longer and repeated attacks lead to a manual review. Contact support if you want help with protection.',
            );
        }

        (new AdminNotifier)->notifyAdmin(
            'ddos',
            ($out ? 'Outbound traffic ' : 'DDoS ') . ($review ? 'escalated' : 'protection triggered') . ': ' . $server->hostname,
            'Peak ' . $peakText . ', strike ' . $strikes . ', action ' . $action . ($review ? ' — manual review needed.' : ', auto-release in ' . $minutes . ' min.'),
            'critical',
        );

        return true;
    }

    /**
     * Bring the VM back (hold expired, or an administrator released it).
     */
    public function release(Server $server, bool $manual = false): bool
    {
        $action = (string) $server->meta('ddos_action', 'disconnect');
        $review = $server->ddos_state === 'review';

        try {
            if ($action === 'stop' || $review) {
                (new VmService($server))->powerAsync('start');
            } else {
                (new NicService($server))->setLinkDown(false);
            }
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        $event = DdosEvent::find($server->meta('ddos_event_id'))
            ?? $server->ddosEvents()->whereIn('status', ['active', 'review'])->latest('id')->first();

        $event?->update(['status' => 'released', 'ended_at' => now()]);

        $server->quietUpdate(['ddos_state' => null, 'ddos_until' => null, 'ddos_over_count' => 0, 'ddos_out_over_count' => 0]);
        $server->setMeta(['ddos_action' => null, 'ddos_direction' => null, 'ddos_event_id' => null, 'expected' => 'running', 'down_count' => 0]);

        if ($server->status === 'suspended' && $server->meta('suspended_by') === 'ddos') {
            $server->update(['status' => 'active']);
            $server->setMeta(['suspended_by' => null]);
        }

        (new AlertService)->dispatch(
            $server,
            'ddos',
            'info',
            $server->hostname . ' is back online',
            $manual
                ? 'Our team lifted the protection hold on your server ' . $server->hostname . '. It is running and reachable again.'
                : 'The protection hold on your server ' . $server->hostname . ' has ended. It is running and reachable again.',
            [],
        );

        (new AdminNotifier)->notifyAdmin('ddos', 'DDoS hold released: ' . $server->hostname, $manual ? 'Released manually.' : 'Hold expired, VPS restored.', 'info');

        return true;
    }

    /**
     * Release every hold whose time has run out. Called by the monitor.
     */
    public function releaseExpired(Server $server): void
    {
        if ($server->ddos_state === 'mitigating' && ($server->ddos_until === null || $server->ddos_until->lte(now()))) {
            $this->release($server);
        }
    }
}
