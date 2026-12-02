<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class OvhPurchase extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    /**
     * Purchase lifecycle: pending (cart/order in flight) → delivered | failed.
     */
    public const STATUSES = ['pending', 'delivered', 'failed'];

    protected $table = 'ext_proxmoxve_ovh_purchases';

    protected $fillable = [
        'ovh_account_id',
        'node_id',
        'ip',
        'order_id',
        'amount',
        'currency',
        'status',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(OvhAccount::class, 'ovh_account_id');
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }
}
