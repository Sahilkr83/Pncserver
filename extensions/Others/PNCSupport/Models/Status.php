<?php

namespace Paymenter\Extensions\Others\PNCSupport\Models;

use Illuminate\Database\Eloquent\Model;

class Status extends Model
{
    public const BEHAVIORS = [
        'open' => 'Open (needs attention)',
        'waiting_customer' => 'Waiting for customer',
        'waiting_staff' => 'Waiting for staff',
        'on_hold' => 'On hold (SLA paused)',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ];

    protected $table = 'pncsupport_statuses';

    protected $fillable = ['key', 'name', 'color', 'behavior', 'is_default', 'is_system', 'sort_order'];

    protected $casts = ['is_default' => 'boolean', 'is_system' => 'boolean'];

    protected static function booted(): void
    {
        // Exactly one default status for new tickets.
        static::saved(function (Status $status) {
            if ($status->is_default) {
                static::where('id', '!=', $status->id)->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }
}
