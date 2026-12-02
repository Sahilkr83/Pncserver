<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Models;

use Illuminate\Database\Eloquent\Model;

class TrialException extends Model
{
    protected $table = 'pnc_trial_exceptions';

    protected $guarded = [];
}
