<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * IPs a proxy was rotated AWAY from, with the time of the rotation.
 *
 * Right after a rotation the old IP is free again and the control plane happily hands it to the
 * next rotation. During the cooldown (ProxTree → Settings → "Released IP cooldown") the add-on
 * keeps such IPs out of the replacement it picks. Stored per ProxTree server in the existing
 * proxtree_settings table (key "released_ips", JSON address => unix time).
 */
final class ReleasedIps
{
    private const TABLE = 'proxtree_settings';

    private const KEY = 'released_ips';

    /** Entries older than this are dropped whenever the list is written. */
    private const KEEP_DAYS = 400;

    /**
     * @return array<string, int> normalized address => unix time it was released, within $days
     */
    public static function recent(?int $serverId, int $days): array
    {
        if (!$serverId || $days <= 0) {
            return [];
        }

        $cut = time() - $days * 86400;

        return array_filter(self::read($serverId), fn ($at) => $at >= $cut);
    }

    public static function note(?int $serverId, string $address): void
    {
        $address = self::norm($address);
        if (!$serverId || $address === '') {
            return;
        }

        try {
            if (!AddonSettings::ready(true)) {
                return;
            }

            $list = self::read($serverId);
            $list[$address] = time();

            $cut = time() - self::KEEP_DAYS * 86400;
            $list = array_filter($list, fn ($at) => $at >= $cut);

            DB::table(self::TABLE)->updateOrInsert(
                ['server_id' => $serverId, 'key' => self::KEY],
                ['value' => json_encode((object) $list), 'updated_at' => now()],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @return array<string, int>
     */
    private static function read(int $serverId): array
    {
        try {
            if (!AddonSettings::ready()) {
                return [];
            }

            $raw = DB::table(self::TABLE)->where('server_id', $serverId)->where('key', self::KEY)->value('value');
            $decoded = $raw ? json_decode((string) $raw, true) : [];
            $out = [];
            foreach (is_array($decoded) ? $decoded : [] as $address => $at) {
                if ((int) $at > 0) {
                    $out[self::norm((string) $address)] = (int) $at;
                }
            }

            return $out;
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    private static function norm(string $address): string
    {
        $address = trim($address);
        $binary = @inet_pton($address);

        return $binary === false ? $address : (string) inet_ntop($binary);
    }
}
