<?php

namespace Paymenter\Extensions\Others\ControlX\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VpsCommand extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_DISPATCHED = 'dispatched';
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_TIMED_OUT = 'timed_out';

    protected $table = 'controlx_commands';

    protected $guarded = [];

    protected $hidden = ['secret'];

    protected $casts = [
        'meta' => 'array',
        'expires_at' => 'datetime',
        'dispatched_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function vps(): BelongsTo
    {
        return $this->belongsTo(MonitoredVps::class, 'vps_id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_DISPATCHED, self::STATUS_RUNNING], true);
    }

    public function typeLabel(): string
    {
        return $this->type === 'set_password' ? 'Password change' : 'Restart';
    }

    /** Label shown to administrators. */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending',
            self::STATUS_DISPATCHED, self::STATUS_RUNNING => 'In progress',
            self::STATUS_SUCCESS => 'Successful',
            self::STATUS_FAILED => 'Failed',
            self::STATUS_TIMED_OUT => 'Timed out',
            default => ucfirst((string) $this->status),
        };
    }
}
