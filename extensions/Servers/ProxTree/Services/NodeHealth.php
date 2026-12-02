<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Node health state machine. Data source is exactly what GET /v1/nodes
 * returns (status, last_heartbeat_at); nothing is measured or invented.
 * CPU / RAM / disk are not part of the API this addon uses, so they are
 * never shown as values.
 */
final class NodeHealth
{
    public const DEFAULT_THRESHOLD = 3;

    /**
     * Pure transition: online resets; otherwise failures accumulate and the
     * node is "degraded" until the threshold is reached, then "offline".
     *
     * @return array{state: string, failures: int}
     */
    public static function evaluate(string $reportedStatus, int $previousFailures, int $threshold): array
    {
        $threshold = max(1, $threshold);

        if ($reportedStatus === 'online') {
            return ['state' => 'online', 'failures' => 0];
        }

        $failures = $previousFailures + 1;

        return ['state' => $failures >= $threshold ? 'offline' : 'degraded', 'failures' => $failures];
    }

    public static function threshold(array $serverSettings): int
    {
        $value = (int) ($serverSettings['node_failure_threshold'] ?? 0);

        return $value >= 1 && $value <= 20 ? $value : self::DEFAULT_THRESHOLD;
    }

    /**
     * Persist one observation. Returns the new state and whether it just
     * crossed into/out of "offline" (the only transitions worth alerting).
     *
     * @return array{state: string, failures: int, became_offline: bool, recovered: bool}
     */
    public static function record(int $serverId, array $node, int $threshold, ?int $responseMs): array
    {
        $nodeId = (string) ($node['id'] ?? '');
        $reported = (string) ($node['status'] ?? 'unknown');

        $previous = null;
        if (Schema::ready()) {
            try {
                $previous = DB::table('proxtree_node_checks')->where('server_id', $serverId)->where('node_id', $nodeId)->first();
            } catch (Throwable $e) {
                $previous = null;
            }
        }

        $result = self::evaluate($reported, (int) ($previous->consecutive_failures ?? 0), $threshold);
        $wasOffline = ($previous->state ?? null) === 'offline';

        if (Schema::ready()) {
            try {
                $row = [
                    'node_name' => Str::limit((string) ($node['name'] ?? $nodeId), 255, ''),
                    'reported_status' => Str::limit($reported, 20, ''),
                    'state' => $result['state'],
                    'consecutive_failures' => min($result['failures'], 65000),
                    'response_ms' => $responseMs,
                    'error' => $result['state'] === 'online' ? null : Str::limit('Node reports status "' . $reported . '"', 255, ''),
                    'checked_at' => now(),
                ];
                if ($result['state'] === 'online') {
                    $row['last_ok_at'] = now();
                }

                DB::table('proxtree_node_checks')->updateOrInsert(['server_id' => $serverId, 'node_id' => $nodeId], $row);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $result + [
            'became_offline' => $result['state'] === 'offline' && !$wasOffline,
            'recovered' => $result['state'] === 'online' && $wasOffline,
        ];
    }

    /**
     * @return array<string, object> keyed by node id
     */
    public static function states(int $serverId): array
    {
        if (!Schema::ready()) {
            return [];
        }

        try {
            return DB::table('proxtree_node_checks')->where('server_id', $serverId)->get()->keyBy('node_id')->all();
        } catch (Throwable $e) {
            return [];
        }
    }
}
