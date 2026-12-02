<?php

namespace Paymenter\Extensions\Others\ControlX\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates an agent request:
 *   Authorization: Bearer <vps id>.<secret>
 *   X-ControlX-Timestamp: <unix time>   (must be within +-5 minutes)
 *   X-ControlX-Nonce: <random>          (each nonce is accepted only once -> replay protection)
 * Only a SHA-256 hash of the secret is stored on the server.
 */
class AuthenticateAgent
{
    private const MAX_BODY = 16384;
    private const MAX_SKEW = 300;

    public function handle(Request $request, Closure $next): Response
    {
        if ((int) $request->header('Content-Length', 0) > self::MAX_BODY || strlen($request->getContent()) > self::MAX_BODY) {
            return $this->deny('payload_too_large', 413);
        }

        $token = (string) $request->bearerToken();
        if (! preg_match('/^(\d{1,18})\.([A-Za-z0-9]{40,128})$/', $token, $m)) {
            return $this->deny('invalid_credentials', 401);
        }

        $vps = MonitoredVps::find((int) $m[1]);
        $hash = hash('sha256', $m[2]);
        if (! $vps || ! $vps->credential_hash || ! hash_equals($vps->credential_hash, $hash)) {
            return $this->deny('invalid_credentials', 401);
        }
        if ($vps->status !== MonitoredVps::STATUS_ACTIVE) {
            // Credentials were valid once but have been revoked: tell the agent to stop for good.
            return $this->deny('revoked', 401);
        }

        $ts = (int) $request->header('X-ControlX-Timestamp', 0);
        if (abs(time() - $ts) > self::MAX_SKEW) {
            return $this->deny('clock_skew', 401, ['server_time' => time()]);
        }

        $nonce = (string) $request->header('X-ControlX-Nonce', '');
        if (! preg_match('/^[A-Za-z0-9-]{16,64}$/', $nonce)) {
            return $this->deny('bad_nonce', 400);
        }
        // Cache::add is atomic: the second request with the same nonce loses.
        if (! Cache::add('controlx:nonce:' . $vps->id . ':' . $nonce, 1, 900)) {
            return $this->deny('replayed_request', 409);
        }

        $request->attributes->set('controlx_vps', $vps);

        return $next($request);
    }

    private function deny(string $code, int $status, array $extra = []): Response
    {
        return response()->json(['error' => $code] + $extra, $status);
    }
}
