<?php

namespace Paymenter\Extensions\Others\KYC\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $table = 'kyc_documents';

    protected $guarded = [];

    protected $hidden = ['path'];

    public function verification() { return $this->belongsTo(Verification::class, 'verification_id'); }
}
