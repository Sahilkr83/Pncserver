<?php

namespace Paymenter\Extensions\Others\ControlX\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user (client) who was given access to one VPS by an administrator. Viewing is implied; the rest is per flag. */
class VpsAccess extends Model
{
    protected $table = 'controlx_access';

    protected $guarded = [];

    protected $casts = ['can_restart' => 'boolean', 'can_password' => 'boolean', 'can_rename' => 'boolean', 'can_disconnect' => 'boolean', 'can_connect' => 'boolean'];

    public function vps(): BelongsTo
    {
        return $this->belongsTo(MonitoredVps::class, 'vps_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public static function forUser(?int $userId, int $vpsId): ?self
    {
        if (! $userId) {
            return null;
        }

        return self::where('user_id', $userId)->where('vps_id', $vpsId)->first();
    }
}
