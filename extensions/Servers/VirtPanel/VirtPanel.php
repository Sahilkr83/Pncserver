<?php

namespace Paymenter\Extensions\Servers\VirtPanel;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Server as ExtensionServer;
use App\Helpers\ExtensionHelper;
use App\Helpers\NotificationHelper;
use Paymenter\Extensions\Servers\VirtPanel\Services\CustomerMailService;
use App\Models\NotificationTemplate;
use App\Models\Product;
use App\Models\Service;
use Exception;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpRotationRequest;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;
use Paymenter\Extensions\Servers\VirtPanel\Models\OvhAccount;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Paymenter\Extensions\Servers\VirtPanel\Models\Task;
use Paymenter\Extensions\Servers\VirtPanel\Models\Template;
use Paymenter\Extensions\Servers\VirtPanel\Models\TrafficRequest;
use Paymenter\Extensions\Servers\VirtPanel\Services\BackupService;
use Paymenter\Extensions\Servers\VirtPanel\Services\ExtraIpService;
use Paymenter\Extensions\Servers\VirtPanel\Services\MonitorService;
use Paymenter\Extensions\Servers\VirtPanel\Services\AdminNotifier;
use Paymenter\Extensions\Servers\VirtPanel\Services\ProvisioningService;
use Paymenter\Extensions\Servers\VirtPanel\Services\ProxmoxApiClient;
use Paymenter\Extensions\Servers\VirtPanel\Services\StockService;
use Paymenter\Extensions\Servers\VirtPanel\Services\VmService;

#[ExtensionMeta(
    name: 'VirtPanel',
    description: 'VirtPanel — sell KVM virtual machines from your own Proxmox VE cluster: template cloning, cloud-init, IPv4/IPv6 pools with anti-spoof firewalls, IP rotation with approval, OVH IP purchasing, shared access, multiple IPs per VPS, traffic quotas, resource alerts, DDoS auto-protect, console, snapshots and backups.',
    version: '6.1.2',
    author: 'Paymenter',
    url: 'https://paymenter.org',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0iI2U1NzAyMSI+PHBhdGggZD0iTTEyIDJMMiA3djEwbDEwIDUgMTAtNVY3TDEyIDJ6bTAgMi4zMWw3IDMuNTN2LjAxTDExLjk5IDExLjM4IDUgNy44NFY3LjhsNy0zLjQ5ek00IDkuNThsNyAzLjQ5djcuMDVsLTctMy41VjkuNTh6bTE2IDcuMDVsLTcgMy41di03LjA1bDctMy40OXY2Ljk5eiIvPjwvc3ZnPg==',
)]
class VirtPanel extends ExtensionServer
{
    /**
     * Get all the configuration for the extension.
     *
     * Infrastructure (clusters, nodes, templates, IP pools) is managed through
     * the VirtPanel admin resources — the Server row only anchors products.
     *
     * @param  array  $values
     */
    public function getConfig($values = []): array
    {
        return [
            [
                'name' => 'virtpanel_notice',
                'type' => 'placeholder',
                'label' => new HtmlString('VirtPanel does not use per-instance credentials here. Manage <b>Clusters</b> (API tokens), <b>Nodes</b>, <b>Templates</b> and <b>IP Pools</b> from the VirtPanel resources in the admin panel, then assign this server to a product and pick a cluster/template in the product\'s Server tab.'),
            ],
        ];
    }

