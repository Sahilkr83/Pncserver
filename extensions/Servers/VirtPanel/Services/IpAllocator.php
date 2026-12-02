<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Illuminate\Support\Collection;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;

/**
 * Auto-assign rules: which free IP a new VPS (or the Find free IP button) gets first.
 *
 * Order of the decision:
 *   1. IPs with a problem that makes them unsafe (duplicate, outside the subnet, gateway, in use by a VM...) are skipped.
 *   2. IPs matching a "Hold back" rule are skipped.
 *   3. The rest is ranked by the rules in VirtPanel → Settings → IP addresses (first matching "Use first" rule wins;
 *      "Use last" IPs go to the end).
 *   4. Inside the same rank the strategy decides (pool order, lowest IP, fill a series, spread over the series, random).
 */
class IpAllocator
{
    public const STRATEGIES = [
        'pool_order' => 'Pool order (as before)',
        'lowest' => 'Lowest IP first',
        'fill_series' => 'Fill one series before starting the next',
        'spread_series' => 'Spread over the series (most free first)',
        'random' => 'Random',
    ];

    public const ACTIONS = [
        'first' => 'Use first',
        'last' => 'Use last',
        'hold' => 'Hold back (never assign)',
    ];

    /** How many free IPs the last order() call skipped (problems + hold rules). */
    public static int $lastSkipped = 0;

    public static function strategy(): string
    {
        $value = (string) Setting::get('ip_alloc_strategy', 'pool_order');

        return isset(self::STRATEGIES[$value]) ? $value : 'pool_order';
    }

    public static function skipProblems(): bool
    {
        return (int) Setting::get('ip_alloc_skip_problems', 1) === 1;
    }

    public static function sameSeries(): bool
    {
        return (int) Setting::get('ip_alloc_same_series', 0) === 1;
    }

    /** @return array<int, array{type: string, target: string, action: string}> */
    public static function rules(): array
    {
        $raw = Setting::get('ip_alloc_rules', '[]');
        $list = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        $rules = [];

        foreach ((array) $list as $rule) {
            $type = (string) ($rule['type'] ?? '');
            $target = trim((string) ($rule['target'] ?? ''));
            $action = (string) ($rule['action'] ?? 'first');

            if (in_array($type, ['pool', 'series'], true) && $target !== '' && isset(self::ACTIONS[$action])) {
                $rules[] = ['type' => $type, 'target' => $target, 'action' => $action];
            }
        }

        return $rules;
    }

    /** Is this free IP allowed to be given out at all (no unsafe problem, not held back)? */
    public static function usable(IpAddress $ip, ?array $rules = null): bool
    {
        if (self::skipProblems() && IpHealthService::isBlocked((int) $ip->id)) {
            return false;
        }

        foreach ($rules ?? self::rules() as $rule) {
            if ($rule['action'] === 'hold' && self::matches($rule, $ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Filter and order candidate free IPs.
     *
     * @param  Collection<int, IpAddress>  $candidates
     * @param  string|null  $strategy  null = the strategy from Settings
     * @return Collection<int, IpAddress>
     */
    public function order(Collection $candidates, ?string $strategy = null): Collection
    {
        $rules = self::rules();
        $strategy = $strategy && isset(self::STRATEGIES[$strategy]) ? $strategy : self::strategy();

        $usable = $candidates->filter(fn (IpAddress $ip) => self::usable($ip, $rules))->values();
        self::$lastSkipped = $candidates->count() - $usable->count();

        // Free IPs per series (for fill / spread)
        $freeBySeries = $usable->countBy(fn (IpAddress $ip) => (string) $ip->series);
        $position = [];

        foreach ($usable as $i => $ip) {
            $position[$ip->id] = $i;
        }

        $rank = function (IpAddress $ip) use ($rules): int {
            $rank = 1000;

            foreach ($rules as $i => $rule) {
                if (!self::matches($rule, $ip)) {
                    continue;
                }

                if ($rule['action'] === 'first') {
                    return $i;
                }

                if ($rule['action'] === 'last') {
                    $rank = 2000;
                }
            }

            return $rank;
        };

        return $usable->sort(function (IpAddress $a, IpAddress $b) use ($rank, $strategy, $freeBySeries, $position) {
            $byRank = $rank($a) <=> $rank($b);

            if ($byRank !== 0) {
                return $byRank;
            }

            $byStrategy = match ($strategy) {
                'lowest' => self::numeric($a->address) <=> self::numeric($b->address),
                'fill_series' => ($freeBySeries[(string) $a->series] ?? 0) <=> ($freeBySeries[(string) $b->series] ?? 0)
                    ?: strcmp((string) $a->series, (string) $b->series)
                    ?: self::numeric($a->address) <=> self::numeric($b->address),
                'spread_series' => ($freeBySeries[(string) $b->series] ?? 0) <=> ($freeBySeries[(string) $a->series] ?? 0)
                    ?: strcmp((string) $a->series, (string) $b->series)
                    ?: self::numeric($a->address) <=> self::numeric($b->address),
                'random' => random_int(-1, 1),
                default => 0,
            };

            return $byStrategy ?: ($position[$a->id] <=> $position[$b->id]);
        })->values();
    }

    /** Series of the IPs already picked for one VPS, used by the "keep a VPS's IPs in one series" option. */
    public function preferSeries(Collection $ordered, Collection $picked): Collection
    {
        if (!self::sameSeries() || $picked->isEmpty()) {
            return $ordered;
        }

        $series = $picked->pluck('series')->filter()->unique()->all();

        return $ordered->sortBy(fn (IpAddress $ip) => in_array($ip->series, $series, true) ? 0 : 1)->values();
    }

    /** @param  array{type: string, target: string, action: string}  $rule */
    private static function matches(array $rule, IpAddress $ip): bool
    {
        return $rule['type'] === 'pool'
            ? (string) $ip->ip_pool_id === $rule['target']
            : (string) $ip->series === $rule['target'];
    }

    private static function numeric(string $address): string
    {
        $packed = @inet_pton($address);

        // Same length for IPv4 and IPv6 so they compare as plain strings.
        return $packed === false ? '' : str_pad(bin2hex($packed), 32, '0', STR_PAD_LEFT);
    }
}
