<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One invitation / grant of access to a VPS for a user other than its owner.
 * Never audited: it has its own trail (mails, task actor).
 */
class Share extends Model
{
    protected $table = 'ext_virtpanel_shares';

    protected $fillable = [
        'server_id',
        'service_id',
        'owner_user_id',
        'user_id',
        'email',
        'token_hash',
        'permissions',
        'status',
        'expires_at',
        'accepted_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'server_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isExpired(): bool
    {
        return $this->status === 'pending' && $this->expires_at !== null && $this->expires_at->isPast();
    }
}
