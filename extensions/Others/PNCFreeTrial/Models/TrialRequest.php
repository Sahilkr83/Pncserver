<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Models;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\PNCFreeTrial\Enums\RequestStatus;

class TrialRequest extends Model
{
    protected $table = 'pnc_trial_requests';

    protected $guarded = [];

    protected $casts = [
        'status' => RequestStatus::class,
        'config' => 'array',
        'risk_flags' => 'array',
        'price' => 'decimal:2',
        'terms_accepted_at' => 'datetime',
        'decided_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $request) {
            $request->uuid ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function trial(): HasOne
    {
        return $this->hasOne(Trial::class, 'request_id');
    }

    public function isPaid(): bool
    {
        return $this->mode === 'paid' && (float) $this->price > 0;
    }
}
