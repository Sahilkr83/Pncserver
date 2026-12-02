<?php

namespace Paymenter\Extensions\Others\ControlX\Services;

use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\ControlX\Models\AuditLog;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Paymenter\Extensions\Others\ControlX\Models\VpsCommand;
use Paymenter\Extensions\Others\ControlX\Support\Settings;

/** Retention: keeps the tables from growing without limit. Runs hourly via the Paymenter scheduler. */
class CleanupService
{
    public static function run(): array
    {
        $deleted = ['metrics' => 0, 'commands' => 0, 'audit' => 0];

        // Delete in batches so a large backlog never locks the table for long.
        $cutoff = time() - Settings::metricsRetentionDays() * 86400;
        for ($i = 0; $i < 200; $i++) {
            $n = DB::table('controlx_metrics')->where('ts', '<', $cutoff)->limit(5000)->delete();
            $deleted['metrics'] += $n;
            if ($n < 5000) {
                break;
            }
        }

        $auditCutoff = now()->subDays(Settings::auditRetentionDays());
        $deleted['commands'] = VpsCommand::where('created_at', '<', $auditCutoff)->delete();
        $deleted['audit'] = AuditLog::where('created_at', '<', $auditCutoff)->delete();

        // Expired, unused pairing tokens are useless: drop the hash.
        MonitoredVps::whereNotNull('pairing_token_hash')
            ->whereNull('pairing_used_at')
            ->where('pairing_expires_at', '<', now())
            ->update(['pairing_token_hash' => null]);

        return $deleted;
    }
}
