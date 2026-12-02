<?php

namespace App\ResellerCore;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    protected $table = 'reseller_events';

    public $timestamps = false;

    protected $casts = ['created_at' => 'datetime', 'customer_visible' => 'boolean', 'metadata' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function record(User $actor, string $action, ?Application $application = null, ?string $message = null, bool $customerVisible = false, array $metadata = []): void
    {
        (new self)->forceFill([
            'actor_id' => $actor->id,
            'application_id' => $application?->id,
            'action' => $action,
            'message' => $message,
            'customer_visible' => $customerVisible,
            'metadata' => $metadata ?: null,
            'created_at' => now(),
        ])->saveOrFail();
    }
}
