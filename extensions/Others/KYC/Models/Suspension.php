<?php

namespace Paymenter\Extensions\Others\KYC\Models;

use App\Models\Service;
use Illuminate\Database\Eloquent\Model;

/** A running service that KYC switched off because the customer missed the deadline. Used to switch exactly these back on. */
class Suspension extends Model
{
    protected $table = 'kyc_suspensions';

    protected $guarded = [];

    protected $casts = ['suspended_at' => 'datetime', 'restored_at' => 'datetime'];

    public function service() { return $this->belongsTo(Service::class); }
}
