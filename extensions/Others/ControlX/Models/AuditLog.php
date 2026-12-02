<?php

namespace Paymenter\Extensions\Others\ControlX\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLog extends Model
{
    protected $table = 'controlx_audit_logs';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'details' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Record a security-relevant event. Never pass secrets (tokens, credentials) in $details.
     */
    public static function record(string $action, ?MonitoredVps $vps = null, array $details = [], $user = null, ?string $ip = null): void
    {
        try {
            $user ??= Auth::user();
            self::create([
                'vps_id' => $vps?->id,
                'vps_name' => $vps?->name,
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'action' => $action,
                'ip' => $ip ?? request()?->ip(),
                'details' => $details ?: null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Auditing must never break the operation itself.
            report($e);
        }
    }
}
