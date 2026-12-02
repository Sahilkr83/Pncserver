<?php

namespace Paymenter\Extensions\Others\PNCSupport\Models;

use Illuminate\Database\Eloquent\Model;

class Priority extends Model
{
    protected $table = 'pncsupport_priorities';

    protected $fillable = ['key', 'name', 'color', 'weight', 'is_system'];

    protected $casts = ['is_system' => 'boolean'];
}
