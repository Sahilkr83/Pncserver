<?php

namespace Paymenter\Extensions\Others\KYC\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'kyc_audit_logs';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    public function subject() { return $this->belongsTo(User::class, 'user_id'); }

    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
}
