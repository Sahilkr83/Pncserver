<?php

namespace Paymenter\Extensions\Servers\ProxTree;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Server;
use App\Events\CartItem\Creating as CartItemCreating;
use App\Events\Invoice\Paid as InvoicePaid;
use App\Events\Order\Creating as OrderCreating;
use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Service;
use Exception;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Paymenter\Extensions\Servers\ProxTree\Jobs\ExpiryReminderJob;
use Paymenter\Extensions\Servers\ProxTree\Jobs\HealthReportJob;
use Paymenter\Extensions\Servers\ProxTree\Jobs\MonitorJob;
use Paymenter\Extensions\Servers\ProxTree\Jobs\ProxyDownAlertJob;
use Paymenter\Extensions\Servers\ProxTree\Jobs\ReconcileJob;
use Paymenter\Extensions\Servers\ProxTree\Jobs\SyncStockJob;
use Paymenter\Extensions\Servers\ProxTree\Listeners\BlockWhenUnavailable;
use Paymenter\Extensions\Servers\ProxTree\Listeners\ExtendOnInvoicePaid;
use Paymenter\Extensions\Servers\ProxTree\Livewire\Service\Index;
use Paymenter\Extensions\Servers\ProxTree\Services\AddonSettings;
use Paymenter\Extensions\Servers\ProxTree\Services\CheckoutChoices;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\IpPools;
use Paymenter\Extensions\Servers\ProxTree\Services\Notifier;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeLog;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeCache;
use Paymenter\Extensions\Servers\ProxTree\Services\Schema;
use Throwable;

