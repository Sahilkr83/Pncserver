<?php

namespace Paymenter\Extensions\Servers\ProxTree;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Server;
use App\Events\CartItem\Creating as CartItemCreating;
use App\Events\Invoice\Paid as InvoicePaid;
use App\Events\Order\Creating as OrderCreating;
use App\Models\Service;
use Exception;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Paymenter\Extensions\Servers\ProxTree\Jobs\ReconcileJob;
use Paymenter\Extensions\Servers\ProxTree\Jobs\SyncStockJob;
use Paymenter\Extensions\Servers\ProxTree\Listeners\BlockWhenUnavailable;
use Paymenter\Extensions\Servers\ProxTree\Listeners\ExtendOnInvoicePaid;
use Paymenter\Extensions\Servers\ProxTree\Livewire\Service\Index;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeCache;

#[ExtensionMeta(
    name: 'ProxTree',
    description: 'Provision and manage ProxTree proxy instances from Paymenter.',
    version: '1.3.1',
    author: 'ProxTree',
    url: 'https://github.com/proxtree/proxtree',
)]
class ProxTree extends Server
{
    /**
     * Registration only — runs every request/console/job. No DB, no HTTP.
     */
    public function boot()
    {
        require __DIR__ . '/routes/web.php';

        View::addNamespace('proxtree', __DIR__ . '/resources/views');

        Livewire::component('proxtree.service.index', Index::class);

        Event::listen('permissions', fn () => [
            'admin.proxtree.view' => 'ProxTree: view nodes and rotations',
            'admin.proxtree.manage' => 'ProxTree: manage nodes, IPs and rotations',
        ]);
        Event::listen('api.permissions', fn () => [
            'admin.proxtree.view' => 'ProxTree: view nodes and rotations',
            'admin.proxtree.manage' => 'ProxTree: manage nodes, IPs and rotations',
        ]);

        Event::listen(CartItemCreating::class, BlockWhenUnavailable::class);
        Event::listen(OrderCreating::class, BlockWhenUnavailable::class);
        Event::listen(InvoicePaid::class, ExtendOnInvoicePaid::class);

        Schedule::job(new SyncStockJob)->everyFiveMinutes()->withoutOverlapping();
        Schedule::job(new ReconcileJob)->everyTenMinutes()->withoutOverlapping();
    }

    /**
     * Server-level settings (admin → Servers).
     *
     * @param  array  $values
     */
    public function getConfig($values = []): array
    {
        return [
            [
                'name' => 'url',
                'type' => 'text',
                'label' => 'Control Plane URL',
                'description' => 'Base URL of the ProxTree control plane API (control-planed, default port 8080), e.g. http://10.0.0.1:8080 — NOT the node agent (proxtreed, port 9090).',
                'placeholder' => 'http://10.0.0.1:8080',
                'required' => true,
                'validation' => 'url',
            ],
            [
                'name' => 'api_token',
                'type' => 'password',
                'label' => 'API Token',
                'description' => 'Admin-role API token (ptx_…) from the control plane — the bootstrap token or POST /v1/tokens. NOT the node token you give the agent.',
                'required' => true,
                'encrypted' => true,
            ],
        ];
    }

    /**
     * Zip install / `app:extension:install` — clears the cached product-config
     * descriptors so a freshly installed version renders immediately.
     */
    public function installed()
    {
        SafeCache::forget('product_config');
    }

    /**
     * Zip re-upload / `app:extension:upgrade`. Paymenter caches
     * `getProductConfig()` descriptors for 60 s keyed only by extension +
     * server + values, so without this a plan form can keep rendering the
     * previous release's fields after an upgrade.
     */
    public function upgraded($oldVersion = null)
    {
        SafeCache::forget('product_config');
    }

    /**
     * Re-persist the API token encrypted — covers the create-path plaintext quirk
     * (settings written on server-row creation lack the encrypted flag until re-saved).
     *
     * @param  \App\Models\Server  $record
     */
    public function enabled($record)
    {
        $this->persistTokenEncrypted($record);
        Services\EmailTemplateEnsurer::ensure();
    }

    /**
     * @param  \App\Models\Server  $record
     */
    public function updated($record)
    {
        $this->persistTokenEncrypted($record);
        Services\EmailTemplateEnsurer::ensure();
    }

