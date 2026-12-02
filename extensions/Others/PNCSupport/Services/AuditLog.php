<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

final class AuditLog
{
    /**
     * Never throws: auditing must not break the action being audited.
     */
    public static function record(string $action, ?string $targetType = null, $targetId = null, array $metadata = []): void
    {
        try {
            DB::table('pncsupport_audit_logs')->insert([
                'user_id' => auth()->id(),
                'action' => $action,
                'target_type' => $targetType,
                'target_id' => $targetId !== null ? (string) $targetId : null,
                'metadata' => $metadata ? json_encode($metadata) : null,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
