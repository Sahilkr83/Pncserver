<?php

namespace App\ResellerCore;

use Illuminate\Database\Eloquent\Model;

class Settings extends Model
{
    protected $table = 'reseller_settings';

    public $timestamps = false;

    protected $casts = [
        'configuration' => 'array', 'draft_fields' => 'array', 'active_form_id' => 'integer',
        'revision' => 'integer', 'draft_revision' => 'integer', 'terms_version' => 'integer',
    ];

    public function activeForm()
    {
        return $this->belongsTo(FormVersion::class, 'active_form_id');
    }
}
