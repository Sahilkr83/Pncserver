<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Exception;
use Paymenter\Extensions\Servers\VirtPanel\Exceptions\OvhApiException;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;

/**
 * OVH virtual MAC + reverse DNS management for failover IPs.
 *
 * The strict primitives (ensureMac/releaseMac/setReverse/removeReverse) throw
 * on remote errors. releaseAll() is the tolerant composite used on terminate /
 * unassign / provisioning rollback: best-effort per step, reports failures,
 * and always clears the local bookkeeping so termination can never be blocked
 * by an OVH outage.
 */
class OvhVmacService
{
    /**
     * Ensure a virtual MAC exists for the address and is stored on the row.
     *
     * Returns null when the node is not OVH-enabled. Reuses the stored MAC
     * when it is still valid remotely, otherwise creates (or adopts an
     * already-existing remote association) and stores it.
     *
     * @throws OvhApiException
     */
    public function ensureMac(IpAddress $ip, Node $node): ?string
    {
        if (!$node->hasOvh()) {
            return null;
        }

        $api = $this->apiFor($node);
        $serviceName = $node->ovh_service_name;

        $remote = $this->macsWithAddresses($api, $serviceName);

        // Stored MAC still valid remotely → keep it
        if ($ip->mac && in_array($ip->address, $remote[$ip->mac] ?? [], true)) {
            if (!$ip->ovh_managed) {
                $ip->update(['ovh_managed' => true]);
            }

            return $ip->mac;
        }

        // An association for this IP already exists remotely (e.g. a previous
        // run lost the response) → adopt it instead of double-creating
        if ($existing = $this->findMacForIp($remote, $ip->address)) {
            $ip->update(['mac' => $existing, 'ovh_managed' => true]);

            return $existing;
        }

        try {
            $task = $api->post('/dedicated/server/' . rawurlencode($serviceName) . '/virtualMac', [
                'ipAddress' => $ip->address,
                'type' => 'ovh',
                'virtualMachineName' => $ip->server?->hostname ?? ('vm-' . $ip->id),
            ]);
        } catch (OvhApiException $e) {
            // "Already exists" / not-routed races: re-read remote state before failing
            if ($existing = $this->findMacForIp($this->macsWithAddresses($api, $serviceName), $ip->address)) {
                $ip->update(['mac' => $existing, 'ovh_managed' => true]);

                return $existing;
            }

            throw $e;
        }

        if (isset($task['taskId'])) {
            $api->waitForTask($serviceName, (int) $task['taskId']);
        }

        $mac = $this->findMacForIp($this->macsWithAddresses($api, $serviceName), $ip->address);

        if (!$mac) {
            throw new OvhApiException(
                'OVH virtual MAC for ' . $ip->address . ' was not visible after the task completed',
                endpoint: '/dedicated/server/' . $serviceName . '/virtualMac',
            );
        }

        $ip->update(['mac' => $mac, 'ovh_managed' => true]);

        return $mac;
    }

    /**
     * Detach the address from its virtual MAC (deleting the last attached IP
     * deletes the MAC at OVH) and clear the local bookkeeping. A remote 404 is
     * treated as already-released.
     *
     * @throws OvhApiException
     */
    public function releaseMac(IpAddress $ip, Node $node): void
    {
        if (!$node->hasOvh()) {
            $ip->update(['mac' => null, 'ovh_managed' => false]);

            return;
        }

        if ($ip->mac) {
            $api = $this->apiFor($node);

            try {
                $task = $api->delete(
                    '/dedicated/server/' . rawurlencode($node->ovh_service_name)
                    . '/virtualMac/' . rawurlencode($ip->mac)
                    . '/virtualAddress/' . rawurlencode($ip->address)
                );

                if (isset($task['taskId'])) {
                    $api->waitForTask($node->ovh_service_name, (int) $task['taskId']);
                }
            } catch (OvhApiException $e) {
                if (!$e->isNotFound()) {
                    throw $e;
                }
            }
        }

        $ip->update(['mac' => null, 'ovh_managed' => false]);
    }

    /**
     * Set the reverse DNS for the address. OVH has no PUT for reverses, so an
     * existing entry is deleted and recreated.
     *
     * @throws OvhApiException
     */
    public function setReverse(IpAddress $ip, Node $node, string $reverse): void
    {
        $api = $this->apiFor($node);
        $block = $this->blockPath($ip);

        if (in_array($ip->address, $api->get($block . '/reverse') ?? [], true)) {
            $api->delete($block . '/reverse/' . rawurlencode($ip->address));
        }

        $api->post($block . '/reverse', [
            'ipReverse' => $ip->address,
            'reverse' => $reverse,
        ]);

        $ip->update(['rdns' => $reverse]);
    }

    /**
     * Remove the reverse DNS for the address (no-op when none exists).
     *
     * @throws OvhApiException
     */
    public function removeReverse(IpAddress $ip, Node $node): void
    {
        if (!$node->hasOvh()) {
            $ip->update(['rdns' => null]);

            return;
        }

        $api = $this->apiFor($node);
        $block = $this->blockPath($ip);

        if (in_array($ip->address, $api->get($block . '/reverse') ?? [], true)) {
            $api->delete($block . '/reverse/' . rawurlencode($ip->address));
        }

        $ip->update(['rdns' => null]);
    }

    /**
     * Best-effort release of every OVH resource tied to the address (vMAC +
     * reverse DNS). Never throws: each step is attempted, failures are
     * reported, and the local columns are always cleared.
     */
    public function releaseAll(IpAddress $ip, Node $node): void
    {
        try {
            $this->releaseMac($ip, $node);
        } catch (Exception $e) {
            report($e);
        }

        try {
            $this->removeReverse($ip, $node);
        } catch (Exception $e) {
            report($e);
        }

        $ip->update(['mac' => null, 'rdns' => null, 'ovh_managed' => false]);
    }

    /**
     * API client for the node's OVH account.
     *
     * @throws OvhApiException when the account is missing or inactive
     */
    private function apiFor(Node $node): OvhApiClient
    {
        $account = $node->ovhAccount;

        if (!$account || !$account->active) {
            throw new OvhApiException('OVH account for node "' . $node->name . '" is missing or inactive');
        }

        return $account->api();
    }

    /**
     * Map of every vMAC on the server to its attached IPs: [mac => [ip, …]].
     */
    private function macsWithAddresses(OvhApiClient $api, string $serviceName): array
    {
        $base = '/dedicated/server/' . rawurlencode($serviceName) . '/virtualMac';
        $map = [];

        foreach ($api->get($base) ?? [] as $mac) {
            $map[$mac] = $api->get($base . '/' . rawurlencode((string) $mac) . '/virtualAddress') ?? [];
        }

        return $map;
    }

    /**
     * The MAC whose attached IPs contain $address, if any.
     *
     * @param  array<string, array<int, string>>  $remote
     */
    private function findMacForIp(array $remote, string $address): ?string
    {
        foreach ($remote as $mac => $ips) {
            if (in_array($address, $ips, true)) {
                return $mac;
            }
        }

        return null;
    }

    /**
     * URL-encoded /ip block path for the address ("/ip/1.2.3.4%2F32").
     */
    private function blockPath(IpAddress $ip): string
    {
        return '/ip/' . rawurlencode($ip->address . ($ip->isIpv4() ? '/32' : '/128'));
    }
}
