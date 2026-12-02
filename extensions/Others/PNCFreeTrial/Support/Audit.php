<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Support;

use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialLog;

/**
 * Append-only audit trail. Secrets are stripped from context before saving.
 */
class Audit
{
    private const SECRET_KEYS = ['password', 'pass', 'token', 'secret', 'api_key', 'apikey', 'authorization', 'credentials', 'private_key'];

    public static function log(string $action, ?string $message = null, array $context = [], ?int $requestId = null, ?int $trialId = null, string $actor = 'auto'): TrialLog
    {
        $user = Auth::user();
        if ($actor === 'auto') {
            $actor = $user ? ($user->role_id ? 'admin' : 'customer') : 'system';
        }

        return TrialLog::create([
            'request_id' => $requestId,
            'trial_id' => $trialId,
            'actor_type' => $actor,
            'actor_id' => $actor === 'system' ? null : $user?->id,
            'action' => $action,
            'message' => $message,
            'context' => $context ? self::scrub($context) : null,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    public static function scrub(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match('/' . implode('|', self::SECRET_KEYS) . '/i', $key)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = self::scrub($value);
            }
        }

        return $data;
    }
}
