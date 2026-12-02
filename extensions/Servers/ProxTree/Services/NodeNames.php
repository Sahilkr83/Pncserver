<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Display names for control-plane nodes. The control plane has no rename endpoint,
 * so a name set here lives in Paymenter only: it is shown on the admin pages and at
 * checkout, while the control plane (and its alerts) keep the original name.
 */
final class NodeNames
{
    private const TABLE = 'proxtree_node_names';

    private static bool $known = false;

    /**
     * @param  bool  $migrateIfMissing  run the addon migrations when the table does not exist yet
     */
    public static function ready(bool $migrateIfMissing = false): bool
    {
        if (self::$known) {
            return true;
        }

        try {
            if (DbSchema::hasTable(self::TABLE)) {
                return self::$known = true;
            }

            if ($migrateIfMissing) {
                Schema::migrate();

                return self::$known = DbSchema::hasTable(self::TABLE);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return false;
    }

    /**
     * @return array<string, string> node id => display name ([] when none or the table is missing)
     */
    public static function all(?int $serverId): array
    {
        if (!$serverId || !self::ready()) {
            return [];
        }

        try {
            return DB::table(self::TABLE)->where('server_id', $serverId)->pluck('display_name', 'node_id')->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    public static function display(?int $serverId, string $nodeId, string $fallback): string
    {
        $name = trim((string) (self::all($serverId)[$nodeId] ?? ''));

        return $name !== '' ? $name : $fallback;
    }

    /**
     * Save a display name; an empty name removes it (the control-plane name is used again).
     *
     * @throws RuntimeException when the table cannot be created
     */
    public static function set(int $serverId, string $nodeId, ?string $name): void
    {
        if (!self::ready(true)) {
            throw new RuntimeException('The proxtree_node_names table could not be created. Run: php artisan migrate --path=extensions/Servers/ProxTree/database/migrations');
        }

        $name = trim((string) $name);

        if ($name === '') {
            DB::table(self::TABLE)->where('server_id', $serverId)->where('node_id', $nodeId)->delete();

            return;
        }

        DB::table(self::TABLE)->updateOrInsert(
            ['server_id' => $serverId, 'node_id' => $nodeId],
            ['display_name' => Str::limit($name, 120, ''), 'updated_at' => now()],
        );
    }
}
