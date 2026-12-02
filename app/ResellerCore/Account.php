<?php

namespace App\ResellerCore;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    public const STATUSES = ['pending_activation', 'active', 'suspended'];

    protected $table = 'resellers';

    protected $casts = ['funding_minor' => 'integer', 'activated_at' => 'datetime'];

    public function application()
    {
        return $this->belongsTo(Application::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
