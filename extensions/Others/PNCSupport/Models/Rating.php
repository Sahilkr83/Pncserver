<?php

namespace Paymenter\Extensions\Others\PNCSupport\Models;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Rating extends Model
{
    public $timestamps = false;

    protected $table = 'pncsupport_ratings';

    protected $fillable = ['ticket_id', 'user_id', 'rating', 'feedback', 'assigned_to'];

    protected $casts = ['created_at' => 'datetime'];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
