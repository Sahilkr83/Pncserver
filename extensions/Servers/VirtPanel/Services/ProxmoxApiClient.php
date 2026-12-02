<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Servers\VirtPanel\Exceptions\ProxmoxApiException;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;

class ProxmoxApiClient
{
    /**
     * In-memory per-request cache: cacheKey => ['expires' => ?float, 'data' => mixed].
     * An entry with a null expiry is request-scoped only (no shared TTL).
     */
    private array $requestCache = [];

    public function __construct(public readonly Cluster $cluster) {}

    /**
     * GET an endpoint, returning the decoded `data` payload.
     *
     * @param  int|null  $cacheTtl  seconds to cache via the shared cache store (null = no shared cache)
     * @param  bool  $fresh  bypass every cache layer and hit the API (use for polling)
     */
    public function get(string $endpoint, array $params = [], ?int $cacheTtl = null, bool $fresh = false): mixed
    {
        if ($fresh) {
            return $this->request('get', $endpoint, $params);
        }

        $cacheKey = $this->cacheKey('GET', $endpoint, $params);

        if (array_key_exists($cacheKey, $this->requestCache)) {
            $entry = $this->requestCache[$cacheKey];

            // A null expiry means "valid for this request only".
            if ($entry['expires'] === null || $entry['expires'] > microtime(true)) {
                return $entry['data'];
            }

            unset($this->requestCache[$cacheKey]);
        }

        if ($cacheTtl !== null && $cacheTtl > 0) {
            $data = Cache::remember($this->clusterCacheKey($cacheKey), $cacheTtl, fn () => $this->request('get', $endpoint, $params));
        } else {
            $data = $this->request('get', $endpoint, $params);
        }

        $this->requestCache[$cacheKey] = [
            'expires' => $cacheTtl !== null && $cacheTtl > 0 ? microtime(true) + $cacheTtl : null,
            'data' => $data,
        ];

        return $data;
    }

    /**
     * POST an endpoint, returning the decoded `data` payload (string UPID, array or null).
     */
    public function post(string $endpoint, array $data = []): mixed
    {
        $this->flushCache();

        return $this->request('post', $endpoint, $data);
    }

    /**
     * PUT an endpoint, returning the decoded `data` payload.
     */
    public function put(string $endpoint, array $data = []): mixed
    {
        $this->flushCache();

        return $this->request('put', $endpoint, $data);
    }

    /**
     * DELETE an endpoint, returning the decoded `data` payload.
     */
    public function delete(string $endpoint, array $params = []): mixed
    {
        $this->flushCache();

        return $this->request('delete', $endpoint, $params);
    }

    /**
     * Drop the request-scoped cache and invalidate the shared cache generation
     * so a write is never followed by a stale read from another client instance.
     */
    public function flushCache(): void
    {
        $this->requestCache = [];

        Cache::increment($this->cacheVersionKey());
    }

    /**
     * Cluster version — connectivity check.
     */
    public function version(): array
    {
        return $this->get('/version');
    }

    /**
     * All nodes in the cluster (cached 15s).
     */
    public function nodes(): array
    {
        return $this->get('/nodes', [], 15) ?? [];
    }

    /**
     * Cluster-wide resource inventory (cached 15s).
     *
     * @param  string|null  $type  vm|storage|node|sdn
     */
    public function clusterResources(?string $type = null): array
    {
        return $this->get('/cluster/resources', $type ? ['type' => $type] : [], 15) ?? [];
    }

    /**
     * Live status of one VM (cached 10s).
     */
    public function vmStatus(string $node, int $vmid): array
    {
        return $this->get("/nodes/{$node}/qemu/{$vmid}/status/current", [], 10) ?? [];
    }

    /**
     * Next free VMID suggested by the cluster.
     */
    public function nextVmid(): int
    {
        return (int) $this->get('/cluster/nextid');
    }

    /**
     * Status of an async task. Always fetched fresh — polling a cached response
     * would never observe the task leaving the "running" state.
     */
    public function taskStatus(string $node, string $upid): array
    {
        return $this->get('/nodes/' . $node . '/tasks/' . rawurlencode($upid) . '/status', [], null, true) ?? [];
    }

    /**
     * Wait for an async task to finish. Bounded polling, never unbounded.
     *
     * @throws ProxmoxApiException when the task fails or does not finish in time
     */
    public function waitForTask(string $node, string $upid, int $timeoutSeconds = 120, float $pollInterval = 1.5): array
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            $status = $this->taskStatus($node, $upid);