    /**
     * "Test Connection" in the server form: one cheap authenticated read,
     * with diagnostics that catch the two classic mix-ups: pointing at the
     * agent's control channel instead of the control plane, and using a
     * node token instead of an admin-role API token.
     */
    public function testConfig(): bool|string
    {
        $url = rtrim((string) ($this->config('url') ?? ''), '/');
        $token = (string) ($this->config('api_token') ?? '');

        try {
            $this->client()->nodes();

            return true;
        } catch (Exception $e) {
            // 404 on /v1/nodes usually means the URL is an agent (proxtreed
            // serves /v1/health but has no /v1/nodes) or not ProxTree at all.
            // Markers: control-planed answers /healthz (no auth), proxtreed
            // answers /v1/health (200 with node token, 401 without).
            if (str_contains($e->getMessage(), '(404')) {
                try {
                    $healthz = Http::timeout(5)->get($url . '/healthz');
                    $health = Http::withToken($token)->timeout(5)->get($url . '/v1/health');

                    if ($health->ok() || $health->status() === 401) {
                        $tokenNote = $health->ok()
                            ? ' The token you entered is a node token for this agent — the Server row needs an admin-role API token instead.'
                            : '';

                        return 'That URL answers like a proxtreed NODE AGENT, not the control plane. '
                            . 'Set the Control Plane URL to the control-planed API (default port 8080), '
                            . 'not the agent control channel (default port 9090).' . $tokenNote;
                    }
                    if ($healthz->ok()) {
                        return $e->getMessage(); // real control plane, genuinely odd 404
                    }

                    return 'Nothing ProxTree answers at that URL (no control plane on /healthz, no agent on /v1/health). Check host and port.';
                } catch (\Throwable $ignored) {
                    // fall through to the original error
                }
            }

            if (str_contains($e->getMessage(), '(401') || str_contains($e->getMessage(), '(403')) {
                return 'Token rejected. Use an admin-role API token from the control plane '
                    . '(the bootstrap token from the first control-planed start, or POST /v1/tokens with role "admin") — '
                    . 'a node token only authenticates the agent, not this API.';
            }

            return $e->getMessage();
        }
    }

