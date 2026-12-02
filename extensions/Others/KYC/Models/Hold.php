<?php

namespace Paymenter\Extensions\Others\KYC\Models;

use App\Models\Service;
use Illuminate\Database\Eloquent\Model;

class Hold extends Model
{
    protected $table = 'kyc_holds';

    protected $guarded = [];

    protected $casts = ['released_at' => 'datetime', 'suspended_at' => 'datetime', 'send_notification' => 'boolean'];

    public function service() { return $this->belongsTo(Service::class); }
}
