<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\VirtPanel\Models\Alert;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Throwable;

/**
 * IP health: finds the IPs in IP Storage that are wrong or unusable, from the data already stored
 * (nothing is read from Proxmox here; the Scan buttons keep the "found on VM" data fresh).
 *
 *   duplicate_ip      the same address is stored more than once
 *   in_use_elsewhere  assigned to one VM, but the scan found it on another VM
 *   free_but_in_use   free to give out, but the scan found a VM using it
 *   mac_mismatch      the VM uses another MAC than the one stored for the IP
 *   duplicate_mac     the same MAC is stored for more than one IP
 *   stale_assignment  assigned to a VM that no longer exists in the panel
 *   outside_subnet    the IP is not inside the subnet of its pool
 *   gateway_ip        the IP is the gateway of its pool (or its own gateway)
 *   network_address   the IP is the network or broadcast address of its pool
 *   no_gateway        in a pool, but neither the IP nor the pool has a gateway
 */
class IpHealthService
{
    public const CACHE_KEY = 'virtpanel:ip-health';

    public const ALERTED_KEY = 'virtpanel:ip-health-alerted';

    /** code => [severity, short title, what it means / what to do] */
    public const PROBLEMS = [
        'duplicate_ip' => ['error', 'Duplicate IP', 'This address is stored more than once. Keep one row and remove the others, otherwise it can be given to two VMs.'],
        'in_use_elsewhere' => ['error', 'Used by another VM', 'The scan found this IP on a different VM than the one it is assigned to. Check which VM is right; two VMs with one IP break both.'],
        'free_but_in_use' => ['error', 'Free but in use', 'This IP is free to give out, but a VM is using it. Reserve it so it is never handed to a second VM.'],
        'mac_mismatch' => ['error', 'MAC differs from the VM', 'The VM uses another MAC than the one stored here. A provider that binds IPs to MACs will not route it. Use the VM\'s MAC, or fix the VM.'],
        'duplicate_mac' => ['error', 'Duplicate MAC', 'The same MAC is stored for more than one IP. Give one of them a new MAC.'],
        'stale_assignment' => ['error', 'VM no longer exists', 'This IP is assigned to a VM that is gone from the panel. Release it so it can be used again.'],
        'outside_subnet' => ['error', 'Outside the pool subnet', 'The address does not belong to the subnet of its pool, so a VM given this IP would have no connectivity. Move it to the right pool or take it out of the pool.'],
        'gateway_ip' => ['error', 'Is the gateway', 'This address is the gateway of its pool. It cannot be given to a VM.'],
        'network_address' => ['error', 'Network / broadcast address', 'The first and last address of a subnet cannot be used by a VM.'],
        'no_gateway' => ['warning', 'No gateway', 'The IP and its pool have no gateway, so a VM given this IP cannot reach the network. Set a gateway on the pool or on the IP.'],
    ];

    /** Problems that make a FREE IP unsafe to hand out. */
    public const BLOCKING = ['duplicate_ip', 'free_but_in_use', 'duplicate_mac', 'outside_subnet', 'gateway_ip', 'network_address'];

    /** Result kept for the rest of this request, so checking thousands of IPs reads the cache once. */
    private static ?array $memo = null;

