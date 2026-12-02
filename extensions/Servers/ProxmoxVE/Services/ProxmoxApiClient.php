<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Servers\ProxmoxVE\Exceptions\ProxmoxApiException;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;

class ProxmoxApiClient
{
    /**
     * In-memory per-request cache (endpoint+params => decoded data).
     */
    private array $requestCache = [];

    public function __construct(public readonly Cluster $cluster) {}

    /**
     * GET an endpoint, returning the decoded `data` payload.
     *
     * @param  int|null  $cacheTtl  seconds to cache via the shared cache store (null = no shared cache)
     */
    public function get(string $endpoint, array $params = [], ?int $cacheTtl = null): mixed
    {
        $cacheKey = $this->cacheKey('GET', $endpoint, $params);

        if (array_key_exists($cacheKey, $this->requestCache)) {
            return $this->requestCache[$cacheKey];
        }

        if ($cacheTtl !== null) {
            return Cache::remember($this->clusterCacheKey($cacheKey), $cacheTtl, fn () => $this->requestCache[$cacheKey] = $this->request('get', $endpoint, $params));
        }

        return $this->requestCache[$cacheKey] = $this->request('get', $endpoint, $params);
    }

    /**
     * POST an endpoint, returning the decoded `data` payload (string UPID, array or null).
     */
    public function post(string $endpoint, array $data = []): mixed
    {
        $this->requestCache = [];

        return $this->request('post', $endpoint, $data);
    }

    /**
     * PUT an endpoint, returning the decoded `data` payload.
     */
    public function put(string $endpoint, array $data = []): mixed
    {
        $this->requestCache = [];

        return $this->request('put', $endpoint, $data);
    }

    /**
     * DELETE an endpoint, returning the decoded `data` payload.
     */
    public function delete(string $endpoint, array $params = []): mixed
    {
        $this->requestCache = [];

        return $this->request('delete', $endpoint, $params);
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
     * Status of an async task.
     */
    public function taskStatus(string $node, string $upid): array
    {
        return $this->get('/nodes/' . $node . '/tasks/' . rawurlencode($upid) . '/status') ?? [];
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
            $request = $method === 'get' || $method === 'delete'
                ? $this->http()->{$method}($url, $payload)
                : $this->http()->asForm()->{$method}($url, $payload);
        } catch (ConnectionException $e) {
            throw new ProxmoxApiException('Cannot connect to Proxmox node: ' . $e->getMessage(), $endpoint);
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
        return 'proxmoxve_' . $this->cluster->id . '_' . md5($key);
    }
}
