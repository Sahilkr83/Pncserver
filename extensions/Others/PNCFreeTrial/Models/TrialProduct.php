<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Models;

use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrialProduct extends Model
{
    protected $table = 'pnc_trial_products';

    protected $guarded = [];

    protected $casts = [
        'enabled' => 'boolean',
        'manual_approval' => 'boolean',
        'price' => 'decimal:2',
        'allowed_plan_ids' => 'array',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isPaid(): bool
    {
        return $this->mode === 'paid' && (float) $this->price > 0;
    }
}
