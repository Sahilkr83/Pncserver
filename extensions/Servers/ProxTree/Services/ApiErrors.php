<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Groups recurring control-plane failures (table proxtree_api_errors).
 * Only the sanitized exception message is stored — never request bodies,
 * tokens or credentials (ControlPlaneException messages already carry only
 * status, error code and a truncated CP message).
 */
final class ApiErrors
{
    public static function record(?int $serverId, string $operation, Throwable $e): void
    {
        if (!Schema::ready()) {
            return;
        }

        try {
            $status = $e instanceof ControlPlaneException ? $e->status : null;
            // Strip digits/ids so "same error, different id" groups together.
            $message = Str::limit(preg_replace('/[0-9a-f]{8,}|\d+/i', '#', $e->getMessage()) ?? '', 300, '');
            $signature = md5(($serverId ?? 0) . '|' . $operation . '|' . ($status ?? 0) . '|' . $message);

            $updated = DB::table('proxtree_api_errors')
                ->where('signature', $signature)
                ->update(['occurrences' => DB::raw('occurrences + 1'), 'last_seen_at' => now()]);

            if (!$updated) {
                DB::table('proxtree_api_errors')->insert([
                    'server_id' => $serverId,
                    'operation' => Str::limit($operation, 120, ''),
                    'signature' => $signature,
                    'http_status' => $status ?: null,
                    'message' => $message,
                    'occurrences' => 1,
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                ]);
            }
        } catch (Throwable $t) {
            // never propagate
        }
    }
}
