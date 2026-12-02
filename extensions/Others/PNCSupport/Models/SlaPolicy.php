<?php

namespace Paymenter\Extensions\Others\PNCSupport\Models;

use Illuminate\Database\Eloquent\Model;

class SlaPolicy extends Model
{
    protected $table = 'pncsupport_sla_policies';

    protected $fillable = [
        'name', 'priority_id', 'department_id', 'first_response_minutes',
        'resolution_minutes', 'escalate_after_minutes', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function priority()
    {
        return $this->belongsTo(Priority::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }
}
