<?php

namespace Paymenter\Extensions\Others\PNCSupport\Models;

use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    protected $table = 'pncsupport_tags';

    protected $fillable = ['name', 'color'];
}
