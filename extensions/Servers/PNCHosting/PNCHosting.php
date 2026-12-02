<?php

namespace Paymenter\Extensions\Servers\PNCHosting;

use App\Classes\Extension\Server;
use App\Models\Service;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * PNC Web Hosting Manager - Paymenter server extension.
 *
 * STATUS: Phase 2 skeleton, aligned with the installed CPanel extension
 * (namespace, method signatures, config field format, testConfig hook).
 *
 * Implemented: config fields, signed agent client, testConfig().
 * NOT implemented yet: provisioning, suspend, unsuspend, terminate, upgrade.
 * Those throw a clear exception instead of pretending to work.
 */
class PNCHosting extends Server
{
    public function getConfig($values = []): array
    {
        return [
            [
                'name' => 'agent_url',
                'type' => 'text',
                'label' => 'Agent URL',
                'placeholder' => 'https://node1.example.com:8443',
                'validation' => 'url:https',
                'required' => true,
            ],
            [
                'name' => 'agent_secret',
                'type' => 'password',
                'label' => 'Agent shared secret',
                'required' => true,
            ],
            [
                'name' => 'verify_tls',
                'type' => 'select',
                'label' => 'Verify TLS certificate',
                'options' => [
                    ['value' => '1', 'label' => 'Yes (recommended)'],
                    ['value' => '0', 'label' => 'No (testing only)'],
                ],
                'required' => true,
            ],
        ];
    }

    public function getProductConfig($values = []): array
    {
        return [
            [
                'name' => 'package',
                'type' => 'text',
                'label' => 'Package name',
                'placeholder' => 'starter',
                'required' => true,
            ],
            [
                'name' => 'disk_mb',
                'type' => 'number',
                'label' => 'Disk quota (MB)',
                'required' => true,
            ],
            [
                'name' => 'bandwidth_gb',
                'type' => 'number',
                'label' => 'Bandwidth (GB)',
                'required' => true,
            ],
            [
                'name' => 'max_domains',
                'type' => 'number',
                'label' => 'Max domains',
                'required' => true,
            ],
            [
                'name' => 'max_databases',
                'type' => 'number',
                'label' => 'Max databases',
                'required' => true,
            ],
        ];
    }

    public function testConfig(): bool|string
    {
        try {
            $this->request('GET', '/api/v1/health');

            return true;
        } catch (Exception $e) {
            return $e->getMessage();
        }
    }

    public function createServer(Service $service, $settings, $properties)
    {
        throw new Exception('PNC Hosting: provisioning is not implemented yet (Phase 3).');
    }

    public function suspendServer(Service $service, $settings, $properties)
    {
        throw new Exception('PNC Hosting: suspend is not implemented yet (Phase 3).');
    }

    public function unsuspendServer(Service $service, $settings, $properties)
    {
        throw new Exception('PNC Hosting: unsuspend is not implemented yet (Phase 3).');
    }

    public function terminateServer(Service $service, $settings, $properties)
    {
        throw new Exception('PNC Hosting: terminate is not implemented yet (Phase 3).');
    }

    public function upgradeServer(Service $service, $settings, $properties)
    {
        throw new Exception('PNC Hosting: upgrade is not implemented yet (Phase 3).');
    }

    /**
     * Send an HMAC-signed request to the hosting agent.
     * Signature = HMAC-SHA256(secret, METHOD \n PATH \n TIMESTAMP \n NONCE \n SHA256(body))
     * Note: config() must be called from within this class's own methods.
     */
    protected function request(string $method, string $path, array $body = [], ?string $idempotencyKey = null): array
    {
        $baseUrl = rtrim((string) $this->config('agent_url'), '/');
        $secret = (string) $this->config('agent_secret');
        $verifyTls = filter_var($this->config('verify_tls') ?? '1', FILTER_VALIDATE_BOOLEAN);

        if ($baseUrl === '' || $secret === '') {
            throw new Exception('PNC Hosting: agent URL or secret is not configured.');
        }
        if (!str_starts_with($baseUrl, 'https://')) {
            throw new Exception('PNC Hosting: agent URL must use HTTPS.');
        }
        if (!preg_match('#^/api/v1/[a-z0-9/_-]*$#i', $path)) {
            throw new Exception('PNC Hosting: invalid agent path.');
        }

        $method = strtoupper($method);
        $payload = $body === [] ? '' : json_encode($body, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $nonce = Str::random(32);
        $requestId = (string) Str::uuid();

        $canonical = implode("\n", [$method, $path, $timestamp, $nonce, hash('sha256', $payload)]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        $http = Http::timeout(15)
            ->connectTimeout(5)
            ->acceptJson()
            ->withHeaders([
                'X-PNC-Timestamp' => $timestamp,
                'X-PNC-Nonce' => $nonce,
                'X-PNC-Signature' => $signature,
                'X-Request-Id' => $requestId,
                'Idempotency-Key' => $idempotencyKey ?? $requestId,
            ]);

        if (!$verifyTls) {
            $http = $http->withoutVerifying();
        }

        try {
            $response = $payload === ''
                ? $http->send($method, $baseUrl . $path)
                : $http->withBody($payload, 'application/json')->send($method, $baseUrl . $path);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new Exception('PNC Hosting: cannot connect to agent (request ' . $requestId . ').');
        }

        if ($response->failed()) {
            throw new Exception(sprintf(
                'PNC Hosting agent error (HTTP %d, request %s): %s',
                $response->status(),
                $requestId,
                Str::limit((string) ($response->json('error') ?? 'request failed'), 200)
            ));
        }

        return $response->json() ?? [];
    }
}