    public static function forget(): void
    {
        self::$memo = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * IP id => list of problem codes (only IPs with a problem). Cached for 10 minutes and dropped
     * whenever an IP changes.
     *
     * @return array<int, array<int, string>>
     */
    public static function map(bool $fresh = false): array
    {
        if ($fresh) {
            self::forget();
        }

        if (self::$memo !== null) {
            return self::$memo;
        }

        try {
            return self::$memo = Cache::remember(self::CACHE_KEY, 600, fn () => (new self)->compute());
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** @return array<int, array<int, string>> */
    public function compute(): array
    {
        $ips = IpAddress::query()->get([
            'id', 'ip_pool_id', 'address', 'gateway', 'mac', 'assigned_server_id', 'reserved',
            'detected_cluster_id', 'detected_vmid', 'detected_mac', 'detected_at',
        ]);

        if ($ips->isEmpty()) {
            return [];
        }

        $pools = IpPool::query()->get(['id', 'gateway', 'netmask'])->keyBy('id');
        $subnets = [];

        foreach ($pools as $pool) {
            $subnets[$pool->id] = $this->parseSubnet($pool->subnet());
        }

        $servers = Server::query()
            ->whereIn('id', $ips->pluck('assigned_server_id')->filter()->unique()->all())
            ->get(['id', 'cluster_id', 'vmid', 'status'])
            ->keyBy('id');

        $byAddress = $ips->groupBy(fn (IpAddress $ip) => strtolower((string) $ip->address));
        $byMac = $ips->filter(fn (IpAddress $ip) => !empty($ip->mac))->groupBy(fn (IpAddress $ip) => strtoupper((string) $ip->mac));

        $map = [];
        $add = function (IpAddress $ip, string $code) use (&$map) {
            $map[$ip->id][] = $code;
        };

        foreach ($ips as $ip) {
            if ($byAddress[strtolower((string) $ip->address)]->count() > 1) {
                $add($ip, 'duplicate_ip');
            }

            if (!empty($ip->mac) && $byMac[strtoupper((string) $ip->mac)]->count() > 1) {
                $add($ip, 'duplicate_mac');
            }

            if (!empty($ip->detected_mac) && !empty($ip->mac) && strcasecmp($ip->detected_mac, $ip->mac) !== 0) {
                $add($ip, 'mac_mismatch');
            }

            if ($ip->assigned_server_id !== null) {
                $server = $servers->get($ip->assigned_server_id);

                if (!$server) {
                    $add($ip, 'stale_assignment');
                } elseif ($ip->detected_vmid && $ip->detected_cluster_id
                    && ((int) $ip->detected_vmid !== (int) $server->vmid || (int) $ip->detected_cluster_id !== (int) $server->cluster_id)) {
                    $add($ip, 'in_use_elsewhere');
                }
            } elseif (!$ip->reserved && $ip->detected_at !== null) {
                $add($ip, 'free_but_in_use');
            }

            $pool = $ip->ip_pool_id ? $pools->get($ip->ip_pool_id) : null;

            if ($pool) {
                $subnet = $subnets[$pool->id] ?? null;

                if ($subnet && !$this->inSubnet($ip->address, $subnet)) {
                    $add($ip, 'outside_subnet');
                } elseif ($subnet && $this->isNetworkOrBroadcast($ip->address, $subnet)) {
                    $add($ip, 'network_address');
                }

                $gw = trim((string) ($ip->gateway ?: $pool->gateway));

                if ($gw !== '' && strcasecmp($gw, (string) $ip->address) === 0) {
                    $add($ip, 'gateway_ip');
                } elseif (trim((string) $pool->gateway) !== '' && strcasecmp(trim((string) $pool->gateway), (string) $ip->address) === 0) {
                    $add($ip, 'gateway_ip');
                }

                if ($gw === '') {
                    $add($ip, 'no_gateway');
                }
            }
        }

        foreach ($map as $id => $codes) {
            $map[$id] = array_values(array_unique($codes));
        }

        return $map;
    }

    /** Problems of one IP: list of [code, severity, title, text]. */
    public static function forIp(IpAddress $ip): array
    {
        $codes = self::map()[$ip->id] ?? [];
        $out = [];

        foreach ($codes as $code) {
            [$severity, $title, $text] = self::PROBLEMS[$code] ?? ['warning', $code, ''];
            $out[] = ['code' => $code, 'severity' => $severity, 'title' => $title, 'text' => $text . self::extra($ip, $code)];
        }

        usort($out, fn ($a, $b) => ($a['severity'] === 'error' ? 0 : 1) <=> ($b['severity'] === 'error' ? 0 : 1));

        return $out;
    }

    /** Case-specific sentence added to the general text. */
    private static function extra(IpAddress $ip, string $code): string
    {
        return match ($code) {
            'mac_mismatch' => ' Stored: ' . $ip->mac . ' · on the VM: ' . $ip->detected_mac . '.',
            'in_use_elsewhere' => ' Found on ' . ($ip->detected_vm ?: 'VMID ' . $ip->detected_vmid) . ' (VMID ' . $ip->detected_vmid . ').',
            'free_but_in_use' => ' Found on ' . ($ip->detected_vm ?: 'a VM') . '.',
            default => '',
        };
    }

    /**
     * Totals for the summary strip.
     *
     * @return array{errors: int, warnings: int, ips: int, by_code: array<string, int>}
     */
    public static function summary(): array
    {
        $map = self::map();
        $byCode = [];
        $errors = $warnings = 0;

        foreach ($map as $codes) {
            $worst = 'warning';

            foreach ($codes as $code) {
                $byCode[$code] = ($byCode[$code] ?? 0) + 1;

                if ((self::PROBLEMS[$code][0] ?? 'warning') === 'error') {
                    $worst = 'error';
                }
            }

            $worst === 'error' ? $errors++ : $warnings++;
        }

        arsort($byCode);

        return ['errors' => $errors, 'warnings' => $warnings, 'ips' => count($map), 'by_code' => $byCode];
    }

    /** IDs of the IPs that have at least one problem of the given code (all problems when null). */
    public static function idsWith(?string $code = null): array
    {
        $ids = [];

        foreach (self::map() as $id => $codes) {
            if ($code === null || in_array($code, $codes, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** True when the IP has a problem that makes it unsafe to give to a VM. */
    public static function isBlocked(int $ipId): bool
    {
        return array_intersect(self::map()[$ipId] ?? [], self::BLOCKING) !== [];
    }

    /**
     * Admin alert for problems that are new since the last check (an e-mail, if the event is on in Settings).
     * A problem that stays does not repeat; one that was fixed and comes back alerts again.
     */
    public function alertNew(): int
    {
        $map = self::map(true);
        $current = [];

        foreach ($map as $id => $codes) {
            foreach ($codes as $code) {
                if ((self::PROBLEMS[$code][0] ?? '') === 'error') {
                    $current[] = $id . ':' . $code;
                }
            }
        }

        $previous = (array) Cache::get(self::ALERTED_KEY, []);
        $new = array_values(array_diff($current, $previous));

        Cache::forever(self::ALERTED_KEY, $current);

        if ($new === []) {
            return 0;
        }

        $byCode = [];
        $examples = [];
        $addresses = IpAddress::whereIn('id', array_map(fn ($k) => (int) explode(':', $k)[0], array_slice($new, 0, 400)))->pluck('address', 'id');

        foreach ($new as $key) {
            [$id, $code] = explode(':', $key, 2);
            $byCode[$code] = ($byCode[$code] ?? 0) + 1;

            if (count($examples) < 10 && isset($addresses[(int) $id])) {
                $examples[] = $addresses[(int) $id] . ' (' . (self::PROBLEMS[$code][1] ?? $code) . ')';
            }
        }

        $parts = [];
        foreach ($byCode as $code => $n) {
            $parts[] = $n . ' × ' . (self::PROBLEMS[$code][1] ?? $code);
        }

        $message = count($new) . ' new IP problem(s): ' . implode(', ', $parts) . '. Examples: ' . implode(', ', $examples) . '. See VirtPanel → IP Storage → Problems.';

        try {
            Alert::record(null, 'ips', 'warning', $message);
            (new AdminNotifier)->notifyAdmin('ip_problem', 'IP problems found in IP Storage', $message, 'warning');
        } catch (Throwable $e) {
            report($e);
        }

        return count($new);
    }

    /** @return array{0: string, 1: int}|null [network packed binary, prefix] */
    private function parseSubnet(?string $subnet): ?array
    {
        if (!$subnet || !str_contains($subnet, '/')) {
            return null;
        }

        [$base, $prefix] = explode('/', $subnet, 2);
        $packed = @inet_pton($base);

        return $packed === false ? null : [$packed, (int) $prefix];
    }

    /** @param  array{0: string, 1: int}  $subnet */
    private function inSubnet(string $address, array $subnet): bool
    {
        $packed = @inet_pton($address);

        if ($packed === false || strlen($packed) !== strlen($subnet[0])) {
            return false;
        }

        return $this->mask($packed, $subnet[1]) === $this->mask($subnet[0], $subnet[1]);
    }

    /** @param  array{0: string, 1: int}  $subnet */
    private function isNetworkOrBroadcast(string $address, array $subnet): bool
    {
        $packed = @inet_pton($address);

        // Only IPv4 pools of /30 or bigger have unusable first / last addresses.
        if ($packed === false || strlen($packed) !== 4 || $subnet[1] > 30 || $subnet[1] < 8) {
            return false;
        }

        $long = ip2long($address);
        $mask = -1 << (32 - $subnet[1]);
        $network = $long & $mask;
        $broadcast = $network | (~$mask & 0xFFFFFFFF);

        return $long === $network || $long === $broadcast;
    }

    private function mask(string $packed, int $prefix): string
    {
        $out = '';
        $bytes = str_split($packed);

        foreach ($bytes as $i => $byte) {
            $bits = max(0, min(8, $prefix - $i * 8));
            $out .= chr(ord($byte) & ((0xFF << (8 - $bits)) & 0xFF));
        }

        return $out;
    }
}
