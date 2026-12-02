<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Models;

use Illuminate\Database\Eloquent\Model;

class TrialLog extends Model
{
    protected $table = 'pnc_trial_logs';

    protected $guarded = [];

    public $timestamps = false;
}
