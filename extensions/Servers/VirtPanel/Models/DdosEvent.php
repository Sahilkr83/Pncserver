<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DdosEvent extends Model
{
    protected $table = 'ext_virtpanel_ddos_events';

    protected $fillable = [
        'server_id',
        'strike',
        'action',
        'direction',
        'peak_mbps',
        'duration_minutes',
        'status',
        'started_at',
        'ends_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'strike' => 'integer',
            'peak_mbps' => 'float',
            'duration_minutes' => 'integer',
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'server_id');
    }
}