    /**
     * Get product config.
     *
     * @param  array  $values
     */
    public function getProductConfig($values = []): array
    {
        try {
            $clusters = Cluster::where('active', true)->pluck('name', 'id')->all();
        } catch (Exception) {
            $clusters = [];
        }

        if ($clusters === []) {
            return [
                [
                    'name' => 'virtpanel_no_clusters',
                    'type' => 'placeholder',
                    'label' => new HtmlString('No active clusters found. Create one in the VirtPanel admin first.'),
                ],
            ];
        }

        $templates = [];
        $nodes = [];
        if (!empty($values['cluster'])) {
            try {
                $templates = Template::where('cluster_id', $values['cluster'])
                    ->where('enabled', true)
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all();

                $nodes = Node::where('cluster_id', $values['cluster'])
                    ->where('enabled', true)
                    ->orderBy('name')
                    ->pluck('name', 'name')
                    ->all();
            } catch (Exception) {
                $templates = [];
                $nodes = [];
            }
        }

        return [
            [
                'name' => 'cluster',
                'type' => 'select',
                'label' => 'Cluster',
                'required' => true,
                'options' => $clusters,
                'live' => true,
                'description' => 'VirtPanel cluster the VM is provisioned on',
            ],
            [
                'name' => 'node',
                'type' => 'select',
                'label' => 'Node (optional)',
                'options' => $nodes,
                'description' => 'Pin all VMs of this product to a specific node; leave empty to use the cluster placement strategy',
            ],
            [
                'name' => 'template',
                'type' => 'select',
                'label' => 'OS Template',
                'required' => true,
                'options' => $templates,
                'description' => 'Cloud-init template to full-clone (pick a cluster first)',
            ],
            [
                'name' => 'allow_template_choice',
                'type' => 'checkbox',
                'label' => 'Customer chooses OS',
                'description' => 'Let the customer pick one of the cluster\'s enabled templates at checkout',
            ],
            [
                'name' => 'allow_ip_choice',
                'type' => 'checkbox',
                'label' => 'Customer chooses IPv4',
                'description' => 'Let the customer pick one free IPv4 address from the cluster\'s IP pools at checkout (needs IPv4 count of 1 or more). If the chosen IP was taken meanwhile, another free IPv4 is assigned. Without a pinned node only cluster-wide pools are offered.',
            ],
            [
                'name' => 'cores',
                'type' => 'number',
                'label' => 'CPU Cores',
                'required' => true,
                'default' => 1,
                'min_value' => 1,
                'validation' => 'integer|min:1|max:128',
            ],
            [
                'name' => 'sockets',
                'type' => 'number',
                'label' => 'CPU Sockets',
                'default' => 1,
                'min_value' => 1,
                'validation' => 'integer|min:1|max:4',
            ],
            [
                'name' => 'cpu',
                'type' => 'select',
                'label' => 'CPU Model',
                'default' => 'x86-64-v2-AES',
                'options' => [
                    'host' => 'host (passthrough)',
                    'max' => 'max',
                    'kvm64' => 'kvm64',
                    'qemu64' => 'qemu64',
                    'x86-64-v2' => 'x86-64-v2',
                    'x86-64-v2-AES' => 'x86-64-v2-AES',
                    'x86-64-v3' => 'x86-64-v3',
                    'x86-64-v4' => 'x86-64-v4',
                ],
            ],
            [
                'name' => 'cpulimit',
                'type' => 'number',
                'label' => 'CPU Limit',
                'default' => 0,
                'min_value' => 0,
                'max_value' => 128,
                'description' => 'Limit of CPU usage in cores, 0 = unlimited',
            ],
            [
                'name' => 'cpuunits',
                'type' => 'number',
                'label' => 'CPU Units',
                'default' => 100,
                'min_value' => 1,
                'max_value' => 262144,
                'description' => 'CPU weight relative to other VMs (billing tier differentiation)',
            ],
            [
                'name' => 'memory',
                'type' => 'number',
                'label' => 'Memory',
                'required' => true,
                'suffix' => 'MiB',
                'min_value' => 128,
                'validation' => 'integer|min:128',
            ],
            [
                'name' => 'balloon',
                'type' => 'checkbox',
                'label' => 'Memory Ballooning',
                'default' => '1',
                'description' => 'Allow the host to reclaim unused guest memory',
            ],
            [
                'name' => 'disk',
                'type' => 'number',
                'label' => 'Disk',
                'required' => true,
                'suffix' => 'GiB',
                'min_value' => 1,
                'validation' => 'integer|min:1',
            ],
            [
                'name' => 'nic_model',
                'type' => 'select',
                'label' => 'NIC Model',
                'default' => 'virtio',
                'options' => [
                    'virtio' => 'virtio (recommended)',
                    'e1000' => 'e1000',
                    'e1000e' => 'e1000e',
                    'rtl8139' => 'rtl8139',
                    'vmxnet3' => 'vmxnet3',
                ],
            ],
            [
                'name' => 'ratelimit',
                'type' => 'number',
                'label' => 'Network Rate Limit',
                'suffix' => 'MB/s',
                'min_value' => 0,
                'default' => 0,
                'description' => '0 = unlimited',
            ],
            [
                'name' => 'ipv4',
                'type' => 'number',
                'label' => 'IPv4 Addresses',
                'default' => 1,
                'min_value' => 0,
                'validation' => 'integer|min:0|max:32',
            ],
            [
                'name' => 'ipv6',
                'type' => 'number',
                'label' => 'IPv6 Addresses',
                'default' => 0,
                'min_value' => 0,
                'validation' => 'integer|min:0|max:32',
            ],
            [
                'name' => 'backups',
                'type' => 'number',
                'label' => 'Backup Quota',
                'default' => 0,
                'min_value' => 0,
                'description' => 'Number of backups the customer may keep, 0 = backups disabled',
            ],
            [
                'name' => 'snapshots',
                'type' => 'number',
                'label' => 'Snapshot Quota',
                'default' => 0,
                'min_value' => 0,
                'description' => 'Number of snapshots the customer may keep, 0 = snapshots disabled',
            ],
            [
                'name' => 'autostart',
                'type' => 'checkbox',
                'label' => 'Autostart',
                'description' => 'Start the VM automatically when the Proxmox node boots (onboot)',
            ],
            [
                'name' => 'start_after_create',
                'type' => 'checkbox',
                'label' => 'Start After Create',
                'default' => '1',
                'description' => 'Boot the VM immediately after provisioning finishes',
            ],
            [
                'name' => 'max_ips',
                'type' => 'number',
                'label' => 'Max IP addresses',
                'default' => 0,
                'min_value' => 0,
                'description' => 'Upper limit of IP addresses a server of this product can hold in total (extra IPs bought or assigned stop here). 0 = unlimited',
            ],
            [
                'name' => 'traffic_limit_gb',
                'type' => 'number',
                'label' => 'Monthly traffic limit',
                'default' => 0,
                'min_value' => 0,
                'suffix' => 'GB',
                'description' => '0 = use the global default from VirtPanel → Settings (itself 0 = unlimited). A configurable option with the env variable traffic_limit_gb overrides this per order',
            ],
            [
                'name' => 'traffic_action',
                'type' => 'select',
                'label' => 'When the traffic limit is reached',
                'default' => 'warn',
                'options' => [
                    'warn' => 'Only send warning emails',
                    'throttle' => 'Throttle the network speed',
                    'review' => 'Admin review (stop the server until extra bandwidth is added or the traffic resets)',
                ],
            ],
            [
                'name' => 'ddos_protect',
                'type' => 'checkbox',
                'label' => 'DDoS auto-protect',
                'default' => '1',
                'description' => 'Take the VPS offline for a while when it receives sustained attack traffic (only active when enabled in VirtPanel → Settings)',
            ],
            [
                'name' => 'prevent_purchase_if_no_ips',
                'type' => 'checkbox',
                'label' => 'Block purchase when out of IPs',
                'default' => '0',
                'description' => 'Reject checkout / provisioning when the selected pools have no free IPv4/IPv6 left',
            ],
        ];
    }

