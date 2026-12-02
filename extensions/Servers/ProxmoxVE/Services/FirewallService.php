<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Services;

use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpAddress;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Server;

class FirewallService
{
    private ProxmoxApiClient $api;

    public function __construct(public readonly Server $server)
    {
        $this->api = $server->api();
    }

    /**
     * VM firewall options (enable, ipfilter, policy_in/out, ...).
     */
    public function options(): array
    {
        return $this->api->get($this->basePath() . '/options') ?? [];
    }

    public function updateOptions(array $params): void
    {
        $this->api->put($this->basePath() . '/options', $params);
    }

    public function setEnabled(bool $enabled): void
    {
        $this->updateOptions(['enable' => $enabled ? 1 : 0]);
    }

    /**
     * All rules, ordered by position.
     */
    public function rules(): array
    {
        $rules = $this->api->get($this->basePath() . '/rules') ?? [];

        usort($rules, fn ($a, $b) => ($a['pos'] ?? 0) <=> ($b['pos'] ?? 0));

        return $rules;
    }

    /**
     * @param  array  $rule  type (in/out/forward/group) + action (ACCEPT/DROP/REJECT) required;
     *                       optional proto, source, dest, dport, sport, iface, enable, log, macro, pos, comment, ipversion
     */
    public function addRule(array $rule): void
    {
        $this->api->post($this->basePath() . '/rules', $rule);
    }

    public function updateRule(int $pos, array $rule): void
    {
        $this->api->put($this->basePath() . '/rules/' . $pos, $rule);
    }

    public function deleteRule(int $pos): void
    {
        $this->api->delete($this->basePath() . '/rules/' . $pos);
    }

    /**
     * Idempotent anti-spoof setup: enable the VM firewall + ipfilter and pin the
     * ipfilter-net0 ipset to exactly the given addresses (/32 and /128 host routes).
     *
     * @param  IpAddress[]  $addresses
     */
    public function setupAntiSpoof(array $addresses): void
    {
        $this->updateOptions([
            'enable' => 1,
            'ipfilter' => 1,
            'macfilter' => 1,
            'policy_in' => 'ACCEPT',
            'policy_out' => 'ACCEPT',
        ]);

        $setName = 'ipfilter-net0';
        $wanted = collect($addresses)->map(fn (IpAddress $ip) => $ip->cidr(hostRoute: true))->values();

        $sets = collect($this->api->get($this->basePath() . '/ipset') ?? [])->pluck('name');

        if (!$sets->contains($setName)) {
            $this->api->post($this->basePath() . '/ipset', [
                'name' => $setName,
                'comment' => 'Created by Paymenter',
            ]);
        }

        $existing = collect($this->api->get($this->basePath() . '/ipset/' . $setName) ?? [])->pluck('cidr');

        foreach ($wanted as $cidr) {
            if (!$existing->contains($cidr)) {
                $this->api->post($this->basePath() . '/ipset/' . $setName, ['cidr' => $cidr]);
            }
        }

        foreach ($existing as $cidr) {
            if (!$wanted->contains($cidr)) {
                $this->api->delete($this->basePath() . '/ipset/' . $setName . '/' . rawurlencode($cidr));
            }
        }
    }

    private function basePath(): string
    {
        return '/nodes/' . $this->server->node . '/qemu/' . $this->server->vmid . '/firewall';
    }
}
