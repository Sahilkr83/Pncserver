<?php

namespace Paymenter\Extensions\Others\ControlX\Models;

use Illuminate\Database\Eloquent\Model;

class VpsMetric extends Model
{
    protected $table = 'controlx_metrics';

    public $timestamps = false;

    protected $guarded = [];
}