    /**
     * Checkout fields: hostname (+ optional customer OS choice).
     */
    public function getCheckoutConfig(Product $product, $values, $settings)
    {
        $stockValidation = function ($attribute, $value, $fail) use ($settings) {
            try {
                $cluster = Cluster::where('active', true)->find($settings['cluster'] ?? null);
                if (!$cluster) {
                    return;
                }

                $node = null;
                if (!empty($settings['node'])) {
                    $node = $cluster->nodes()->where('name', $settings['node'])->where('enabled', true)->first();
                }

                (new StockService)->assertCanDeploy((array) $settings, $cluster, $node);
            } catch (Exception $e) {
                $fail($e->getMessage());
            }
        };

        $fields = [
            [
                'name' => 'hostname',
                'type' => 'text',
                'label' => 'Hostname',
                'required' => true,
                'placeholder' => 'server1.example.com',
                'validation' => ['required', 'string', 'max:63', 'regex:/^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$/', $stockValidation],
            ],
        ];

        if ($this->toBool($settings['allow_template_choice'] ?? false) && !empty($settings['cluster'])) {
            try {
                $templates = Template::where('cluster_id', $settings['cluster'])
                    ->where('enabled', true)
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all();
            } catch (Exception) {
                $templates = [];
            }

            if ($templates !== []) {
                $fields[] = [
                    'name' => 'template',
                    'type' => 'select',
                    'label' => 'Operating System',
                    'required' => true,
                    'options' => $templates,
                ];
            }
        }

        if ($this->toBool($settings['allow_ip_choice'] ?? false) && !empty($settings['cluster']) && (int) ($settings['ipv4'] ?? 0) >= 1) {
            $ipOptions = $this->checkoutIpOptions((array) $settings);

            if ($ipOptions !== []) {
                $fields[] = [
                    'name' => 'virtpanel_ipv4',
                    'type' => 'select',
                    'label' => 'IPv4 address',
                    'required' => true,
                    'default' => 'auto',
                    'options' => ['auto' => 'Automatic (any available IP)'] + $ipOptions,
                    'validation' => ['required', 'string', function ($attribute, $value, $fail) use ($settings) {
                        if ($value === 'auto') {
                            return;
                        }

                        if (!array_key_exists((string) $value, $this->checkoutIpOptions((array) $settings))) {
                            $fail('The selected IP address is no longer available. Please choose another one.');
                        }
                    }],
                ];
            }
        }

        return $fields;
    }

