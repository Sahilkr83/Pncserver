<?php

namespace Paymenter\Extensions\Others\PNCSupport\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    protected $table = 'pncsupport_departments';

    protected $fillable = [
        'name', 'slug', 'description', 'email', 'default_priority_id',
        'auto_assign', 'is_active', 'sort_order',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function staff()
    {
        return $this->belongsToMany(User::class, 'pncsupport_department_staff', 'department_id', 'user_id');
    }

    public function defaultPriority()
    {
        return $this->belongsTo(Priority::class, 'default_priority_id');
    }
}
