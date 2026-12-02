<?php

namespace Paymenter\Extensions\Others\PNCSupport\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Internal note. Lives in its own table (never in ticket_messages), so no
 * customer-facing query, email or API can ever return it.
 */
class Note extends Model
{
    public $timestamps = false;

    protected $table = 'pncsupport_notes';

    protected $fillable = ['ticket_id', 'user_id', 'body'];

    protected $casts = ['created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