            if (($status['status'] ?? '') === 'stopped') {
                if (($status['exitstatus'] ?? '') === 'OK') {
                    return $status;
                }

                throw new ProxmoxApiException(
                    'Proxmox task ' . ($status['type'] ?? '') . ' failed: ' . ($status['exitstatus'] ?? 'unknown error'),
                    '/nodes/' . $node . '/tasks/' . $upid,
                );
            }

            usleep((int) ($pollInterval * 1_000_000));
        }

        throw new ProxmoxApiException('Proxmox task did not finish within ' . $timeoutSeconds . 's', '/nodes/' . $node . '/tasks/' . $upid);
    }

    /**
     * Whether the given data payload is a UPID task reference.
     */
    public static function isTask(mixed $data): bool
    {
        return is_string($data) && str_starts_with($data, 'UPID:');
    }

    /**
     * Perform the raw HTTP request and unwrap the {data: ...} envelope.
     *
     * @throws ProxmoxApiException
     */
    private function request(string $method, string $endpoint, array $payload = []): mixed
    {
        $endpoint = '/' . ltrim($endpoint, '/');
        $url = $this->cluster->baseUrl() . $endpoint;

        try {
            if ($method === 'get') {
                // Reads are idempotent, so absorb a dropped connection instead of
                // failing the whole operation (busy/nested PVE hosts drop sockets).
                $request = $this->http()->retry(3, 500, throw: false)->get($url, $payload);
            } elseif ($method === 'delete') {
                // PVE rejects a request body on DELETE ("Unexpected content for
                // method 'DELETE'") — parameters must travel in the query string.
                if ($payload !== []) {
                    $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($payload, '', '&', PHP_QUERY_RFC3986);
                }

                $request = $this->http()->delete($url);
            } else {
                // Power actions and config writes also hit busy/nested PVE hosts
                // that drop sockets; without retry these surfaced as random
                // 500s on the exact actions customers press most.
                $request = $this->http()->asForm()->retry(3, 500, throw: false)->{$method}($url, $payload);
            }
        } catch (ConnectionException $e) {
            throw new ProxmoxApiException('Cannot connect to Proxmox node: ' . $e->getMessage(), $endpoint);
        }

        if ($request === null) {
            throw new ProxmoxApiException('Proxmox node did not respond after several attempts', $endpoint);
        }

        if (!$request->successful()) {
            $detail = '';
            $json = $request->json();
            if (is_array($json)) {
                // PVE returns parameter errors under "errors" and a top level "message"
                $detail = $json['message'] ?? (is_array($json['errors'] ?? null) ? json_encode($json['errors']) : '');
            }
            if ($detail === '') {
                $detail = substr($request->body() ?? '', 0, 300);
            }

            throw ProxmoxApiException::forEndpoint($endpoint, $request->status(), (string) $detail);
        }

        $decoded = $request->json();

        return is_array($decoded) && array_key_exists('data', $decoded) ? $decoded['data'] : $decoded;
    }

    /**
     * Preconfigured HTTP client. The token secret only ever travels in the
     * Authorization header, which Laravel redacts from debug logs.
     */
    private function http(): PendingRequest
    {
        $request = Http::withHeaders([
            'Authorization' => 'PVEAPIToken=' . $this->cluster->token_id . '=' . $this->cluster->token_secret,
            'Accept' => 'application/json',
        ])->connectTimeout(10)->timeout(30);

        if (!$this->cluster->verify_ssl) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }

    private function cacheKey(string $method, string $endpoint, array $params): string
    {
        return $method . ' ' . $endpoint . ' ' . md5(json_encode($params) ?: '');
    }

    private function clusterCacheKey(string $key): string
    {
        return 'virtpanel_' . $this->cluster->id . '_v' . $this->cacheVersion() . '_' . md5($key);
    }

    private function cacheVersionKey(): string
    {
        return 'virtpanel_cache_version_' . $this->cluster->id;
    }

    /**
     * Cache generation for this cluster. Bumped on every write so previously
     * cached reads are ignored without needing to enumerate their keys.
     */
    private function cacheVersion(): int
    {
        return (int) Cache::get($this->cacheVersionKey(), 0);
    }
}
