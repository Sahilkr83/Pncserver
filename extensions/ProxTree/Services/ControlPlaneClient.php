<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use App\Helpers\ExtensionHelper;
use App\Models\Server;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ControlPlaneClient
{
    private string $baseUrl;

    public function __construct(
        string $baseUrl,
        private string $token,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /**
     * Build a client from a Paymenter Server (extension) row's decrypted settings.
     *
     * @throws Exception when the row is not fully configured
     */
    public static function forServer(Server $server): self
    {
        $settings = ExtensionHelper::settingsToArray($server->settings);

        $url = $settings['url'] ?? null;
        $token = $settings['api_token'] ?? null;

        if (!$url || !$token) {
            throw new Exception('ProxTree server "' . $server->name . '" is missing its control plane URL or API token');
        }

        return new self($url, $token);
    }

    public function nodes(): array
    {
        return $this->request('get', '/v1/nodes');
    }

    public function node(string $id): array
    {
        return $this->request('get', '/v1/nodes/' . $id);
    }

    public function createNode(array $data): array
    {
        return $this->request('post', '/v1/nodes', $data, Str::random(32));
    }

    public function deleteNode(string $id, bool $force = false): array
    {
        // Query params go through $data: Laravel's get()/delete() replace any
        // query string embedded in the URL with the $data array.
        return $this->request('delete', '/v1/nodes/' . $id, $force ? ['force' => 'true'] : [], Str::random(32));
    }

    public function addIps(string $nodeId, array $data): array
    {
        return $this->request('post', '/v1/nodes/' . $nodeId . '/ips', $data, Str::random(32));
    }

    public function patchIp(string $id, array $data): array
    {
        return $this->request('patch', '/v1/ips/' . $id, $data, Str::random(32));
    }

    public function deleteIp(string $id): array
    {
        return $this->request('delete', '/v1/ips/' . $id, [], Str::random(32));
    }

    public function availability(?string $location, int $ipCount, ?string $protocol = null, int $instancesPerIP = 1, ?string $ipMode = null): array
    {
        $data = ['ip_count' => $ipCount];
        if ($location) {
            $data['location'] = $location;
        }
        if ($protocol) {
            $data['protocol'] = $protocol;
        }
        if ($instancesPerIP > 1) {
            $data['instances_per_ip'] = $instancesPerIP;
        }
        if ($ipMode !== null && $ipMode !== '' && $ipMode !== 'any') {
            $data['ip_mode'] = $ipMode;
        }

        return $this->request('post', '/v1/availability/check', $data);
    }

    public function createProxies(array $data, string $idempotencyKey): array
    {
        return $this->request('post', '/v1/proxies', $data, $idempotencyKey);
    }

    public function proxies(array $query = []): array
    {
        return $this->request('get', '/v1/proxies', $query);
    }

    public function proxyStatus(string $id): array
    {
        return $this->request('get', '/v1/proxies/' . $id . '/status');
    }

    public function suspend(string $id): array
    {
        return $this->request('post', '/v1/proxies/' . $id . '/suspend', [], 'proxy-' . $id . '-suspend');
    }

    public function resume(string $id): array
    {
        return $this->request('post', '/v1/proxies/' . $id . '/resume', [], 'proxy-' . $id . '-resume');
    }

    public function extend(string $id, string $expiresAt): array
    {
        return $this->request('post', '/v1/proxies/' . $id . '/extend', ['expires_at' => $expiresAt], 'proxy-' . $id . '-extend-' . $expiresAt);
    }

    public function deleteProxy(string $id): array
    {
        return $this->request('delete', '/v1/proxies/' . $id, [], 'proxy-' . $id . '-delete');
    }

    public function resetCredentials(string $id): array
    {
        return $this->request('post', '/v1/proxies/' . $id . '/credentials/reset', [], Str::random(32));
    }

    public function requestRotation(string $id, ?string $reason = null): array
    {
        return $this->request('post', '/v1/proxies/' . $id . '/rotation', ['reason' => $reason ?? ''], 'proxy-' . $id . '-rotation-' . Str::random(16));
    }

    public function rotations(?string $status = null): array
    {
        // Query params go through $data (see deleteNode).
        return $this->request('get', '/v1/rotations', $status ? ['status' => $status] : []);
    }

    public function resolveRotation(string $id, string $action): array
    {
        return $this->request('post', '/v1/rotations/' . $id . '/resolve', ['action' => $action], 'rotation-' . $id . '-resolve-' . $action);
    }

    /**
     * @throws ControlPlaneException on any non-2xx response or transport failure
     */
    private function request(string $method, string $path, array $data = [], ?string $idempotencyKey = null): array
    {
        $request = Http::withToken($this->token)
            ->acceptJson()
            ->timeout(10);

        if ($idempotencyKey) {
            $request = $request->withHeaders(['Idempotency-Key' => $idempotencyKey]);
        }

        $response = $this->send($request, $method, $this->baseUrl . $path, $data);

        if (!$response->successful()) {
            $error = $response->json('error');
            $code = is_array($error) ? (string) ($error['code'] ?? '') : '';
            $message = is_array($error) ? (string) ($error['message'] ?? '') : '';

            throw new ControlPlaneException(
                'ProxTree control plane error (' . $response->status() . ($code !== '' ? ' ' . $code : '') . ')' . ($message !== '' ? ': ' . Str::limit($message, 200) : ''),
                $response->status(),
                $code,
            );
        }

        return $response->json() ?? [];
    }

    /**
     * @throws ControlPlaneException on transport failure
     */
    private function send(PendingRequest $request, string $method, string $url, array $data): Response
    {
        try {
            return match ($method) {
                'get', 'delete' => $request->$method($url, $data),
                default => $request->$method($url, $data ?: new \stdClass),
            };
        } catch (ControlPlaneException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Connection/timeout errors: never leak the URL's credentials or the token.
            throw new ControlPlaneException('ProxTree control plane unreachable: ' . Str::limit($e->getMessage(), 200));
        }
    }
}
