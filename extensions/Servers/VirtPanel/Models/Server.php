<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use App\Models\Service;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;
use Paymenter\Extensions\Servers\VirtPanel\Services\FirewallService;
use Paymenter\Extensions\Servers\VirtPanel\Services\OvhVmacService;
use Paymenter\Extensions\Servers\VirtPanel\Services\ProxmoxApiClient;

class Server extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    protected $table = 'ext_virtpanel_servers';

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
        'stock_cores',
        'stock_memory',
        'stock_disk',
        'last_synced_at',
        'traffic_cycle_start',
        'traffic_in_bytes',
        'traffic_out_bytes',
        'last_netin',
        'last_netout',
        'last_polled_at',
        'traffic_state',
        'traffic_limit_override_gb',
        'traffic_extra_gb',
        'traffic_extra_permanent',
        'ddos_state',
        'ddos_until',
        'ddos_strikes',
        'ddos_last_at',
        'ddos_over_count',
        'ddos_out_over_count',
        'ddos_whitelisted',
        'alert_settings',
        'monitor_meta',
    ];

    /**
     * Columns the per-minute monitor rewrites constantly. They are excluded from
     * the audit log (one audit row per server per minute would flood it) —
     * the monitor additionally writes them through quietUpdate().
     */
    protected $auditExclude = [
        'traffic_in_bytes',
        'traffic_out_bytes',
        'last_netin',
        'last_netout',
        'last_polled_at',
        'ddos_over_count',
        'ddos_out_over_count',
        'monitor_meta',
        'traffic_cycle_start',
    ];

    protected function casts(): array
    {
        return [
            'vmid' => 'integer',
            'ips' => 'array',
            'stock_cores' => 'integer',
            'stock_memory' => 'integer',
            'stock_disk' => 'integer',
            'last_synced_at' => 'datetime',
            'traffic_cycle_start' => 'datetime',
            'traffic_in_bytes' => 'integer',
            'traffic_out_bytes' => 'integer',
            'last_netin' => 'integer',
            'last_netout' => 'integer',
            'last_polled_at' => 'datetime',
            'traffic_limit_override_gb' => 'integer',
            'traffic_extra_gb' => 'integer',
            'traffic_extra_permanent' => 'boolean',
            'ddos_until' => 'datetime',
            'ddos_strikes' => 'integer',
            'ddos_last_at' => 'datetime',
            'ddos_over_count' => 'integer',
            'ddos_out_over_count' => 'integer',
            'ddos_whitelisted' => 'boolean',
            'alert_settings' => 'array',
            'monitor_meta' => 'array',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withDefault();
    }

    public function isOrphan(): bool
    {
        return ($this->service_id === null && $this->status !== 'admin') || $this->status === 'orphan';
    }

    public function isAdmin(): bool
    {
        return $this->status === 'admin';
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

    public function shares(): HasMany
    {
        return $this->hasMany(Share::class, 'server_id');
    }

    public function ddosEvents(): HasMany
    {
        return $this->hasMany(DdosEvent::class, 'server_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class, 'server_id');
    }

    /**
     * Whether DDoS auto-protect currently holds this VM offline.
     */
    public function isUnderDdosHold(): bool
    {
        return $this->ddos_state === 'mitigating' || $this->ddos_state === 'review';
    }

    /**
     * Read one value from the monitor scratch state (counters, cooldowns, …).
     */
    public function meta(string $key, mixed $default = null): mixed
    {
        return data_get($this->monitor_meta ?? [], $key, $default);
    }

    /**
     * Merge values into the monitor scratch state without touching the audit log.
     */
    public function setMeta(array $values): void
    {
        $meta = array_merge($this->monitor_meta ?? [], $values);

        foreach ($meta as $key => $value) {
            if ($value === null) {
                unset($meta[$key]);
            }
        }

        $this->quietUpdate(['monitor_meta' => $meta]);
    }

    /**
     * Update columns through the query builder: no model events, so no audit
     * row. Used by the per-minute monitor. Casts are applied by hand because
     * the query builder bypasses them.
     */
    public function quietUpdate(array $attributes): void
    {
        $raw = [];

        foreach ($attributes as $key => $value) {
            if (is_array($value)) {
                $raw[$key] = json_encode($value);
            } elseif ($value instanceof \DateTimeInterface) {
                $raw[$key] = $value->format('Y-m-d H:i:s');
            } elseif (is_bool($value)) {
                $raw[$key] = $value ? 1 : 0;
            } else {
                $raw[$key] = $value;
            }
        }

        if ($raw === []) {
            return;
        }

        static::query()->whereKey($this->getKey())->toBase()->update($raw);

        $this->forceFill($attributes)->syncOriginal();
    }

    /**
     * Customer alert preferences merged over the defaults.
     */
    public function alertPreferences(): array
    {
        $defaults = [
            'enabled' => (int) Setting::get('alerts_default_on', 1) === 1,
            'cpu' => true,
            'mem' => true,
            'disk' => true,
            'down' => true,
            'traffic' => true,
            'cpu_threshold' => (int) Setting::get('alert_cpu_threshold', 90),
            'mem_threshold' => (int) Setting::get('alert_mem_threshold', 90),
            'disk_threshold' => (int) Setting::get('alert_disk_threshold', 90),
            'auto_restart' => false,
            'extra_email' => '',
        ];

        return array_merge($defaults, array_intersect_key($this->alert_settings ?? [], $defaults));
    }

    /**
     * Product settings of the service, overlaid with the service's own
     * properties (configurable options) for the keys the monitor reads, so a
     * customer who bought extra traffic or IPs through a configurable option
     * is measured against what they paid for.
     */
    public function effectiveSettings(): array
    {
        $service = $this->service;

        if (!$service || !$service->exists) {
            return [];
        }

        $settings = [];

        try {
            $settings = $service->product?->settings?->pluck('value', 'key')->all() ?? [];

            $overlay = ['traffic_limit_gb', 'traffic_action', 'ddos_protect', 'max_ips', 'ipv4', 'ipv6'];

            foreach ($service->properties()->whereIn('key', $overlay)->get() as $property) {
                if ($property->value !== null && $property->value !== '') {
                    $settings[$property->key] = $property->value;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $settings;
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
            'actor_user_id' => auth()->id(),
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
                // The MAC belongs to the IP and stays with it (IP ↔ MAC binding): only rDNS is cleared.
                $address->update(['rdns' => null, 'ovh_managed' => false]);
            }
        }

        $address->update(['assigned_server_id' => null, 'nic_index' => null, 'is_extra' => false]);

        $this->syncIpsSnapshot();
    }

    /**
     * Rebuild the `ips` JSON snapshot from the currently assigned pool
     * addresses (same shape ProvisioningService writes at provision time) (B1),
     * then re-pin the anti-spoof firewall ipset so the guest can keep using the
     * addresses it currently holds and can no longer spoof the ones it released.
     */
    public function syncIpsSnapshot(): void
    {
        $addresses = $this->ipAddresses()->with('pool')->get();

        $this->update([
            'ips' => $addresses->map(fn (IpAddress $ip) => [
                'id' => $ip->id,
                'address' => $ip->address,
                'gateway' => $ip->gateway ?? $ip->pool?->gateway,
                'netmask' => $ip->pool?->netmask,
                'type' => $ip->isIpv4() ? 'ipv4' : 'ipv6',
            ])->values()->all(),
        ]);

        $this->syncAntiSpoof($addresses);
    }

    /**
     * Re-pin the ipfilter ipset to exactly the given addresses.
     *
     * Runs when any of the server's pools enforces the anti-spoof firewall, and
     * also when the VM's firewall already has ipfilter enabled — otherwise a
     * pool change would leave the old address allowed and the guest's current
     * address filtered out. Best-effort: a firewall refresh failure must never
     * roll back an IP assignment.
     */
    public function syncAntiSpoof(?Collection $addresses = null): void
    {
        try {
            $addresses ??= $this->ipAddresses()->with('pool')->get();

            $wanted = $addresses->contains(fn (IpAddress $ip) => (bool) $ip->pool?->firewall);

            if (!$wanted && !$this->firewallIpfilterEnabled()) {
                return;
            }

            (new FirewallService($this))->setupAntiSpoof($addresses->all());
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Whether this VM already runs the anti-spoof ipfilter — i.e. a previously
     * assigned pool enabled it and the ipset therefore needs maintaining.
     */
    private function firewallIpfilterEnabled(): bool
    {
        try {
            $options = (new FirewallService($this))->options();

            return !empty($options['enable']) && !empty($options['ipfilter']);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
