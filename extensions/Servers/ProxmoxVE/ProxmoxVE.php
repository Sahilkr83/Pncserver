<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Server as ExtensionServer;
use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Service;
use Exception;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Paymenter\Extensions\Servers\ProxmoxVE\Livewire\Client;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpAddress;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpPool;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpRotationRequest;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Node;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\OvhAccount;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Server;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Setting;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Task;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Template;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\BackupService;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ProvisioningService;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ProxmoxApiClient;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\VmService;

#[ExtensionMeta(
    name: 'ProxmoxVE',
    description: 'Provision and manage Proxmox VE QEMU virtual machines: clone templates, cloud-init, IP pools, power actions, graphs, console, backups and snapshots.',
    version: '1.3.8',
    author: 'Paymenter',
    url: 'https://paymenter.org',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0iI2U1NzAyMSI+PHBhdGggZD0iTTEyIDJMMiA3djEwbDEwIDUgMTAtNVY3TDEyIDJ6bTAgMi4zMWw3IDMuNTN2LjAxTDExLjk5IDExLjM4IDUgNy44NFY3LjhsNy0zLjQ5ek00IDkuNThsNyAzLjQ5djcuMDVsLTctMy41VjkuNTh6bTE2IDcuMDVsLTcgMy41di03LjA1bDctMy40OXY2Ljk5eiIvPjwvc3ZnPg==',
)]
class ProxmoxVE extends ExtensionServer
{
    /**
     * Get all the configuration for the extension.
     *
     * Infrastructure (clusters, nodes, templates, IP pools) is managed through
     * the ProxmoxVE admin resources — the Server row only anchors products.
     *
     * @param  array  $values
     */
    public function getConfig($values = []): array
    {
        return [
            [
                'name' => 'proxmoxve_notice',
                'type' => 'placeholder',
                'label' => new HtmlString('Proxmox VE does not use per-instance credentials here. Manage <b>Clusters</b> (API tokens), <b>Nodes</b>, <b>Templates</b> and <b>IP Pools</b> from the ProxmoxVE resources in the admin panel, then assign this server to a product and pick a cluster/template in the product\'s Server tab.'),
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
                    'name' => 'proxmoxve_no_clusters',
                    'type' => 'placeholder',
                    'label' => new HtmlString('No active Proxmox VE clusters found. Create a cluster in the ProxmoxVE admin resources first.'),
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
                'description' => 'Proxmox VE cluster the VM is provisioned on',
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
        $fields = [
            [
                'name' => 'hostname',
                'type' => 'text',
                'label' => 'Hostname',
                'required' => true,
                'placeholder' => 'server1.example.com',
                'validation' => ['required', 'string', 'max:63', 'regex:/^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$/'],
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

        return $fields;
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

        return $failures === [] ? true : implode(' | ', $failures);
    }

    /**
     * Create a server for the service.
     *
     * @param  array  $settings  (product settings)
     * @param  array  $properties  (checkout options)
     */
    public function createServer(Service $service, $settings, $properties)
    {
        return (new ProvisioningService)->provision($service, $settings, $properties);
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

        (new VmService($server))->start();
        $server->update(['status' => 'active']);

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

        foreach (['proxmoxve_server_id', 'proxmoxve_vmid', 'proxmoxve_node', 'proxmoxve_cluster_id'] as $key) {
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
                'url' => route('proxmoxve.overview', $service),
            ],
        ];

        if ($server->cluster->console_enabled) {
            $actions[] = [
                'type' => 'button',
                'label' => 'Console',
                'url' => route('proxmoxve.console', $service),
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

        View::addNamespace('proxmoxve', __DIR__ . '/resources/views');
        Lang::addNamespace('proxmoxve', __DIR__ . '/resources/lang');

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
        Gate::policy(OvhAccount::class, Policies\OvhAccountPolicy::class);

        $permissions = fn () => [
            'admin.proxmoxve.view' => 'View ProxmoxVE',
            'admin.proxmoxve.create' => 'Create ProxmoxVE',
            'admin.proxmoxve.update' => 'Update ProxmoxVE',
            'admin.proxmoxve.delete' => 'Delete ProxmoxVE',
            'admin.proxmoxve.ovhAccounts.view' => 'View ProxmoxVE OVH accounts',
            'admin.proxmoxve.ovhAccounts.create' => 'Create ProxmoxVE OVH accounts',
            'admin.proxmoxve.ovhAccounts.update' => 'Update ProxmoxVE OVH accounts',
            'admin.proxmoxve.ovhAccounts.delete' => 'Delete ProxmoxVE OVH accounts',
        ];

        Event::listen('permissions', $permissions);
        Event::listen('api.permissions', $permissions);
    }

    /**
     * Run migrations on zip install / CLI install.
     */
    public function installed()
    {
        ExtensionHelper::runMigrations('extensions/Servers/ProxmoxVE/database/migrations');
        Setting::seedDefaults();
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
     * Livewire aliases of the client-area pages (contract for routes + getActions).
     */
    private function clientComponents(): array
    {
        return [
            'proxmoxve.overview' => Client\Overview::class,
            'proxmoxve.console' => Client\Console::class,
            'proxmoxve.graphs' => Client\Graphs::class,
            'proxmoxve.backups' => Client\Backups::class,
            'proxmoxve.snapshots' => Client\Snapshots::class,
            'proxmoxve.network' => Client\Network::class,
            'proxmoxve.firewall' => Client\Firewall::class,
            'proxmoxve.reinstall' => Client\Reinstall::class,
            'proxmoxve.settings' => Client\Settings::class,
            'proxmoxve.tasks' => Client\Tasks::class,
        ];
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
