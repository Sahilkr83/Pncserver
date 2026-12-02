<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;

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
     * ipfilter-netN ipsets to exactly the given addresses (/32 and /128 host
     * routes). Addresses are grouped by the NIC they live on (net0 unless the
     * address carries another nic_index), so extra IPs on net1, net2, … are
     * allowed on their own interface and nowhere else.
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

        $groups = collect($addresses)->groupBy(fn (IpAddress $ip) => (int) ($ip->nic_index ?? 0));

        $sets = collect($this->api->get($this->basePath() . '/ipset') ?? [])->pluck('name');

        // Existing ipfilter sets are visited too, so a NIC that lost its last
        // address ends up with an empty set instead of stale entries.
        $indexes = $groups->keys()
            ->merge($sets
                ->filter(fn ($name) => is_string($name) && preg_match('/^ipfilter-net\d+$/', $name))
                ->map(fn ($name) => (int) substr($name, 12)))
            ->unique()
            ->values();

        foreach ($indexes as $index) {
            $this->syncIpset('ipfilter-net' . $index, ($groups->get($index) ?? collect())->all(), $sets);
        }
    }

    /**
     * Make one ipset hold exactly the given addresses.
     *
     * PVE stores host entries as plain addresses ("203.0.113.5", "2a03::5") and
     * echoes them back in that form, so entries are compared on the normalised
     * address rather than on a "/32" or "/128" spelling. Mismatched spellings
     * previously made every sync delete entries it should have kept and re-POST
     * entries that already existed (HTTP 400).
     *
     * @param  IpAddress[]  $addresses
     */
    private function syncIpset(string $setName, array $addresses, $existingSets): void
    {
        $wanted = collect($addresses)
            ->map(fn (IpAddress $ip) => $this->normalize($ip->address))
            ->unique()
            ->values();

        if (!$existingSets->contains($setName)) {
            if ($wanted->isEmpty()) {
                return;
            }

            $this->api->post($this->basePath() . '/ipset', [
                'name' => $setName,
                'comment' => 'Created by Paymenter',
            ]);
        }

        $existing = collect($this->api->get($this->basePath() . '/ipset/' . $setName) ?? [])
            ->map(fn ($entry) => $this->normalize((string) ($entry['cidr'] ?? '')))
            ->filter()
            ->values();

        foreach ($wanted as $address) {
            if (!$existing->contains($address)) {
                $this->api->post($this->basePath() . '/ipset/' . $setName, ['cidr' => $address]);
            }
        }

        foreach ($existing as $address) {
            if (!$wanted->contains($address)) {
                $this->api->delete($this->basePath() . '/ipset/' . $setName . '/' . rawurlencode($address));
            }
        }
    }

    /**
     * Reduce an address to the form PVE stores: no host-route suffix, so
     * "203.0.113.5/32" and "203.0.113.5" compare equal.
     */
    private function normalize(string $cidr): string
    {
        return preg_replace('#/(32|128)$#', '', trim($cidr)) ?? trim($cidr);
    }

    private function basePath(): string
    {
        return '/nodes/' . $this->server->node . '/qemu/' . $this->server->vmid . '/firewall';
    }
}
