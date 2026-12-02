<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class IpAddress extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    protected $table = 'ext_proxmoxve_ip_addresses';

    protected $fillable = [
        'ip_pool_id',
        'address',
        'gateway',
        'mac',
        'rdns',
        'ovh_managed',
        'assigned_server_id',
        'reserved',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'ip_pool_id' => 'integer',
            'assigned_server_id' => 'integer',
            'reserved' => 'boolean',
            'ovh_managed' => 'boolean',
        ];
    }

    public function pool(): BelongsTo
    {
        return $this->belongsTo(IpPool::class, 'ip_pool_id');
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class, 'assigned_server_id');
    }

    public function rotationRequests(): HasMany
    {
        return $this->hasMany(IpRotationRequest::class);
    }

    public function isIpv4(): bool
    {
        return filter_var($this->address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    public function isIpv6(): bool
    {
        return filter_var($this->address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    /**
     * CIDR suffix for this address: /32 or /128 as a host route, otherwise the
     * pool prefix (matching the prefix ProvisioningService configures).
     */
    public function cidr(bool $hostRoute = false): string
    {
        if ($hostRoute) {
            return $this->address . ($this->isIpv4() ? '/32' : '/128');
        }

        if ($this->isIpv6()) {
            return $this->address . '/' . ($this->pool?->netmask ? $this->pool->prefix() : 64);
        }

        return $this->address . '/' . ($this->pool?->prefix() ?? 24);
    }

    /**
     * Validation rule for MAC addresses (colon or dash separated, uppercase optional).
     */
    public static function macRule(): array
    {
        return ['nullable', 'regex:/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/'];
    }

    /**
     * Normalize a MAC address to uppercase colon-separated form.
     */
    public static function normalizeMac(?string $mac): ?string
    {
        if ($mac === null || trim($mac) === '') {
            return null;
        }

        return strtoupper(str_replace('-', ':', trim($mac)));
    }
}
