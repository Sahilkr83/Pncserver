<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class Template extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    protected $table = 'ext_virtpanel_templates';

    protected $fillable = [
        'cluster_id',
        'node',
        'vmid',
        'name',
        'description',
        'icon',
        'min_disk_gb',
        'cloudinit',
        'enabled',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'vmid' => 'integer',
            'min_disk_gb' => 'integer',
            'cloudinit' => 'boolean',
            'enabled' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function cluster(): BelongsTo
    {
        return $this->belongsTo(Cluster::class);
    }

    public function servers(): HasMany
    {
        return $this->hasMany(Server::class);
    }
}
