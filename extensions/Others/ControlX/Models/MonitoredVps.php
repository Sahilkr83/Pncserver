<?php

namespace Paymenter\Extensions\Others\ControlX\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Paymenter\Extensions\Others\ControlX\Support\Settings;

class MonitoredVps extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVOKED = 'revoked';

    protected $table = 'controlx_vps';

    protected $guarded = [];

    protected $hidden = ['credential_hash', 'pairing_token_hash'];

    protected $casts = [
        'latest' => 'array',
        'pairing_expires_at' => 'datetime',
        'pairing_used_at' => 'datetime',
        'registered_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_heartbeat_at' => 'datetime',
    ];

    public function metrics(): HasMany
    {
        return $this->hasMany(VpsMetric::class, 'vps_id');
    }

    public function access(): HasMany
    {
        return $this->hasMany(VpsAccess::class, 'vps_id');
    }

    public function commands(): HasMany
    {
        return $this->hasMany(VpsCommand::class, 'vps_id');
    }

    /** Online = active agent that sent a heartbeat/metrics within the offline threshold. */
    public function isOnline(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && $this->last_heartbeat_at !== null
            && $this->last_heartbeat_at->getTimestamp() >= time() - Settings::offlineThreshold();
    }

    /** One of: pending, online, offline, revoked. */
    public function connectionState(): string
    {
        if ($this->status === self::STATUS_REVOKED) {
            return 'revoked';
        }
        if ($this->status === self::STATUS_PENDING) {
            return 'pending';
        }

        return $this->isOnline() ? 'online' : 'offline';
    }

    public function stateLabel(): string
    {
        return match ($this->connectionState()) {
            'online' => 'Online',
            'offline' => 'Offline',
            'pending' => 'Waiting for agent',
            'revoked' => 'Disconnected',
            default => ucfirst($this->connectionState()),
        };
    }
}
