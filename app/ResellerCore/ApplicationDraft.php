<?php

namespace App\ResellerCore;

use Illuminate\Database\Eloquent\Model;

class ApplicationDraft extends Model
{
    protected $table = 'reseller_application_drafts';

    protected $fillable = ['user_id', 'form_version_id', 'payload'];

    protected $hidden = ['payload'];

    protected $casts = ['payload' => 'encrypted:array'];
}