#[ExtensionMeta(
    name: 'ProxTree',
    description: 'Provision and manage ProxTree proxy instances from Paymenter.',
    version: '3.9.2',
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
        Schedule::job(new MonitorJob)->everyFiveMinutes()->withoutOverlapping();
        Schedule::job(new HealthReportJob)->dailyAt('08:00')->withoutOverlapping();
        Schedule::job(new ExpiryReminderJob)->dailyAt('09:00')->withoutOverlapping();
        Schedule::job(new ProxyDownAlertJob)->everyTenMinutes()->withoutOverlapping();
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
            [
                'name' => 'email_credentials',
                'type' => 'checkbox',
                'label' => 'E-mail proxy credentials',
                'description' => 'On (default): the "server created" e-mail contains username and password. Off: it contains only the addresses and the dashboard link, so credentials are never sent over e-mail.',
                'default' => true,
            ],
            [
                'name' => 'pool_prefix_v4',
                'type' => 'number',
                'label' => 'IP pool size — IPv4 prefix',
                'description' => 'IPv4 addresses are grouped into pools of this prefix length (24 = one /24 series, 16 = one /16). Allowed 8–32. Default 24.',
                'min_value' => 8,
                'default' => '24',
                'validation' => 'nullable|integer|min:8|max:32',
            ],
            [
                'name' => 'pool_prefix_v6',
                'type' => 'number',
                'label' => 'IP pool size — IPv6 prefix',
                'description' => 'IPv6 addresses are grouped into pools of this prefix length. Allowed 16–128. Default 64.',
                'min_value' => 16,
                'default' => '64',
                'validation' => 'nullable|integer|min:16|max:128',
            ],
            [
                'name' => 'alert_email',
                'type' => 'text',
                'label' => 'Alert e-mail(s)',
                'description' => 'Optional. Comma-separated addresses that receive operational alerts: node offline/recovered, new IP rotation request, instance missing on the control plane, low stock.',
                'placeholder' => 'ops@example.com, billing@example.com',
            ],
            [
                'name' => 'alert_webhook_url',
                'type' => 'text',
                'label' => 'Alert webhook URL',
                'description' => 'Optional. Discord or Slack incoming-webhook URL that receives the same alerts.',
                'placeholder' => 'https://discord.com/api/webhooks/…',
                'validation' => 'nullable|url',
            ],
            [
                'name' => 'webhook_urls',
                'type' => 'text',
                'label' => 'Webhook URLs (signed JSON)',
                'description' => 'Optional. Up to 5 http(s) URLs, separated by spaces or commas. Each alert is POSTed as JSON with headers X-ProxTree-Event, X-ProxTree-Timestamp and (when a secret is set) X-ProxTree-Signature = sha256 HMAC of "<timestamp>.<body>".',
                'placeholder' => 'https://example.com/hooks/proxtree',
            ],
            [
                'name' => 'webhook_secret',
                'type' => 'password',
                'label' => 'Webhook secret',
                'description' => 'Optional. Shared secret used to sign webhook requests. Stored encrypted.',
                'encrypted' => true,
            ],
            [
                'name' => 'report_frequency',
                'type' => 'select',
                'label' => 'Health report',
                'description' => 'Summary of node health, proxies, stock and failures, sent through the alert channels (e-mail / webhooks). Weekly = Mondays.',
                'options' => ['off' => 'Off', 'daily' => 'Daily (08:00)', 'weekly' => 'Weekly (Monday 08:00)'],
                'default' => 'off',
            ],
            [
                'name' => 'expiry_reminders',
                'type' => 'checkbox',
                'label' => 'E-mail customers before expiry',
                'description' => 'On: customers get one e-mail 7 days and one 3 days before an active service expires. Off by default. Enabling it mails customers whose service already expires within 7 days once.',
                'default' => false,
            ],
            [
                'name' => 'node_failure_threshold',
                'type' => 'number',
                'label' => 'Node failure threshold',
                'description' => 'A node is marked offline (and alerted) only after this many consecutive checks (5 min apart) report it not online. Allowed 1–20, default 3.',
                'min_value' => 1,
                'default' => '3',
                'validation' => 'nullable|integer|min:1|max:20',
            ],
            [
                'name' => 'maintenance_mode',
                'type' => 'checkbox',
                'label' => 'Maintenance mode (block new orders)',
                'description' => 'On: ProxTree plans on this server cannot be added to a cart or ordered. Existing services are untouched (renewals, suspend, terminate and the customer dashboard keep working). Server-wide only.',
                'default' => false,
            ],
            [
                'name' => 'username_length',
                'type' => 'number',
                'label' => 'Proxy username length',
                'description' => 'Length of newly generated proxy usernames (4–64). 0 = control-plane default. The control plane generates the credentials; it must support username_length for this to take effect (if it rejects the field, the default is used and the order still succeeds).',
                'min_value' => 0,
                'default' => '0',
                'validation' => 'nullable|integer|min:0|max:64',
            ],
            [
                'name' => 'password_length',
                'type' => 'number',
                'label' => 'Proxy password length',
                'description' => 'Length of newly generated proxy passwords (4–64). 0 = control-plane default. Same note as the username length.',
                'min_value' => 0,
                'default' => '0',
                'validation' => 'nullable|integer|min:0|max:64',
            ],
            [
                'name' => 'down_alerts',
                'type' => 'checkbox',
                'label' => 'E-mail customers when a proxy is down',
                'description' => 'Off by default. Every 10 minutes each running proxy is checked; after 2 failed checks in a row the customer gets one e-mail (max one per service per hour) and a short "back online" mail when it recovers. Nothing is restarted or changed automatically.',
                'default' => false,
            ],
            [
                'name' => 'proxy_test_url',
                'type' => 'text',
                'label' => 'Proxy test URL',
                'description' => 'Used by the customer "Test" button: the page is fetched through the customer\'s own proxy and must answer with the visible IP as plain text. Default https://api.ipify.org',
                'default' => 'https://api.ipify.org',
                'validation' => 'nullable|url|max:200',
            ],
            [
                'name' => 'low_stock_threshold',
                'type' => 'number',
                'label' => 'Low-stock alert threshold',
                'description' => 'Alert when a plan has this many sellable units or fewer (and again when it hits 0). 0 = no low-stock alerts.',
                'min_value' => 0,
                'default' => '0',
                'validation' => 'nullable|integer|min:0',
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
        Schema::migrate();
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
        Schema::migrate(); // 1.7.0: additive tables only

        // 1.4.1 stores credentials encrypted: convert rows written by older releases.
        try {
            ProxTreeProvisioner::migrateStoredCredentials();
            SafeCache::put('proxtree_creds_migrated_v1', true, now()->addYears(5));
            Services\EmailTemplateEnsurer::ensure();
        } catch (Throwable $e) {
            report($e);
        }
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

        foreach ($this->productFields($locations, $this->pools() ?? []) as $field) {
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
        try {
            return ProxTreeProvisioner::create($service);
        } catch (Throwable $e) {
            // The customer has usually paid by now: tell the operator right away
            // (once per service per hour) instead of leaving it in Failed Jobs.
            Notifier::admin(
                $service->product?->server,
                'Provisioning failed for service #' . $service->id,
                'Service #' . $service->id . ' (' . ($service->product->name ?? 'proxy') . ') could not be provisioned: '
                    . $e->getMessage() . "\nRetry it from Admin → Failed Jobs, or via \"Trigger Extension Action\" on the service.",
                'create-fail-' . $service->id,
                3600,
            );

            throw $e;
        }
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
    private function productFields(array $locations, array $pools = []): array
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
                'name' => 'ip_pool',
                'type' => 'select',
                'label' => 'IP Pool (series)',
                'description' => 'Sell only IPs from this series (grouped by /24 for IPv4 and /64 for IPv6 by default, see the server settings). Empty = any pool. Create one product per pool so customers choose their pool by choosing the product. Needs control-plane support for the ip_pool filter; without it orders on this plan are rolled back instead of handing out IPs from another series.',
                'options' => $pools,
            ],
            [
                'name' => 'allow_ip_choice',
                'type' => 'checkbox',
                'label' => 'Customer chooses the IP at checkout',
                'description' => 'Shows a list of free IPs on the order form (only when IP Count is 1). The chosen IP is requested from the control plane as ip_pool <ip>/32, so it needs a control plane that honours the ip_pool filter; the list is hidden automatically while it does not. If the chosen IP is taken before provisioning, another IP is assigned and you get an alert. Respects this plan\'s Location, IP Pool and IP Type.',
                'default' => false,
            ],
            [
                'name' => 'allow_node_choice',
                'type' => 'checkbox',
                'label' => 'Customer chooses the node at checkout',
                'description' => 'Shows the nodes that still have free IPs on the order form, each with its free IP count. With IP Count 1 a free IP on the chosen node is assigned; with IP Count above 1 the IPs are taken from the chosen node (only nodes with at least IP Count free IPs are listed, and the node is requested through its location / node_id). Needs a control plane that honours the ip_pool filter (hidden automatically while it does not). If "Customer chooses the IP" is also on, the IP list is shown instead. If the chosen node has no free IP left, another node is used and you get an alert. Node names can be changed under ProxTree → Nodes → Rename.',
                'default' => false,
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
            [
                'name' => 'rotation_policy',
                'type' => 'select',
                'label' => 'IP Rotation',
                'description' => 'Manual = an admin approves each request (default). Automatic = a customer request is accepted immediately. Disabled = customers cannot request rotations.',
                'options' => [
                    'manual' => 'Manual (admin approves)',
                    'auto' => 'Automatic (accepted immediately)',
                    'disabled' => 'Disabled',
                ],
                'default' => 'manual',
            ],
            [
                'name' => 'rotation_cooldown_hours',
                'type' => 'number',
                'label' => 'Rotation cooldown (hours)',
                'description' => 'Minimum hours between two rotation requests for the same proxy. 0 = no cooldown.',
                'min_value' => 0,
                'default' => '0',
                'validation' => 'nullable|integer|min:0',
            ],
            [
                'name' => 'rotation_monthly_limit',
                'type' => 'number',
                'label' => 'Rotation limit (per 30 days)',
                'description' => 'Maximum rotation requests per proxy in any rolling 30 days. 0 = unlimited.',
                'min_value' => 0,
                'default' => '0',
                'validation' => 'nullable|integer|min:0',
            ],
        ];
    }

    /**
     * Order-form fields: an IP picker or a node picker, only when the plan allows it, the plan
     * sells exactly one IP and the control plane can honour the ip_pool filter. Never throws:
     * on any problem the order form simply has no picker and the order uses any IP.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $settings  product settings
     */
    private ?ControlPlaneClient $checkoutClient = null;

    private string $checkoutServerKey = '';

    public function getCheckoutConfig(Product $product, $values = [], $settings = [])
    {
        try {
            // Read the plan's settings from the product itself: what Paymenter passes in may be a
            // collection of setting rows instead of a key => value array.
            $passed = $settings instanceof \Illuminate\Support\Collection ? $settings->all() : (array) $settings;
            $settings = $passed;
            try {
                $settings = array_merge($passed, ExtensionHelper::settingsToArray($product->settings));
            } catch (Throwable) {
            }
            // Talk to the product's own server, not to whatever this instance was configured with.
            $this->checkoutClient = $product->server ? ControlPlaneClient::forServer($product->server) : null;
            $this->checkoutServerKey = (string) ($product->server?->id ?? $this->config('url'));
            $ipChoice = filter_var($settings['allow_ip_choice'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $nodeChoice = filter_var($settings['allow_node_choice'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $ipCount = max(1, (int) ($settings['ip_count'] ?? 1));

            // The IP picker only makes sense for a single-IP plan. The node picker also works for
            // multi-IP plans: all IPs are then taken from the chosen node (by location / node_id).
            if ($ipCount !== 1) {
                $ipChoice = false;
            }

            if (!$ipChoice && !$nodeChoice) {
                return [];
            }

            // Without ip_pool support the IP picker cannot work; the node picker is still listed
            // (every node with free IPs) and the node is requested through its location / node_id.
            $poolOk = $this->controlPlaneHonoursIpPool();

            $serverId = $product->server?->id ? (int) $product->server->id : null;

            if ($ipChoice && $poolOk) {
                $options = $this->checkoutIpOptions($settings, $serverId);

                if ($options !== []) {
                    return [[
                        'name' => ProxTreeProvisioner::CHOSEN_IP_KEY,
                        'type' => 'select',
                        'label' => 'Choose your IP',
                        'description' => 'Pick one of the free IPs, or leave on Automatic.',
                        'required' => true,
                        'default' => 'auto',
                        'options' => ['auto' => 'Automatic (best available)'] + $options,
                        'validation' => 'required|string|max:80',
                    ]];
                }
            }

            if ($nodeChoice) {
                $options = $this->checkoutNodeOptions($settings, $serverId, false, $ipCount);

                if ($options !== []) {
                    return [[
                        'name' => ProxTreeProvisioner::CHOSEN_NODE_KEY,
                        'type' => 'radio',
                        'label' => 'Choose your IP Series',
                        'description' => 'Pick a node (location) with free IPs, or leave on Automatic.',
                        'required' => true,
                        'default' => 'auto',
                        'options' => ['auto' => 'Automatic (best available)'] + $options,
                        'validation' => 'required|string|max:80',
                    ]];
                }
            }

            return [];
        } catch (Throwable $e) {
            SafeLog::warning('ProxTree: no picker at checkout: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Does the control plane honour the ip_pool filter? Asks for a pool that cannot hold a real
     * IP (TEST-NET-1): "no capacity" = filter works, "capacity" or an error = it does not.
     * Cached 10 min when supported, 2 min otherwise.
     */
    private function controlPlaneHonoursIpPool(): bool
    {
        try {
            return CheckoutChoices::honoursIpPool($this->checkoutClient ?? $this->client(), $this->checkoutServerKey !== '' ? $this->checkoutServerKey : (string) $this->config('url'));
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Free IPs this plan may sell (online nodes; plan location, IP type and IP pool), cached 30 s.
     * Shared by the IP picker and the node picker.
     *
     * @param  array<string, mixed>  $settings
     * @return list<array<string, string>>
     */
    private function eligibleChoices(array $settings, ?int $serverId): array
    {
        $location = trim((string) ($settings['location'] ?? ''));
        $mode = in_array(($settings['ip_mode'] ?? 'any'), ['dedicated', 'oversell'], true) ? $settings['ip_mode'] : 'any';
        $pool = IpPools::isCidr((string) ($settings['ip_pool'] ?? '')) ? trim((string) $settings['ip_pool']) : '';
        $key = 'proxtree_checkout_ips_' . md5($this->checkoutServerKey . '|' . $serverId . '|' . $location . '|' . $mode . '|' . $pool);

        return SafeCache::remember($key, 30, function () use ($serverId, $location, $mode, $pool) {
            try {
                return CheckoutChoices::eligible($this->checkoutClient ?? $this->client(), $serverId, $location, $mode, $pool);
            } catch (Throwable) {
                return [];
            }
        });
    }

    /**
     * Free IPs the customer may pick: address => label (location only, no node names). Max 300.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, string>
     */
    private function checkoutIpOptions(array $settings, ?int $serverId = null): array
    {
        $out = [];
        foreach ($this->eligibleChoices($settings, $serverId) as $candidate) {
            $out[$candidate['address']] = $candidate['address'] . ($candidate['location'] !== '' ? ' · ' . $candidate['location'] : '');
        }

        uksort($out, fn ($a, $b) => strcmp(IpPools::sortKey((string) $a), IpPools::sortKey((string) $b)));

        return array_slice($out, 0, max(10, (int) AddonSettings::get($serverId, 'picker_max_ips', 300)), true);
    }

    /**
     * Nodes that still have free IPs for this plan: node id => "Name · Location · N IPs free".
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, string>
     */
    private function checkoutNodeOptions(array $settings, ?int $serverId = null, bool $byLocation = false, int $ipCount = 1): array
    {
        $eligible = $this->eligibleChoices($settings, $serverId);
        $allowed = $byLocation ? CheckoutChoices::nodesByUniqueLocation($eligible) : null;

        $groups = [];
        foreach ($eligible as $candidate) {
            if ($allowed !== null && !isset($allowed[$candidate['node_id']])) {
                continue;
            }
            $id = $candidate['node_id'];
            $groups[$id] ??= ['name' => $candidate['node_name'], 'location' => $candidate['location'], 'free' => 0];
            $groups[$id]['free']++;
        }

        // The node's IP list can contain IPs the control plane will not hand out (registered but not
        // present on the server, slots already used, instances per IP). Where the node is alone in
        // its location, cap the shown number by what the control plane itself reports as free for
        // this plan, so the picker never promises more IPs than an order can get.
        $unique = CheckoutChoices::nodesByUniqueLocation($eligible);
        foreach ($groups as $id => $group) {
            if (!isset($unique[$id]) || $group['location'] === '') {
                continue;
            }
            $real = $this->controlPlaneFreeIps($settings, $group['location']);
            if ($real !== null && $real < $groups[$id]['free']) {
                $groups[$id]['free'] = $real;
            }
        }

        uasort($groups, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        // A node is only offered when it can hold the whole plan (IP Count free IPs).
        $minFree = max(1, $ipCount, (int) AddonSettings::get($serverId, 'picker_min_free_ips', 1));
        $showCounts = (bool) AddonSettings::get($serverId, 'picker_show_counts', true);

        $out = [];
        foreach ($groups as $id => $group) {
            if ($group['free'] < $minFree) {
                continue;
            }

            $out[(string) $id] = $group['name']
                . ($group['location'] !== '' ? ' · ' . $group['location'] : '')
                . ($showCounts ? ' · ' . $group['free'] . ($group['free'] === 1 ? ' IP free' : ' IPs free') : '');
        }

        return $out;
    }

    /**
     * Free IPs the control plane itself reports for this plan in a location (its best node), or
     * null when it does not say. Cached 30 s.
     *
     * @param  array<string, mixed>  $settings
     */
    private function controlPlaneFreeIps(array $settings, string $location): ?int
    {
        $perIp = max(1, min(100, (int) ($settings['instances_per_ip'] ?? 1)));
        $mode = in_array(($settings['ip_mode'] ?? 'any'), ['dedicated', 'oversell'], true) ? $settings['ip_mode'] : 'any';
        $pool = IpPools::isCidr((string) ($settings['ip_pool'] ?? '')) ? trim((string) $settings['ip_pool']) : null;
        $key = 'proxtree_checkout_real_' . md5($this->checkoutServerKey . '|' . $location . '|' . $perIp . '|' . $mode . '|' . $pool);

        $value = SafeCache::remember($key, 30, function () use ($location, $perIp, $mode, $pool) {
            try {
                $answer = ($this->checkoutClient ?? $this->client())->withTimeout(4)->availability($location, 1, null, $perIp, $mode, $pool);
                $detail = $answer['detail'] ?? [];

                if (isset($detail['best_node_free_bundles']) && is_numeric($detail['best_node_free_bundles'])) {
                    return (int) $detail['best_node_free_bundles'];
                }
                if (isset($detail['best_node_free_slots']) && is_numeric($detail['best_node_free_slots'])) {
                    return intdiv((int) $detail['best_node_free_slots'], $perIp);
                }
                if (($answer['available'] ?? true) === false) {
                    return 0;
                }
            } catch (Throwable) {
            }

            return -1;
        });

        return is_int($value) && $value >= 0 ? $value : null;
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
     * IP pools (series) that exist on the control plane, for the plan form.
     * Same caching and last-known-list fallback as locations().
     *
     * @return array<string, string>|null null when never reachable
     */
    private function pools(): ?array
    {
        $serverKey = md5((string) $this->config('url'));
        [$v4, $v6] = IpPools::prefixes([
            'pool_prefix_v4' => $this->config('pool_prefix_v4'),
            'pool_prefix_v6' => $this->config('pool_prefix_v6'),
        ]);
        $cacheKey = 'proxtree_pools_' . $serverKey . '_' . $v4 . '_' . $v6;

        return SafeCache::remember($cacheKey, 60, function () use ($cacheKey, $v4, $v6) {
            try {
                $pools = IpPools::poolOptions($this->client(), $v4, $v6);
                SafeCache::put($cacheKey . '_fallback', $pools, now()->addDays(30));

                return $pools;
            } catch (Exception $e) {
                return SafeCache::get($cacheKey . '_fallback');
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
            foreach (['api_token', 'webhook_secret'] as $key) {
                $value = $record->settings()->where('key', $key)->first()?->value;

                if ($value) {
                    $record->settings()->updateOrCreate(
                        ['key' => $key],
                        ['type' => 'string', 'value' => $value, 'encrypted' => true],
                    );
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
