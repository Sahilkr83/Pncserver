<?php

namespace Paymenter\Extensions\Servers\ProxyManager;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Server;
use App\Models\Service;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;

#[ExtensionMeta(
    name: 'Proxy Manager',
    description: 'Sell static IPv4 proxies from your own VPS (works with the proxy-manager API).',
    version: '1.0.0',
    author: 'Proxy Manager',
    url: '',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0ibm9uZSIgc3Ryb2tlPSIjNjM2NmYxIiBzdHJva2Utd2lkdGg9IjIiIHN0cm9rZS1saW5lY2FwPSJyb3VuZCIgc3Ryb2tlLWxpbmVqb2luPSJyb3VuZCI+PHJlY3QgeD0iMyIgeT0iNCIgd2lkdGg9IjE4IiBoZWlnaHQ9IjYiIHJ4PSIxLjUiLz48cmVjdCB4PSIzIiB5PSIxNCIgd2lkdGg9IjE4IiBoZWlnaHQ9IjYiIHJ4PSIxLjUiLz48cGF0aCBkPSJNNyA3aC4wMU03IDE3aC4wMSIvPjwvc3ZnPg=='
)]
class ProxyManager extends Server
{
    public function boot()
    {
        View::addNamespace('proxymanager', __DIR__ . '/resources/views');
    }

    /**
     * Extension settings (Admin > Extensions > Proxy Manager).
     */
    public function getConfig($values = [])
    {
        return [
            [
                'name' => 'host',
                'label' => 'API URL',
                'type' => 'text',
                'default' => 'http://1.2.3.4:8787',
                'description' => 'Address of the proxy-manager API on your VPS, without a trailing slash.',
                'required' => true,
                'validation' => 'url',
            ],
            [
                'name' => 'api_key',
                'label' => 'API key',
                'type' => 'password',
                'description' => 'PM_API_KEY from /etc/proxy-manager.env on the VPS.',
                'required' => true,
            ],
            [
                'name' => 'verify_ssl',
                'label' => 'Verify SSL certificate',
                'type' => 'checkbox',
                'default' => true,
                'description' => 'Only matters if the API URL starts with https://.',
            ],
        ];
    }

    /**
     * Per-product settings (Admin > Products > Server tab).
     * Any of these can also be overridden per order with a configurable option or property of the same name.
     */
    public function getProductConfig($values = [])
    {
        return [
            [
                'name' => 'quantity',
                'label' => 'Proxies (IPs) per order',
                'type' => 'number',
                'default' => 1,
                'required' => true,
                'validation' => 'integer|min:1|max:1000',
                'description' => 'How many IPs the customer gets.',
            ],
            [
                'name' => 'protocol',
                'label' => 'Protocol',
                'type' => 'select',
                'default' => 'http',
                'required' => true,
                'options' => [
                    'http' => 'HTTP / HTTPS',
                    'socks5' => 'SOCKS5',
                ],
            ],
            [
                'name' => 'bandwidth_gb',
                'label' => 'Bandwidth limit (GB)',
                'type' => 'number',
                'default' => 0,
                'required' => true,
                'validation' => 'numeric|min:0',
                'description' => '0 = unlimited. Counted for the whole order; proxies stop when the limit is reached.',
            ],
            [
                'name' => 'reset_usage_on_unsuspend',
                'label' => 'Reset usage when unsuspended',
                'type' => 'checkbox',
                'default' => true,
                'description' => 'Use this for renewals: a paid invoice unsuspends the service and starts a fresh bandwidth count.',
            ],
        ];
    }

    public function createServer(Service $service, $settings, $properties)
    {
        $config = $this->merge($settings, $properties);

        $data = $this->request('POST', '/services', [
            'service_id' => $service->id,
            'quantity' => (int) ($config['quantity'] ?? 1),
            'protocol' => (string) ($config['protocol'] ?? 'http'),
            'bandwidth_gb' => (float) ($config['bandwidth_gb'] ?? 0),
        ]);

        // Only non-secret details are kept here; the customer page reads the rest live from the API.
        $service->properties()->updateOrCreate(
            ['key' => 'proxy_username'],
            ['name' => 'Proxy username', 'value' => $data['username'] ?? '']
        );
        $service->properties()->updateOrCreate(
            ['key' => 'proxy_count'],
            ['name' => 'Proxy count', 'value' => (string) count($data['proxies'] ?? [])]
        );

        return $data;
    }

    public function suspendServer(Service $service, $settings, $properties)
    {
        return $this->request('POST', '/services/' . $service->id . '/suspend');
    }

    public function unsuspendServer(Service $service, $settings, $properties)
    {
        $config = $this->merge($settings, $properties);

        return $this->request('POST', '/services/' . $service->id . '/unsuspend', [
            'reset_usage' => filter_var($config['reset_usage_on_unsuspend'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    public function terminateServer(Service $service, $settings, $properties)
    {
        try {
            return $this->request('DELETE', '/services/' . $service->id);
        } catch (Exception $e) {
            if ($e->getCode() === 404) {
                return []; // already gone on the VPS, nothing left to terminate
            }
            throw $e;
        }
    }

    public function upgradeServer(Service $service, $settings, $properties)
    {
        $config = $this->merge($settings, $properties);

        $data = $this->request('PATCH', '/services/' . $service->id, [
            'quantity' => (int) ($config['quantity'] ?? 1),
            'bandwidth_gb' => (float) ($config['bandwidth_gb'] ?? 0),
        ]);

        $service->properties()->updateOrCreate(
            ['key' => 'proxy_count'],
            ['name' => 'Proxy count', 'value' => (string) count($data['proxies'] ?? [])]
        );

        return $data;
    }

    /**
     * Adds the "Proxies" tab to the customer's service page.
     */
    public function getActions(Service $service, $settings, $properties)
    {
        return [
            [
                'name' => 'proxies',
                'label' => 'Proxies',
                'type' => 'view',
                'function' => 'getProxiesView',
            ],
        ];
    }

    public function getProxiesView(Service $service, $settings, $properties, $view)
    {
        $data = null;
        $error = null;

        try {
            $data = $this->request('GET', '/services/' . $service->id);
        } catch (Exception $e) {
            Log::warning('ProxyManager: could not load service ' . $service->id . ': ' . $e->getMessage());
            $error = 'Could not load your proxy details right now. Please try again in a moment or contact support.';
        }

        return view('proxymanager::proxies', [
            'service' => $service,
            'data' => $data,
            'error' => $error,
        ]);
    }

    private function merge($settings, $properties): array
    {
        return array_merge((array) $settings, (array) $properties);
    }

    private function request(string $method, string $endpoint, array $data = []): array
    {
        $method = strtoupper($method);
        $http = Http::withHeaders([
            'X-API-Key' => (string) $this->config('api_key'),
            'Accept' => 'application/json',
        ])->timeout(30);

        if (! filter_var($this->config('verify_ssl') ?? true, FILTER_VALIDATE_BOOLEAN)) {
            $http = $http->withoutVerifying();
        }

        $options = [];
        if (! empty($data)) {
            $options = $method === 'GET' ? ['query' => $data] : ['json' => $data];
        }

        $response = $http->send($method, rtrim((string) $this->config('host'), '/') . $endpoint, $options);

        if ($response->failed()) {
            $detail = $response->json('detail');
            if (is_array($detail)) {
                $detail = json_encode($detail);
            }

            throw new Exception(
                'Proxy Manager API error (' . $response->status() . '): ' . ($detail ?: $response->body()),
                $response->status()
            );
        }

        return $response->json() ?? [];
    }
}
