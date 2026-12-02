<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class IpRotationRequest extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    protected $table = 'ext_virtpanel_ip_rotation_requests';

    protected $fillable = [
        'server_id',
        'user_id',
        'ip_address_id',
        'old_ip',
        'new_ip_address_id',
        'new_ip',
        'ip_pool_id',
        'status',
        'admin_notes',
        'requested_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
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

    public function ipAddress(): BelongsTo
    {
        return $this->belongsTo(IpAddress::class);
    }

    public function newIpAddress(): BelongsTo
    {
        return $this->belongsTo(IpAddress::class, 'new_ip_address_id');
    }

    public function pool(): BelongsTo
    {
        return $this->belongsTo(IpPool::class, 'ip_pool_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function markResolved(string $status): void
    {
        $this->update([
            'status' => $status,
            'resolved_at' => now(),
        ]);
    }
}
