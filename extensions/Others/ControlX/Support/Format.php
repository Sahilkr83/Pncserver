<?php

namespace Paymenter\Extensions\Others\ControlX\Support;

final class Format
{
    public static function bytes(?float $bytes, int $precision = 1): string
    {
        if ($bytes === null) {
            return '-';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, $i === 0 ? 0 : $precision) . ' ' . $units[$i];
    }

    /** Input is bytes per second; shown as bits per second (network convention). */
    public static function speed(?float $bytesPerSecond): string
    {
        if ($bytesPerSecond === null) {
            return '-';
        }
        $bits = $bytesPerSecond * 8;
        $units = ['bit/s', 'Kbit/s', 'Mbit/s', 'Gbit/s'];
        $i = 0;
        while ($bits >= 1000 && $i < count($units) - 1) {
            $bits /= 1000;
            $i++;
        }

        return round($bits, $i === 0 ? 0 : 2) . ' ' . $units[$i];
    }

    public static function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '-';
        }
        $d = intdiv($seconds, 86400);
        $h = intdiv($seconds % 86400, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;
        if ($d > 0) {
            return "{$d}d {$h}h {$m}m {$s}s";
        }
        if ($h > 0) {
            return "{$h}h {$m}m {$s}s";
        }

        return "{$m}m {$s}s";
    }

    public static function percent(?float $part, ?float $total): ?float
    {
        if ($part === null || $total === null || $total <= 0) {
            return null;
        }

        return round(min(100, max(0, $part / $total * 100)), 1);
    }

    /** Live-ticking uptime element: server renders the base value, a small script counts up every second. */
    public static function liveUptime(?array $latest, ?\Carbon\CarbonInterface $heartbeat, bool $online): string
    {
        if (! $online || ! isset($latest['uptime']) || $heartbeat === null) {
            return '-';
        }

        return '<b data-cx-uptime data-up="' . (int) $latest['uptime'] . '" data-hb="' . $heartbeat->getTimestamp()
            . '" data-now="' . time() . '">' . e(self::duration((int) $latest['uptime'] + max(0, time() - $heartbeat->getTimestamp()))) . '</b>';
    }
}
