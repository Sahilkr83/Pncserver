<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of the alert history (resource alerts, downtime, traffic, DDoS,
 * node/storage/IP-stock warnings). Never audited: it is a log itself.
 */
class Alert extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ext_virtpanel_alerts';

    protected $fillable = ['server_id', 'type', 'severity', 'message', 'meta', 'created_at'];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'server_id');
    }

    public static function record(?Server $server, string $type, string $severity, string $message, array $meta = []): self
    {
        return static::create([
            'server_id' => $server?->id,
            'type' => $type,
            'severity' => $severity,
            'message' => $message,
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }
}