    /**
     * Per-product plan definition. Descriptor-driven: appending one descriptor
     * to productFields() adds a dimension.
     *
     * @param  array  $values
     */
    public function getProductConfig($values = []): array
    {
        $fields = [];
        $locations = $this->locations();

        if ($locations === null) {
            $fields[] = [
                'name' => 'control_plane_unreachable',
                'type' => 'placeholder',
                'label' => new HtmlString('The ProxTree control plane could not be reached — the location list is unavailable. You can still save; provisioning uses these values as-is.'),
            ];
            $locations = [];
        }

        foreach ($this->productFields($locations) as $field) {
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Create the proxy instances for a service (first paid invoice / free checkout).
     * Returns the data merged into the `new_server_created` email template.
     *
     * @param  array  $settings  (product settings)
     * @param  array  $properties  (service properties)
     *
     * @throws Exception on any failure — a throw lands as a failed job (Paymenter's failed-fulfillment surface)
     */
    public function createServer(Service $service, $settings, $properties)
    {
        return ProxTreeProvisioner::create($service);
    }

    /**
     * @param  array  $settings  (product settings)
     * @param  array  $properties  (service properties)
     */
    public function suspendServer(Service $service, $settings, $properties)
    {
        ProxTreeProvisioner::suspend($service);

        return true;
    }

    /**
     * @param  array  $settings  (product settings)
     * @param  array  $properties  (service properties)
     */
    public function unsuspendServer(Service $service, $settings, $properties)
    {
        ProxTreeProvisioner::resume($service);

        return true;
    }

    /**
     * @param  array  $settings  (product settings)
     * @param  array  $properties  (service properties)
     */
    public function terminateServer(Service $service, $settings, $properties)
    {
        ProxTreeProvisioner::terminate($service);

        return true;
    }

    /**
     * Native service-page actions (only shown while the service is active).
     *
     * @param  array  $settings
     * @param  array  $properties
     */
    public function getActions(Service $service, $settings = [], $properties = []): array
    {
        $instances = ProxTreeProvisioner::instances($service);
        if ($instances === []) {
            return [];
        }

        $first = $instances[0];
        $protocols = array_map('strtoupper', $first['protocols'] ?? []);

        return [
            [
                'type' => 'button',
                'label' => 'Manage Proxy',
                'url' => route('proxtree.services.index', $service),
            ],
            [
                'type' => 'text',
                'label' => 'Proxy',
                'text' => ($first['ip'] ?? '') . ':' . ($first['port'] ?? ''),
            ],
            [
                'type' => 'text',
                'label' => 'Protocols',
                'text' => implode(', ', $protocols),
            ],
        ];
    }

    /**
     * The plan field descriptors for getProductConfig(). Adding a dimension
     * later = appending one descriptor here.
     */
    private function productFields(array $locations): array
    {
        return [
            [
                'name' => 'location',
                'type' => 'select',
                'label' => 'Location',
                'description' => 'Proxy node location. Empty = any online node.',
                'options' => $locations,
                'live' => true,
            ],
            [
                'name' => 'ip_count',
                'type' => 'number',
                'label' => 'IP Count',
                'description' => 'Proxy instances (distinct IPs) per service. Minimum 1.',
                'min_value' => 1,
                'default' => '1',
                'validation' => 'nullable|integer|min:1',
            ],
            [
                'name' => 'instances_per_ip',
                'type' => 'number',
                'label' => 'Instances per IP',
                'description' => 'How many proxies (ports) to bind on each IP. 1 = one proxy per IP. '
                    . 'E.g. IPs 1 x Instances 3 = three proxies sharing one IP on three ports.',
                'min_value' => 1,
                'max_value' => 100,
                'default' => '1',
                'validation' => 'nullable|integer|min:1|max:100',
            ],
            [
                'name' => 'ip_mode',
                'type' => 'select',
                'label' => 'IP Type',
                'description' => 'Any = use shared capacity first and fall back to a dedicated IP when shared is full. '
                    . 'Dedicated = every customer gets an exclusive IP (one proxy per IP, never shared). '
                    . 'Shared = only oversell IPs are used, never consuming a dedicated one.',
                'options' => [
                    'any' => 'Any (shared first, dedicated as fallback)',
                    'dedicated' => 'Dedicated IP only (exclusive)',
                    'oversell' => 'Shared IP only (oversell)',
                ],
                'default' => 'any',
            ],
            [
                'name' => 'protocol_socks5',
                'type' => 'checkbox',
                'label' => 'SOCKS5',
                'default' => true,
            ],
            [
                'name' => 'protocol_socks4',
                'type' => 'checkbox',
                'label' => 'SOCKS4 / 4a',
                'default' => false,
            ],
            [
                'name' => 'protocol_http',
                'type' => 'checkbox',
                'label' => 'HTTP (CONNECT + forward proxy)',
                'default' => true,
            ],
            [
                'name' => 'max_conns',
                'type' => 'number',
                'label' => 'Max Connections',
                'description' => 'Simultaneous connections per instance. 0 = unlimited.',
                'min_value' => 0,
                'default' => '0',
                'validation' => 'nullable|integer|min:0',
            ],
            [
                'name' => 'new_conn_rate',
                'type' => 'number',
                'label' => 'New Connection Rate',
                'description' => 'New connections per second per instance. 0 = unlimited.',
                'min_value' => 0,
                'default' => '0',
                'validation' => 'nullable|integer|min:0',
            ],
        ];
    }

    /**
     * Distinct node locations of THIS control plane, cached 60 s. On failure,
     * falls back to the last known list and finally to null (caller degrades).
     */
    private function locations(): ?array
    {
        $serverKey = md5((string) $this->config('url'));

        return SafeCache::remember('proxtree_locations_' . $serverKey, 60, function () use ($serverKey) {
            try {
                $nodes = $this->client()->nodes();

                $locations = collect($nodes['nodes'] ?? [])
                    ->pluck('location')
                    ->filter(fn ($location) => is_string($location) && $location !== '')
                    ->unique()
                    ->mapWithKeys(fn ($location) => [$location => $location])
                    ->all();

                SafeCache::put('proxtree_locations_fallback_' . $serverKey, $locations, now()->addDays(30));

                return $locations;
            } catch (Exception $e) {
                return SafeCache::get('proxtree_locations_fallback_' . $serverKey);
            }
        });
    }

    /**
     * @throws Exception when URL or token is missing
     */
    private function client(): ControlPlaneClient
    {
        $url = $this->config('url');
        $token = $this->config('api_token');

        if (!$url || !$token) {
            throw new Exception('Control plane URL and API token must be configured');
        }

        return new ControlPlaneClient($url, $token);
    }

    /**
     * @param  \App\Models\Server  $record
     */
    private function persistTokenEncrypted($record): void
    {
        try {
            $token = $record->settings()->where('key', 'api_token')->first()?->value;

            if ($token) {
                $record->settings()->updateOrCreate(
                    ['key' => 'api_token'],
                    ['type' => 'string', 'value' => $token, 'encrypted' => true],
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
