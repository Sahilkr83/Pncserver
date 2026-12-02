<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrafficRequest extends Model
{
    protected $table = 'ext_virtpanel_traffic_requests';

    protected $fillable = [
        'server_id',
        'user_id',
        'plan_name',
        'extra_gb',
        'price',
        'status',
        'admin_notes',
        'requested_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'extra_gb' => 'integer',
            'requested_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
