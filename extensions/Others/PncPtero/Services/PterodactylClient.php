<?php

namespace Paymenter\Extensions\Others\PncPtero\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PterodactylClient
{
    private string $host;

    public function __construct(
        string $host,
        private string $appKey,
        private string $clientKey,
        private int $pollInterval = 10
    ) {
        $this->host = rtrim($host, '/');
    }

    public function configured(): bool
    {
        return $this->host !== '' && $this->appKey !== '' && $this->clientKey !== '';
    }

    public function host(): string
    {
        return $this->host;
    }

    public function pollInterval(): int
    {
        return max(5, $this->pollInterval);
    }

    /** Never put the API key or the response body into the exception message or logs. */
    private function call(string $key, string $method, string $path, array $data = []): array
    {
        $response = Http::withToken($key)
            ->acceptJson()
            ->connectTimeout(4)
            ->timeout(8)
            ->$method($this->host . $path, $data);

        if (!$response->successful()) {
            Log::warning('PncPtero: panel request failed', [
                'status' => $response->status(),
                'path' => $path,
            ]);
            throw new \RuntimeException('Panel request failed', $response->status());
        }

        return $response->json() ?? [];
    }

    private function shape(array $a): array
    {
        $address = null;
        foreach (($a['relationships']['allocations']['data'] ?? []) as $al) {
            $x = $al['attributes'] ?? [];
            if (($x['id'] ?? null) === ($a['allocation'] ?? null)) {
                $address = (($x['alias'] ?? null) ?: ($x['ip'] ?? '')) . ':' . ($x['port'] ?? '');
                break;
            }
        }

        $u = $a['relationships']['user']['attributes'] ?? [];

        return [
            'panel_id' => (int) ($a['id'] ?? 0),
            'external_id' => (string) ($a['external_id'] ?? ''),
            'identifier' => (string) ($a['identifier'] ?? ''),
            'name' => (string) ($a['name'] ?? ''),
            'suspended' => (bool) ($a['suspended'] ?? false),
            'game' => $a['relationships']['nest']['attributes']['name'] ?? null,
            'software' => $a['relationships']['egg']['attributes']['name'] ?? null,
            'address' => $address,
            'memory_mb' => (int) ($a['limits']['memory'] ?? 0),
            'disk_mb' => (int) ($a['limits']['disk'] ?? 0),
            'cpu_pct' => (int) ($a['limits']['cpu'] ?? 0),
            'owner_email' => $u['email'] ?? null,
            'owner_name' => trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: ($u['username'] ?? null),
        ];
    }

    /**
     * Server for a Paymenter service (Pterodactyl external_id = service id).
     * Returns null if this service has no server on the panel.
     */
    public function server(int $serviceId): ?array
    {
        $key = 'pncptero:srv:' . $serviceId;
        $hit = Cache::get($key);
        if ($hit !== null) {
            return $hit === false ? null : $hit;
        }

        try {
            $res = $this->call($this->appKey, 'get', '/api/application/servers/external/' . $serviceId, [
                'include' => 'allocations,egg,nest',
            ]);
        } catch (\RuntimeException $e) {
            if ($e->getCode() === 404) {
                Cache::put($key, false, 60);

                return null;
            }
            throw $e;
        }

        $shaped = $this->shape($res['attributes'] ?? []);
        if ($shaped['identifier'] === '') {
            return null;
        }

        Cache::put($key, $shaped, 60);

        return $shaped;
    }

    /** All servers on the panel (admin page). Cached 60 s; max 50 pages of 100. */
    public function allServers(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('pncptero:all');
        }

        return Cache::remember('pncptero:all', 60, function () {
            $out = [];
            $page = 1;
            do {
                $res = $this->call($this->appKey, 'get', '/api/application/servers', [
                    'include' => 'allocations,egg,nest,user',
                    'per_page' => 100,
                    'page' => $page,
                ]);
                foreach (($res['data'] ?? []) as $row) {
                    $s = $this->shape($row['attributes'] ?? []);
                    if ($s['identifier'] !== '') {
                        $out[] = $s;
                    }
                }
                $pages = (int) ($res['meta']['pagination']['total_pages'] ?? 1);
                $page++;
            } while ($page <= $pages && $page <= 50);

            return $out;
        });
    }

    /** Live usage from the Client API (cached a few seconds to protect the panel). */
    public function resources(string $identifier): array
    {
        return Cache::remember('pncptero:res:' . $identifier, 4, function () use ($identifier) {
            $a = $this->call($this->clientKey, 'get', '/api/client/servers/' . rawurlencode($identifier) . '/resources')['attributes'] ?? [];
            $r = $a['resources'] ?? [];

            return [
                'state' => $a['current_state'] ?? null,
                'suspended' => (bool) ($a['is_suspended'] ?? false),
                'cpu' => isset($r['cpu_absolute']) ? (float) $r['cpu_absolute'] : null,
                'memory_bytes' => $r['memory_bytes'] ?? null,
                'disk_bytes' => $r['disk_bytes'] ?? null,
                'rx' => $r['network_rx_bytes'] ?? null,
                'tx' => $r['network_tx_bytes'] ?? null,
                'uptime' => $r['uptime'] ?? null,
            ];
        });
    }

    public function power(string $identifier, string $signal): void
    {
        $this->call($this->clientKey, 'post', '/api/client/servers/' . rawurlencode($identifier) . '/power', ['signal' => $signal]);
        Cache::forget('pncptero:res:' . $identifier);
    }
}
