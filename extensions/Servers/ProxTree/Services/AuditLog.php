<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Append-only admin audit trail (table proxtree_audit_logs). Writing can never
 * throw into the caller; secrets are stripped before anything is stored.
 * There is deliberately no update/delete API here.
 */
final class AuditLog
{
    private const SECRET_KEY = '/pass|token|secret|authorization|api[_-]?key|private|credential|cookie/i';

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function record(string $action, ?string $targetType = null, string|int|null $targetId = null, string $outcome = 'success', array $metadata = []): void
    {
        if (!Schema::ready()) {
            return;
        }

        try {
            $json = json_encode(self::redact($metadata), JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

            DB::table('proxtree_audit_logs')->insert([
                'user_id' => auth()->id(),
                'action' => Str::limit($action, 80, ''),
                'target_type' => $targetType !== null ? Str::limit($targetType, 60, '') : null,
                'target_id' => $targetId !== null ? Str::limit((string) $targetId, 120, '') : null,
                'outcome' => in_array($outcome, ['success', 'failed', 'denied'], true) ? $outcome : 'failed',
                'metadata' => $json === false || $json === '[]' ? null : Str::limit($json, 4000, ''),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            SafeLog::warning('ProxTree: audit write failed: ' . Str::limit($e->getMessage(), 150));
        }
    }

    /**
     * Recursively drop secret-looking keys and truncate long strings.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function redact(array $data, int $depth = 0): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY, $key)) {
                $out[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $out[$key] = $depth >= 4 ? '[nested]' : self::redact($value, $depth + 1);
            } elseif (is_scalar($value) || $value === null) {
                $out[$key] = is_string($value) ? Str::limit($value, 300) : $value;
            } else {
                $out[$key] = '[object]';
            }
        }

        return $out;
    }
}
