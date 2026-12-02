<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Models;

use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Paymenter\Extensions\Others\PNCFreeTrial\Enums\TrialStatus;

class Trial extends Model
{
    protected $table = 'pnc_trials';

    protected $guarded = [];

    protected $casts = [
        'status' => TrialStatus::class,
        'provisioning_started_at' => 'datetime',
        'provisioned_at' => 'datetime',
        'started_at' => 'datetime',
        'expires_at' => 'datetime',
        'delete_after' => 'datetime',
        'deletion_verified_at' => 'datetime',
        'next_retry_at' => 'datetime',
        'provider_refs' => 'array',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(TrialRequest::class, 'request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Safety guard for every destructive operation: the service must be
     * the one this trial created. It must never be an unrelated or paid service.
     */
    public function ownsService(Service $service): bool
    {
        return $this->service_id !== null
            && (int) $this->service_id === (int) $service->id
            && (int) $service->user_id === (int) $this->user_id
            && (int) $service->product_id === (int) $this->product_id;
    }
}