    /**
     * Free IPv4 addresses a customer may pick at checkout: enabled pools of the product's
     * cluster; cluster-wide pools, plus the pinned node's pools when the product pins a node.
     *
     * @return array<string, string> address => address (max 300, ascending)
     */
    private function checkoutIpOptions(array $settings): array
    {
        try {
            $cluster = Cluster::where('active', true)->find($settings['cluster'] ?? null);
            if (!$cluster) {
                return [];
            }

            $node = null;
            if (!empty($settings['node'])) {
                $node = $cluster->nodes()->where('name', $settings['node'])->where('enabled', true)->first();
            }

            return IpAddress::whereHas('pool', fn ($query) => $query
                ->where('cluster_id', $cluster->id)
                ->where('enabled', true)
                ->where(function ($nested) use ($node) {
                    $nested->whereNull('node_id');
                    if ($node) {
                        $nested->orWhere('node_id', $node->id);
                    }
                }))
                ->whereNull('assigned_server_id')
                ->where('reserved', false)
                ->get()
                ->filter(fn (IpAddress $ip) => $ip->isIpv4() && \Paymenter\Extensions\Servers\VirtPanel\Services\IpAllocator::usable($ip))
                ->sortBy(fn (IpAddress $ip) => ip2long($ip->address) ?: 0)
                ->take(300)
                ->mapWithKeys(fn (IpAddress $ip) => [$ip->address => $ip->address])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Check if current configuration is valid: every active cluster must answer GET /version.
     */
    public function testConfig(): bool|string
    {
        try {
            $clusters = Cluster::where('active', true)->get();
        } catch (Exception $e) {
            return 'Cannot read clusters: ' . $e->getMessage();
        }

        if ($clusters->isEmpty()) {
            return 'No active clusters configured yet';
        }

        $failures = [];

        foreach ($clusters as $cluster) {
            try {
                (new ProxmoxApiClient($cluster))->version();
            } catch (Exception $e) {
                $failures[] = $cluster->name . ' (' . $cluster->host . '): ' . $e->getMessage();
            }
        }

        if ($failures === []) {
            return true;
        }

        // The admin panel treats a string as a validation error and disables the
        // Save button, so one dead cluster would block editing every healthy one.
        // Only hard-fail when nothing is reachable; otherwise report the dead
        // ones through the (non-blocking) log and let the save through.
        if (count($failures) === $clusters->count()) {
            return implode(' | ', $failures);
        }

        foreach ($failures as $failure) {
            logger()->warning('VirtPanel: cluster unreachable — ' . $failure);
        }

        return true;
    }

    /**
     * Create a server for the service.
     *
     * @param  array  $settings  (product settings)
     * @param  array  $properties  (checkout options)
     */
    public function createServer(Service $service, $settings, $properties)
    {
        try {
            $data = (new ProvisioningService)->provision($service, $settings, $properties);
        } catch (\Throwable $e) {
            (new AdminNotifier)->notifyAdmin('provision_failed', 'Provisioning failed: service #' . $service->id, $e->getMessage(), 'critical');

            throw $e;
        }

        (new AdminNotifier)->notifyAdmin('new_vps', 'New VPS: ' . ($data['hostname'] ?? 'service #' . $service->id), 'Service #' . $service->id . ' on node ' . ($data['node'] ?? '?') . ' (VMID ' . ($data['vmid'] ?? '?') . '), IP ' . ($data['ip'] ?? '—') . '.', 'info');

        // The install mail with the IP + password. Sent here (post-provision),
        // guarded so a mail failure can never fail the provisioning job — the
        // core new_server_created mail still goes out as usual.
        $this->sendInstalledMail($service, $data);

        return $data;
    }

    /**
     * Suspend a server: force-stop and record the state.
     *
     * @param  array  $settings  (product settings)
     * @param  array  $properties  (checkout options)
     */
    public function suspendServer(Service $service, $settings, $properties)
    {
        $server = $this->managedServer($service);

        (new VmService($server))->stop();
        $server->update(['status' => 'suspended']);
        $server->setMeta(['suspended_by' => 'service']);

        return true;
    }

    /**
     * Unsuspend a server: boot it again and clear the record.
     *
     * @param  array  $settings  (product settings)
     * @param  array  $properties  (checkout options)
     */
    public function unsuspendServer(Service $service, $settings, $properties)
    {
        $server = $this->managedServer($service);

        try {
            (new VmService($server))->start();
        } catch (\Throwable $e) {
            // The listener may already have started it — only fail if it is really not running.
            if (($server->api()->vmStatus($server->node, $server->vmid)['status'] ?? '') !== 'running') {
                throw $e;
            }
        }

        $server->update(['status' => 'active']);
        $server->setMeta(['suspended_by' => null]);

        return true;
    }

    /**
     * Terminate a server: stop, wipe backups, destroy with purge, release IPs.
     *
     * @param  array  $settings  (product settings)
     * @param  array  $properties  (checkout options)
     */
    public function terminateServer(Service $service, $settings, $properties)
    {
        $server = $this->managedServer($service);

        $vm = new VmService($server);
        $vm->stopIfRunning();

        try {
            (new BackupService($server))->deleteAll();
        } catch (Exception $e) {
            report($e);
        }

        $upid = $server->api()->delete($vm->qemuPath(), ['purge' => 1, 'destroy-unreferenced-disks' => 1]);
        if (ProxmoxApiClient::isTask($upid)) {
            $server->api()->waitForTask($server->node, $upid, 300);
        }

        (new ProvisioningService)->releaseIps(server: $server);

        $server->delete();

        foreach (['virtpanel_server_id', 'virtpanel_vmid', 'virtpanel_node', 'virtpanel_cluster_id'] as $key) {
            $service->properties()->where('key', $key)->delete();
        }

        return true;
    }

    /**
     * Upgrade a server: apply the new product's resources, grow disk if needed.
     *
     * @param  array  $settings  (NEW product settings)
     * @param  array  $properties  (checkout options)
     */
    public function upgradeServer(Service $service, $settings, $properties)
    {
        $server = $this->managedServer($service);
        $vm = new VmService($server);

        $vm->applyResources([
            'cores' => $settings['cores'] ?? 1,
            'sockets' => $settings['sockets'] ?? 1,
            'cpu' => $settings['cpu'] ?? 'x86-64-v2-AES',
            'cpulimit' => $settings['cpulimit'] ?? 0,
            'cpuunits' => $settings['cpuunits'] ?? 100,
            'memory' => $settings['memory'] ?? 512,
            'balloon' => $this->toBool($settings['balloon'] ?? true),
        ]);

        // Grow the disk when the new product is larger (PVE cannot shrink)
        $diskGb = (int) ($settings['disk'] ?? 0);
        if ($diskGb > 0) {
            $config = $vm->getConfig();
            $bootDisk = $vm->bootDisk($config);
            $current = $vm->diskSizeGb($config[$bootDisk] ?? null);

            if ($bootDisk && ($current === null || $diskGb > $current)) {
                $vm->resizeDisk($bootDisk, $diskGb . 'G');
            }
        }

        // Extra IPs bought through a configurable option (env variable ipv4 / ipv6) or a
        // bigger product: bring the server's address count up to what is now ordered.
        $wantV4 = isset($settings['ipv4']) && $settings['ipv4'] !== '' ? (int) $settings['ipv4'] : null;
        $wantV6 = isset($settings['ipv6']) && $settings['ipv6'] !== '' ? (int) $settings['ipv6'] : null;

        if ($wantV4 !== null || $wantV6 !== null) {
            $currentV4 = $server->ipAddresses()->get()->filter(fn (IpAddress $ip) => $ip->isIpv4())->count();
            $currentV6 = $server->ipAddresses()->get()->filter(fn (IpAddress $ip) => $ip->isIpv6())->count();

            (new ExtraIpService)->syncToCounts($server, $wantV4 ?? $currentV4, $wantV6 ?? $currentV6, (array) $settings);
        }

        return true;
    }

    /**
     * Service-page actions linking into the client management pages.
     */
    public function getActions(Service $service): array
    {
        $server = Server::where('service_id', $service->id)->first();

        if (!$server) {
            return [];
        }

        $actions = [
            [
                'type' => 'button',
                'label' => 'Manage Server',
                'url' => route('virtpanel.overview', $service),
            ],
        ];

        if ($server->cluster->console_enabled) {
            $actions[] = [
                'type' => 'button',
                'label' => 'Console',
                'url' => route('virtpanel.console', $service),
            ];
        }

        return $actions;
    }

    /**
     * Register routes, views, language lines, Livewire components, policies and
     * permission hooks. Registration only — O(1), no DB/API calls.
     */
    public function boot()
    {
        require __DIR__ . '/routes/web.php';

        View::addNamespace('virtpanel', __DIR__ . '/resources/views');
        Lang::addNamespace('virtpanel', __DIR__ . '/resources/lang');

        foreach ($this->clientComponents() as $alias => $class) {
            Livewire::component($alias, $class);
        }

        Gate::policy(Cluster::class, Policies\ClusterPolicy::class);
        Gate::policy(Node::class, Policies\NodePolicy::class);
        Gate::policy(Template::class, Policies\TemplatePolicy::class);
        Gate::policy(IpPool::class, Policies\IpPoolPolicy::class);
        Gate::policy(IpAddress::class, Policies\IpAddressPolicy::class);
        Gate::policy(IpRotationRequest::class, Policies\IpRotationRequestPolicy::class);
        Gate::policy(Server::class, Policies\ServerPolicy::class);
        Gate::policy(Task::class, Policies\TaskPolicy::class);
        Gate::policy(TrafficRequest::class, Policies\TrafficRequestPolicy::class);
        Gate::policy(OvhAccount::class, Policies\OvhAccountPolicy::class);

        $permissions = fn () => [
            'admin.virtpanel.view' => 'View VirtPanel',
            'admin.virtpanel.create' => 'Create VirtPanel',
            'admin.virtpanel.update' => 'Update VirtPanel',
            'admin.virtpanel.delete' => 'Delete VirtPanel',
            'admin.virtpanel.ovhAccounts.view' => 'View VirtPanel OVH accounts',
            'admin.virtpanel.ovhAccounts.create' => 'Create VirtPanel OVH accounts',
            'admin.virtpanel.ovhAccounts.update' => 'Update VirtPanel OVH accounts',
            'admin.virtpanel.ovhAccounts.delete' => 'Delete VirtPanel OVH accounts',
        ];

        Event::listen('permissions', $permissions);
        Event::listen('api.permissions', $permissions);

        // Admin sets the service to Active by hand -> release the suspended VPS too.
        Event::listen('eloquent.updated: ' . Service::class, function ($service) {
            try {
                (new Services\SuspensionSync)->onServiceUpdated($service);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        $this->registerSchedule();
    }

    /**
     * Register the once-a-minute monitor (traffic, alerts, DDoS auto-protect) on the
     * Laravel scheduler. Needs the standard Paymenter cron entry
     * (`* * * * * php artisan schedule:run`). Registration only — nothing runs here.
     */
    private function registerSchedule(): void
    {
        static $registered = false;

        if ($registered) {
            return;
        }
        $registered = true;

        $register = function (Schedule $schedule) {
            $schedule->call(function () {
                (new MonitorService)->run();
            })->name('virtpanel-monitor')->everyMinute()->withoutOverlapping(5);
        };

        app()->afterResolving(Schedule::class, $register);

        if (app()->resolved(Schedule::class)) {
            $register(app(Schedule::class));
        }
    }

    /**
     * Run migrations on zip install / CLI install.
     */
    public function installed()
    {
        ExtensionHelper::runMigrations('extensions/Servers/VirtPanel/database/migrations');

        // runMigrations() swallows failures, so verify the schema actually
        // landed before seeding/using it — otherwise a failed migration
        // surfaces later as a confusing "table doesn't exist" at the first
        // settings read. On shared hosting the usual cause is a pending global
        // `php artisan migrate` never having been run; surface it plainly.
        if (!Schema::hasTable('ext_virtpanel_settings')) {
            throw new Exception(
                'VirtPanel could not create its database tables. Run "php artisan migrate --path=extensions/Servers/VirtPanel/database/migrations --force" '
                . 'from the Paymenter root (and make sure the core migrations have been run), then re-upload the extension.'
            );
        }

        Setting::seedDefaults();
        $this->seedNotificationTemplate();
    }

    /**
     * Run migrations on upgrade (the Migrator skips ones that already ran).
     */
    public function upgraded($oldVersion = null)
    {
        $this->installed();
    }

    /**
     * Servers never get uninstalled()/installed() on row creation — enabled() is
     * the first-setup hook, so make sure the schema exists here too.
     */
    public function enabled($record)
    {
        $this->installed();
    }

    /**
     * Seed the "VPS installed" notification template (idempotent). The core
     * `new_server_created` mail only renders the product's own email_template —
     * admins must hand-write connection details into it per product. This
     * dedicated template ships the full connection block (IP, port-less SSH
     * line, username, password, node, VMID) automatically for VirtPanel
     * services, so the customer always receives their credentials by mail.
     */
    private function seedNotificationTemplate(): void
    {
        try {
            $template = NotificationTemplate::updateOrCreate(
                ['key' => 'virtpanel_server_installed'],
                [
                    'subject' => 'Your VPS is ready — login details',
                    'enabled' => true,
                    'mail_enabled' => 'force',
                    'in_app_enabled' => 'choice_on',
                    'body' => <<<'HTML'
                        # Your VPS is ready

                        Your virtual server has been installed and is ready to use.

                        **Connection details**
                        - Hostname: {{ $hostname }}
                        - Main IP: {{ $ip }}
                        @isset($ipv6)
                        - IPv6: {{ $ipv6 }}
                        @endisset
                        - Username: {{ $username }}
                        - Password: {{ $password }}
                        - Node: {{ $node }} (VMID {{ $vmid }})
                        @isset($ips)
                        @if(count($ips) > 1)
                        - All IPs: {{ implode(', ', $ips) }}
                        @endif
                        @endisset

                        **SSH**
                        ```
                        ssh {{ $username }}@{{ $ip }}
                        ```

                        You can manage your server (power, console, reinstall, IP rotation) from your client area.
                        HTML,
                    'in_app_title' => 'VPS installed',
                    'in_app_body' => 'Your VPS {{ $hostname }} ({{ $ip }}) is ready. Password: {{ $password }}',
                    'edit_preference_message' => 'Notify me when a VPS is installed',
                ],
            );

            // in_app_url is a DB column but missing from the model's $fillable
            // (KB-04: fillable is not schema truth) — set it explicitly so the
            // in-app feed still deep-links to the service.
            $template->forceFill(['in_app_url' => '{{ route("services.show", $service) }}'])->save();
        } catch (Exception $e) {
            report($e);
        }
    }

    /**
     * Livewire aliases of the client-area pages (contract for routes + getActions).
     */
    private function clientComponents(): array
    {
        return [
            'virtpanel.overview' => Client\Overview::class,
            'virtpanel.console' => Client\Console::class,
            'virtpanel.graphs' => Client\Graphs::class,
            'virtpanel.backups' => Client\Backups::class,
            'virtpanel.snapshots' => Client\Snapshots::class,
            'virtpanel.network' => Client\Network::class,
            'virtpanel.firewall' => Client\Firewall::class,
            'virtpanel.reinstall' => Client\Reinstall::class,
            'virtpanel.settings' => Client\Settings::class,
            'virtpanel.tasks' => Client\Tasks::class,
            'virtpanel.traffic' => Client\Traffic::class,
            'virtpanel.alerts' => Client\Alerts::class,
            'virtpanel.access' => Client\Access::class,
            'virtpanel.shared' => Client\Shared::class,
        ];
    }

    /**
     * Send the "VPS installed" mail (seeded template, IP + password). Guarded:
     * a mail failure must never fail the provisioning job.
     */
    private function sendInstalledMail(Service $service, array $data): void
    {
        // Branded HTML mail (company logo + IP/username/password); guarded inside.
        (new CustomerMailService)->sendInstalled($service, $data);
    }

    /**
     * The managed-server row for a service, or throw (idempotency guard).
     */
    private function managedServer(Service $service): Server
    {
        $server = Server::where('service_id', $service->id)->first();

        if (!$server) {
            throw new Exception('Server does not exist');
        }

        return $server;
    }

    private function toBool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
