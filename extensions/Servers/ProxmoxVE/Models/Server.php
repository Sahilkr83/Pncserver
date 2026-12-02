<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Models;

use App\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\OvhVmacService;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ProxmoxApiClient;

class Server extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    protected $table = 'ext_proxmoxve_servers';

    protected $fillable = [
        'service_id',
        'cluster_id',
        'node',
        'vmid',
        'template_id',
        'hostname',
        'username',
        'status',
        'ips',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'vmid' => 'integer',
            'ips' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withDefault();
    }

    public function isOrphan(): bool
    {
        return $this->service_id === null || $this->status === 'orphan';
    }

    public function cluster(): BelongsTo
    {
        return $this->belongsTo(Cluster::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'server_id');
    }

    public function ipAddresses(): HasMany
    {
        return $this->hasMany(IpAddress::class, 'assigned_server_id');
    }

    public function ipRotationRequests(): HasMany
    {
        return $this->hasMany(IpRotationRequest::class);
    }

    /**
     * API client bound to this server's cluster.
     */
    public function api(): ProxmoxApiClient
    {
        return new ProxmoxApiClient($this->cluster);
    }

    /**
     * Primary IPv4 address (first assigned v4), if any.
     */
    public function primaryIpv4(): ?string
    {
        return collect($this->ips ?? [])->firstWhere('type', 'ipv4')['address'] ?? null;
    }

    /**
     * Primary IPv6 address (first assigned v6), if any.
     */
    public function primaryIpv6(): ?string
    {
        return collect($this->ips ?? [])->firstWhere('type', 'ipv6')['address'] ?? null;
    }

    /**
     * Record a PVE task against this server.
     */
    public function recordTask(string $upid, string $type): Task
    {
        return $this->tasks()->create([
            'upid' => $upid,
            'type' => $type,
            'status' => 'running',
            'started_at' => now(),
        ]);
    }

    /**
     * Attach a pool address to this server and refresh the cached ips snapshot (B1).
     * Bookkeeping only — applying the address inside the guest needs cloud-init
     * (reinstall) or manual guest configuration.
     */
    public function assignAddress(IpAddress $address): void
    {
        $address->update(['assigned_server_id' => $this->id]);

        $this->syncIpsSnapshot();
    }

    /**
     * Detach a pool address from this server (no-op when assigned elsewhere)
     * and refresh the cached ips snapshot (B1). OVH-managed addresses get
     * their vMAC + reverse DNS released first (best-effort, never blocks the
     * unassign).
     */
    public function unassignAddress(IpAddress $address): void
    {
        if ($address->assigned_server_id !== $this->id) {
            return;
        }

        if ($address->ovh_managed || $address->mac || $address->rdns) {
            $node = $this->cluster->nodes()->where('name', $this->node)->first();

            if ($node?->hasOvh()) {
                (new OvhVmacService)->releaseAll($address, $node);
            } else {
                $address->update(['mac' => null, 'rdns' => null, 'ovh_managed' => false]);
            }
        }

        $address->update(['assigned_server_id' => null]);

        $this->syncIpsSnapshot();
    }

    /**
     * Rebuild the `ips` JSON snapshot from the currently assigned pool
     * addresses (same shape ProvisioningService writes at provision time) (B1).
     */
    public function syncIpsSnapshot(): void
    {
        $this->update([
            'ips' => $this->ipAddresses()->with('pool')->get()->map(fn (IpAddress $ip) => [
                'id' => $ip->id,
                'address' => $ip->address,
                'gateway' => $ip->gateway ?? $ip->pool?->gateway,
                'netmask' => $ip->pool?->netmask,
                'type' => $ip->isIpv4() ? 'ipv4' : 'ipv6',
            ])->values()->all(),
        ]);
    }
}
