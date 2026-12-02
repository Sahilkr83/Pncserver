<?php

namespace App\ResellerCore;

use Illuminate\Database\Eloquent\Model;

class FormVersion extends Model
{
    protected $table = 'reseller_form_versions';

    public $timestamps = false;

    protected $casts = ['fields' => 'array', 'published_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
