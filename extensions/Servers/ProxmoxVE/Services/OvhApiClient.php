<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Servers\ProxmoxVE\Exceptions\OvhApiException;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\OvhAccount;

/**
 * OVHcloud APIv1 client (AK/AS/CK request signing).
 *
 * The application secret and consumer key only ever travel inside the
 * signature / X-Ovh-* headers — never in URLs or bodies. Note: when core
 * `settings.debug` is on, the DebugLog request listener records headers and
 * only auto-redacts `authorization`/`password`, so X-Ovh-Consumer and
 * X-Ovh-Signature land in debug_logs (the application secret never does —
 * it is not transmitted, only signed with).
 */
class OvhApiClient
{
    /**
     * Regional API endpoints keyed by the account's `endpoint` alias.
     */
    public const ENDPOINTS = [
        'ovh-eu' => 'https://eu.api.ovh.com/1.0',
        'ovh-ca' => 'https://ca.api.ovh.com/1.0',
        'ovh-us' => 'https://api.us.ovhcloud.com/1.0',
        'kimsufi-eu' => 'https://eu.api.kimsufi.com/1.0',
        'kimsufi-ca' => 'https://ca.api.kimsufi.com/1.0',
        'soyoustart-eu' => 'https://eu.api.soyoustart.com/1.0',
        'soyoustart-ca' => 'https://ca.api.soyoustart.com/1.0',
    ];

    /**
     * Terminal OVH task statuses that mean "failed".
     */
    private const TASK_FAILURES = ['customerError', 'ovhError', 'cancelled', 'error'];

    public function __construct(public readonly OvhAccount $account) {}

    /**
     * GET an endpoint. $query is appended to the signed URL.
     */
    public function get(string $endpoint, array $query = []): mixed
    {
        return $this->request('get', $endpoint, $query, true);
    }

    /**
     * POST an endpoint with a JSON body (exact-serialized for signing).
     */
    public function post(string $endpoint, array $data = []): mixed
    {
        return $this->request('post', $endpoint, $data);
    }

    /**
     * PUT an endpoint with a JSON body (exact-serialized for signing).
     */
    public function put(string $endpoint, array $data = []): mixed
    {
        return $this->request('put', $endpoint, $data);
    }

    /**
     * DELETE an endpoint.
     */
    public function delete(string $endpoint): mixed
    {
        return $this->request('delete', $endpoint);
    }

    /**
     * Connectivity check — returns the /me account object.
     */
    public function me(): array
    {
        return $this->get('/me') ?? [];
    }

    /**
     * Status of a dedicated-server task (addVirtualMac, removeVirtualMac, …).
     */
    public function task(string $serviceName, int $taskId): array
    {
        return $this->get('/dedicated/server/' . rawurlencode($serviceName) . '/task/' . $taskId) ?? [];
    }

    /**
     * Wait for a dedicated-server task. Bounded polling, never unbounded.
     *
     * @throws OvhApiException when the task fails or does not finish in time
     */
    public function waitForTask(string $serviceName, int $taskId, int $timeoutSeconds = 120, float $pollInterval = 2.0): array
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            $task = $this->task($serviceName, $taskId);
            $status = $task['status'] ?? '';

            if ($status === 'done') {
                return $task;
            }

            if (in_array($status, self::TASK_FAILURES, true)) {
                throw new OvhApiException(
                    'OVH task ' . ($task['function'] ?? (string) $taskId) . ' failed (' . $status . ')'
                        . (!empty($task['comment']) ? ': ' . $task['comment'] : ''),
                    endpoint: '/dedicated/server/' . $serviceName . '/task/' . $taskId,
                );
            }

