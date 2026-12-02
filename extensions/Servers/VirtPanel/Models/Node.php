<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class Node extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    protected $table = 'ext_virtpanel_nodes';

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
        'stock_enabled',
        'stock_max_vms',
        'stock_max_memory_mib',
        'stock_max_disk_gb',
        'stock_max_cpu_cores',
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
            'stock_enabled' => 'boolean',
            'stock_max_vms' => 'integer',
            'stock_max_memory_mib' => 'integer',
            'stock_max_disk_gb' => 'integer',
            'stock_max_cpu_cores' => 'integer',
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
     * Whether this node has any stock limits configured.
     */
    public function hasStock(): bool
    {
        return $this->stock_enabled && (
            $this->stock_max_vms !== null ||
            $this->stock_max_memory_mib !== null ||
            $this->stock_max_disk_gb !== null ||
            $this->stock_max_cpu_cores !== null
        );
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
