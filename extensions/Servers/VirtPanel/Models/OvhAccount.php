<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;
use Paymenter\Extensions\Servers\VirtPanel\Services\OvhApiClient;

class OvhAccount extends Model implements Auditable
{
    use \App\Models\Traits\Auditable;

    protected $table = 'ext_virtpanel_ovh_accounts';

    protected $fillable = [
        'name',
        'endpoint',
        'application_key',
        'application_secret',
        'consumer_key',
        'auto_purchase_enabled',
        'auto_purchase_plan',
        'auto_purchase_daily_cap',
        'last_purchase_at',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'application_secret' => 'encrypted',
            'consumer_key' => 'encrypted',
            'auto_purchase_enabled' => 'boolean',
            'auto_purchase_daily_cap' => 'integer',
            'last_purchase_at' => 'datetime',
            'active' => 'boolean',
        ];
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(Node::class, 'ovh_account_id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(OvhPurchase::class, 'ovh_account_id');
    }

    /**
     * Base URL of the regional OVH API for this account.
     */
    public function baseUrl(): string
    {
        return OvhApiClient::ENDPOINTS[$this->endpoint] ?? OvhApiClient::ENDPOINTS['ovh-eu'];
    }

    /**
     * API client bound to this account.
     */
    public function api(): OvhApiClient
    {
        return new OvhApiClient($this);
    }

    /**
     * Fallback order subsidiary derived from the region when /me cannot be
     * read (the authoritative value is the account's own ovhSubsidiary).
     */
    public function defaultSubsidiary(): string
    {
        return match (true) {
            str_ends_with((string) $this->endpoint, '-ca') => 'CA',
            str_ends_with((string) $this->endpoint, '-us') => 'US',
            default => 'EU',
        };
    }
}
