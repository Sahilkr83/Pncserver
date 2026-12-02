<?php

namespace Paymenter\Extensions\Others\KYC\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Verification extends Model
{
    protected $table = 'kyc_verifications';

    protected $guarded = [];

    protected $casts = [
        'submitted_at' => 'datetime', 'reviewed_at' => 'datetime',
        'deadline_at' => 'datetime', 'last_reminder_at' => 'datetime',
        'deadline_notified' => 'boolean',
        'doc_number' => 'encrypted',
    ];

    public function user() { return $this->belongsTo(User::class); }

    public function documents() { return $this->hasMany(Document::class, 'verification_id'); }

    public function holds() { return $this->hasMany(Hold::class, 'user_id', 'user_id'); }

    /** e.g. "••••••••1234" - never show the full number outside the staff document viewer. */
    public function getMaskedNumberAttribute(): ?string
    {
        try {
            $n = (string) $this->doc_number;
        } catch (\Throwable) {
            return null;
        }
        if ($n === '') {
            return null;
        }

        return str_repeat('•', max(0, strlen($n) - 4)) . substr($n, -4);
    }
}
