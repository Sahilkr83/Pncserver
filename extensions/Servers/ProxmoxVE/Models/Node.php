<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class Node extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    protected $table = 'ext_proxmoxve_nodes';

    protected $fillable = [
        'cluster_id',
        'name',
        'status',
        'maxcpu',
        'maxmem',
        'maxdisk',
        'storage',
        'vm_count',
        'enabled',
        'ovh_account_id',
        'ovh_service_name',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'maxcpu' => 'integer',
            'maxmem' => 'integer',
            'maxdisk' => 'integer',
            'storage' => 'array',
            'vm_count' => 'integer',
            'enabled' => 'boolean',
            'ovh_account_id' => 'integer',
            'last_synced_at' => 'datetime',
        ];
    }

    public function cluster(): BelongsTo
    {
        return $this->belongsTo(Cluster::class);
    }

    public function ovhAccount(): BelongsTo
    {
        return $this->belongsTo(OvhAccount::class, 'ovh_account_id');
    }

    public function ipPools(): HasMany
    {
        return $this->hasMany(IpPool::class, 'node_id');
    }

    /**
     * Whether this node is backed by an OVH dedicated server (account bound
     * and the OVH service name known).
     */
    public function hasOvh(): bool
    {
        return $this->ovh_account_id !== null && !empty($this->ovh_service_name);
    }

    /**
     * IDs of storages on this node that support disk images.
     */
    public function diskStorages(): array
    {
        return collect($this->storage ?? [])
            ->filter(fn ($storage) => str_contains($storage['content'] ?? '', 'images'))
            ->pluck('storage')
            ->values()
            ->all();
    }

    /**
     * IDs of storages on this node that support vzdump backups.
     */
    public function backupStorages(): array
    {
        return collect($this->storage ?? [])
            ->filter(fn ($storage) => str_contains($storage['content'] ?? '', 'backup'))
            ->pluck('storage')
            ->values()
            ->all();
    }
}