            usleep((int) ($pollInterval * 1_000_000));
        }

        throw new OvhApiException(
            'OVH task ' . $taskId . ' did not finish within ' . $timeoutSeconds . 's',
            endpoint: '/dedicated/server/' . $serviceName . '/task/' . $taskId,
        );
    }

    /**
     * Status of an /ip task (move, …). $ipBlock is the CIDR block ("1.2.3.4/32").
     */
    public function ipTask(string $ipBlock, int $taskId): array
    {
        return $this->get('/ip/' . rawurlencode($ipBlock) . '/task/' . $taskId) ?? [];
    }

    /**
     * Wait for an /ip task. Bounded polling, never unbounded.
     *
     * @throws OvhApiException when the task fails or does not finish in time
     */
    public function waitForIpTask(string $ipBlock, int $taskId, int $timeoutSeconds = 120, float $pollInterval = 2.0): array
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            $task = $this->ipTask($ipBlock, $taskId);
            $status = $task['status'] ?? '';

            if ($status === 'done') {
                return $task;
            }

            if (in_array($status, self::TASK_FAILURES, true)) {
                throw new OvhApiException(
                    'OVH IP task failed (' . $status . ')'
                        . (!empty($task['comment']) ? ': ' . $task['comment'] : ''),
                    endpoint: '/ip/' . $ipBlock . '/task/' . $taskId,
                );
            }

            usleep((int) ($pollInterval * 1_000_000));
        }

        throw new OvhApiException(
            'OVH IP task ' . $taskId . ' did not finish within ' . $timeoutSeconds . 's',
            endpoint: '/ip/' . $ipBlock . '/task/' . $taskId,
        );
    }

    /**
     * Perform a signed raw HTTP request.
     *
     * @throws OvhApiException
     */
    private function request(string $method, string $endpoint, array $payload = [], bool $asQuery = false): mixed
    {
        $endpoint = '/' . ltrim($endpoint, '/');
        $url = $this->account->baseUrl() . $endpoint;

        if ($asQuery && $payload !== []) {
            $url .= '?' . http_build_query($payload);
        }

        // php-ovh signs json_encode($content, JSON_UNESCAPED_SLASHES); "" when no body
        $body = (!$asQuery && $payload !== []) ? (string) json_encode($payload, JSON_UNESCAPED_SLASHES) : '';

        $timestamp = time() + $this->timeDelta();
        $signature = '$1$' . sha1(
            $this->account->application_secret . '+'
            . $this->account->consumer_key . '+'
            . strtoupper($method) . '+'
            . $url . '+'
            . $body . '+'
            . $timestamp
        );

        try {
            $request = $this->http($timestamp, $signature);
            if ($body !== '') {
                $request = $request->withBody($body, 'application/json');
            }

            $response = $request->send(strtoupper($method), $url);
        } catch (ConnectionException $e) {
            throw new OvhApiException('Cannot connect to OVH API: ' . $e->getMessage(), endpoint: $endpoint);
        }

        if (!$response->successful()) {
            $json = $response->json();
            $errorClass = is_array($json) ? ($json['class'] ?? null) : null;
            $detail = is_array($json) ? (string) ($json['message'] ?? '') : '';
            if ($detail === '') {
                $detail = substr((string) $response->body(), 0, 300);
            }

            throw OvhApiException::forEndpoint(
                $endpoint,
                $response->status(),
                is_string($errorClass) ? $errorClass : null,
                $detail,
                $response->header('X-Ovh-Queryid') ?: null,
            );
        }

        return $response->json();
    }

    /**
     * Preconfigured HTTP client. Secrets only ever travel in the X-Ovh-*
     * headers — the URL and body carry no credentials.
     */
    private function http(int $timestamp, string $signature): PendingRequest
    {
        return Http::withHeaders([
            'X-Ovh-Application' => $this->account->application_key,
            'X-Ovh-Consumer' => $this->account->consumer_key,
            'X-Ovh-Timestamp' => (string) $timestamp,
            'X-Ovh-Signature' => $signature,
            'Accept' => 'application/json',
        ])->connectTimeout(10)->timeout(30);
    }

    /**
     * OVH server-time drift (GET /auth/time is unauthenticated), cached 5 min.
     * Falls back to no drift when the endpoint is unreachable.
     */
    private function timeDelta(): int
    {
        return (int) Cache::remember('proxmoxve_ovh_timedelta_' . md5($this->account->baseUrl()), 300, function () {
            try {
                $response = Http::connectTimeout(10)->timeout(10)->get($this->account->baseUrl() . '/auth/time');

                return ((int) trim((string) $response->body())) - time();
            } catch (ConnectionException) {
                return 0;
            }
        });
    }
}
