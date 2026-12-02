<?php

namespace Paymenter\Extensions\Others\ControlX\Services;

/**
 * Turns two cumulative network-counter samples into bytes/second.
 *
 * Pure PHP (no framework) so it can be unit-tested on its own.
 * A speed is only produced when the two samples are directly comparable;
 * otherwise null is returned together with the reason.
 */
final class ThroughputCalculator
{
    /**
     * @param  array{ts:int,rx:int,tx:int,iface:string,uptime:int}|null  $prev
     * @param  array{ts:int,rx:int,tx:int,iface:string,uptime:int}  $cur
     * @return array{rx_bps:?int,tx_bps:?int,reason:?string}
     */
    public static function compute(?array $prev, array $cur, int $maxGapSeconds = 300): array
    {
        $none = fn (string $reason) => ['rx_bps' => null, 'tx_bps' => null, 'reason' => $reason];

        if ($prev === null) {
            return $none('first_sample');
        }

        $dt = $cur['ts'] - $prev['ts'];
        if ($dt <= 0) {
            return $none('non_monotonic_time');
        }
        if ($dt > $maxGapSeconds) {
            return $none('gap_too_large');
        }
        if ($prev['iface'] !== $cur['iface']) {
            return $none('interface_change');
        }
        if ($cur['uptime'] < $prev['uptime']) {
            return $none('reboot');
        }
        if ($cur['rx'] < $prev['rx'] || $cur['tx'] < $prev['tx']) {
            return $none('counter_reset');
        }

        return [
            'rx_bps' => (int) round(($cur['rx'] - $prev['rx']) / $dt),
            'tx_bps' => (int) round(($cur['tx'] - $prev['tx']) / $dt),
            'reason' => null,
        ];
    }

    /** Stable fingerprint of the set of interfaces that were counted. */
    public static function ifaceKey(array $interfaces): string
    {
        $interfaces = array_values(array_unique(array_map('strval', $interfaces)));
        sort($interfaces);

        return substr(sha1(implode(',', $interfaces)), 0, 16);
    }
}
