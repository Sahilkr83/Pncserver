<?php

namespace App\ResellerCore;

use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Application extends Model
{
    public const OPEN = ['pending', 'under_review', 'needs_information'];

    public const STATUSES = ['pending', 'under_review', 'needs_information', 'approved', 'rejected', 'withdrawn'];

    protected $table = 'reseller_applications';

    protected $casts = ['answers' => 'array', 'funding_minor' => 'integer'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function form()
    {
        return $this->belongsTo(FormVersion::class, 'form_version_id');
    }

    public function events()
    {
        return $this->hasMany(Activity::class)->orderBy('id');
    }
}
