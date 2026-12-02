<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource\Pages;

use Exception;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View as ViewComponent;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Template;
use Paymenter\Extensions\Servers\VirtPanel\Services\AdminProvisioningService;
use Paymenter\Extensions\Servers\VirtPanel\Services\OrphanService;

class ListServers extends ListRecords
{
    protected static string $resource = ServerResource::class;

    /** Orphan rows of VMs deleted on Proxmox are cleaned up automatically (at most once a minute). */
    public function mount(): void
    {
        try {
            if (Cache::add('virtpanel:orphan-sync', 1, 60)) {
                (new OrphanService)->syncWithProxmox();
            }
        } catch (\Throwable $e) {
            report($e);
        }

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncDeleted')
                ->label('Sync deleted VMs')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->authorize('create')
                ->requiresConfirmation()
                ->modalHeading('Remove orphan rows of deleted VMs')
                ->modalDescription('Checks every orphan VM against Proxmox. Orphans whose VM no longer exists are removed from the panel (their IPs become free), and orphans whose VMID now belongs to another VM get the new name and IPs. Customer VMs are never touched.')
                ->modalSubmitActionLabel('Sync now')
                ->action(function () {
                    Cache::forget('virtpanel:orphan-sync');
                    $r = (new OrphanService)->syncWithProxmox();

                    Notification::make()
                        ->title($r['removed'] . ' deleted VM(s) removed, ' . $r['updated'] . ' updated')
                        ->body($r['errors'] !== [] ? implode('; ', array_slice($r['errors'], 0, 3)) : null)
                        ->success()
                        ->send();
                }),
            Action::make('createVm')
                ->label('Create VM')
                ->icon('heroicon-o-plus-circle')
                ->authorize('create')
                ->color('primary')
                ->modalHeading('Create admin VM')
                ->modalDescription('Provision a VM that is not tied to a Paymenter product or customer. The root password is shown after creation.')
                ->modalSubmitActionLabel('Create VM')
                ->schema([
                    Section::make('Placement')
                        ->columns(2)
                        ->schema([
                            Select::make('cluster_id')
                                ->label('Cluster')
                                ->options(fn () => Cluster::where('active', true)->orderBy('name')->pluck('name', 'id'))
                                ->searchable()
                                ->required()
                                ->live(),
                            Select::make('node')
                                ->label('Node (optional)')
                                ->options(fn (Get $get) => $get('cluster_id')
                                    ? Node::where('cluster_id', $get('cluster_id'))->where('enabled', true)->orderBy('name')->pluck('name', 'name')
                                    : [])
                                ->searchable()
                                ->nullable()
                                ->helperText('Leave empty to use the cluster placement strategy'),
                            Select::make('template_id')
                                ->label('OS template')
                                ->options(fn (Get $get) => $get('cluster_id')
                                    ? Template::where('cluster_id', $get('cluster_id'))->where('enabled', true)->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')
                                    : [])
                                ->searchable()
                                ->required(),
                        ]),
                    Section::make('Configuration')
                        ->columns(2)
                        ->schema([
                            TextInput::make('hostname')
                                ->required()
                                ->maxLength(63)
                                ->placeholder('admin-vm.example.com')
                                ->default('admin-' . strtolower(Str::random(8)))
                                ->rules(['regex:/^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$/']),
                            TextInput::make('cores')
                                ->label('CPU cores')
                                ->numeric()
                                ->required()
                                ->minValue(1)
                                ->maxValue(128)
                                ->default(1),
                            TextInput::make('sockets')
                                ->label('CPU sockets')
                                ->numeric()
                                ->required()
                                ->minValue(1)
                                ->maxValue(4)
                                ->default(1),
                            Select::make('cpu')
                                ->label('CPU model')
                                ->default('x86-64-v2-AES')
                                ->options([
                                    'host' => 'host (passthrough)',
                                    'max' => 'max',
                                    'kvm64' => 'kvm64',
                                    'qemu64' => 'qemu64',
                                    'x86-64-v2' => 'x86-64-v2',
                                    'x86-64-v2-AES' => 'x86-64-v2-AES',
                                    'x86-64-v3' => 'x86-64-v3',
                                    'x86-64-v4' => 'x86-64-v4',
                                ]),
                            TextInput::make('memory')
                                ->label('Memory (MiB)')
                                ->numeric()
                                ->required()
                                ->minValue(128)
                                ->default(1024),
                            TextInput::make('disk')
                                ->label('Disk (GiB)')
                                ->numeric()
                                ->required()
                                ->minValue(1)
                                ->default(8),
                            Select::make('nic_model')
                                ->label('NIC model')
                                ->default('virtio')
                                ->options([
                                    'virtio' => 'virtio (recommended)',
                                    'e1000' => 'e1000',
                                    'e1000e' => 'e1000e',
                                    'rtl8139' => 'rtl8139',
                                    'vmxnet3' => 'vmxnet3',
                                ]),
                            TextInput::make('ratelimit')
                                ->label('Network rate limit (MB/s)')
                                ->numeric()
                                ->minValue(0)
                                ->default(0)
                                ->helperText('0 = unlimited'),
                            TextInput::make('ipv4')
                                ->label('IPv4 addresses')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(32)
                                ->default(1),
                            TextInput::make('ipv6')
                                ->label('IPv6 addresses')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(32)
                                ->default(0),
                        ]),
                    Section::make('Boot')
                        ->columns(2)
                        ->schema([
                            Checkbox::make('autostart')
                                ->label('Autostart on boot')
                                ->default(false),
                            Checkbox::make('start_after_create')
                                ->label('Start after create')
                                ->default(true),
                        ]),
                ])
                ->action(function (array $data) {
                    try {
                        $result = (new AdminProvisioningService)->create($data);
                    } catch (Exception $e) {
                        Notification::make()->title('VM creation failed')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()
                        ->title('Admin VM created')
                        ->body($result['server']->hostname . ' (' . $result['server']->vmid . ' on ' . $result['server']->node . '). Root password: ' . $result['password'])
                        ->success()
                        ->persistent()
                        ->send();
                }),
            Action::make('detectAllIps')
                ->label('Detect IPs')
                ->icon('heroicon-o-magnifying-glass-circle')
                ->color('gray')
                ->authorize('create')
                ->requiresConfirmation()
                ->modalHeading('Detect the IPs of all orphan VMs')
                ->modalDescription('Reads the IPs of every orphan VM (VM config + guest agent) and lists them in IP Storage as used by that VM. Nothing is changed on Proxmox. Run it again any time.')
                ->modalSubmitActionLabel('Detect now')
                ->action(function () {
                    $vms = 0;
                    $ips = 0;
                    $failed = 0;

                    foreach ($this->orphanScope(Server::query())->with('cluster')->get() as $server) {
                        try {
                            $r = (new OrphanService)->detectIps($server);
                            $vms++;
                            $ips += $r['linked'] + $r['created'];
                        } catch (\Throwable $e) {
                            report($e);
                            $failed++;
                        }
                    }

                    Notification::make()
                        ->title($ips . ' IP(s) from ' . $vms . ' orphan VM(s) are in IP Storage')
                        ->body($failed > 0 ? $failed . ' VM(s) could not be read (stopped or unreachable).' : null)
                        ->success()
                        ->send();
                }),
            Action::make('discoverOrphans')
                ->label('Discover orphans')
                ->icon('heroicon-o-magnifying-glass')
                ->authorize('create')
                ->color('gray')
                ->modalHeading('Discover orphan VMs')
                ->modalDescription('Scan the cluster you pick (or all active clusters) for QEMU VMs that are not tracked in this extension and import them as orphan servers. VMs you removed from the panel earlier stay hidden.')
                ->modalSubmitActionLabel('Scan now')
                ->schema([
                    Select::make('cluster_id')
                        ->label('Cluster')
                        ->options(fn () => Cluster::where('active', true)->orderBy('name')->pluck('name', 'id'))
                        ->placeholder('All active clusters')
                        ->native(false)
                        ->helperText('Leave empty to scan every active cluster.'),
                    Checkbox::make('include_removed')
                        ->label('Also re-import VMs I removed from the panel earlier (for the chosen cluster)')
                        ->default(false),
                ])
                ->action(function (array $data) {
                    $result = (new OrphanService)->discover(!empty($data['include_removed']), !empty($data['cluster_id']) ? (int) $data['cluster_id'] : null);

                    $body = $result['imported'] . ' imported, ' . $result['skipped'] . ' skipped';
                    if (($result['removed'] ?? 0) > 0 || ($result['updated'] ?? 0) > 0) {
                        $body .= ', ' . ($result['removed'] ?? 0) . ' deleted VM(s) removed, ' . ($result['updated'] ?? 0) . ' updated';
                    }
                    if (($result['ips'] ?? 0) > 0) {
                        $body .= ', ' . $result['ips'] . ' IP(s) added to IP Storage';
                    }
                    if ($result['errors'] !== []) {
                        $body .= '. Errors: ' . implode('; ', array_slice($result['errors'], 0, 3)) . (count($result['errors']) > 3 ? '…' : '');
                    }

                    Notification::make()
                        ->title('Orphan discovery complete')
                        ->body($body)
                        ->success()
                        ->send();
                }),
        ];
    }

    /** The server the currently mounted box button was opened for. */
    protected function mountedServer(?array $arguments = null): Server
    {
        if ($arguments === null || !isset($arguments['id'])) {
            try {
                $arguments = $this->getMountedAction()?->getArguments() ?? [];
            } catch (\Throwable) {
                $arguments = [];
            }

            if (!isset($arguments['id'])) {
                $last = is_array($this->mountedActions ?? null) ? end($this->mountedActions) : null;
                $arguments = is_array($last) ? ($last['arguments'] ?? []) : [];
            }
        }

        return Server::with(['service.user', 'service.product', 'cluster'])->find((int) ($arguments['id'] ?? 0)) ?? new Server;
    }

    public function serverTransferAction(): Action
    {
        return ServerResource::transferAction('serverTransfer')->record(fn () => $this->mountedServer());
    }

    public function serverDetectIpsAction(): Action
    {
        return ServerResource::detectIpsAction('serverDetectIps')->record(fn () => $this->mountedServer());
    }

    public function serverRemoveOrphanAction(): Action
    {
        return ServerResource::removeOrphanAction('serverRemoveOrphan')->record(fn () => $this->mountedServer());
    }

    /** Cluster picked with the buttons under the Orphan tab (null = all clusters). */
    #[Url(as: 'cluster')]
    public ?int $orphanCluster = null;

    /**
     * One group for "this VM is an orphan". Kept in a single closure so it can be AND-ed with
     * more conditions (a loose orWhere() breaks Filament's "find the clicked row by id" lookup).
     */
    private function orphanScope(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where(function (Builder $inner) {
                $inner->whereNull('service_id')->where('status', '!=', 'admin');
            })->orWhere('status', 'orphan');
        });
    }

    public function getTabs(): array
    {
        return [
            'assigned' => Tab::make('Assigned')
                ->icon('heroicon-o-user')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('service_id')->where('status', '!=', 'orphan')),
            'admin' => Tab::make('Admin')
                ->icon('heroicon-o-wrench')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'admin')),
            'orphan' => Tab::make('Orphan')
                ->icon('heroicon-o-question-mark-circle')
                ->modifyQueryUsing(function (Builder $query) {
                    $this->orphanScope($query);

                    if ($this->orphanCluster) {
                        $query->where('cluster_id', $this->orphanCluster);
                    }

                    return $query;
                }),
        ];
    }

    /**
     * The tab bar, followed (only on the Orphan tab) by one button per cluster.
     */
    public function getTabsContentComponent(): Component
    {
        return Group::make([
            parent::getTabsContentComponent(),
            ViewComponent::make('virtpanel::admin.orphan-cluster-buttons')
                ->visible(fn () => (string) $this->activeTab === 'orphan'),
        ]);
    }

    /**
     * Buttons for the view: "All clusters" plus every cluster with its orphan count.
     *
     * @return array<int, array{id: ?int, name: string, count: int, active: bool}>
     */
    public function orphanClusterButtons(): array
    {
        try {
            $counts = $this->orphanScope(Server::query())
                ->selectRaw('cluster_id, COUNT(*) as total')
                ->groupBy('cluster_id')
                ->pluck('total', 'cluster_id');

            $buttons = [['id' => null, 'name' => 'All clusters', 'count' => (int) $counts->sum(), 'active' => !$this->orphanCluster]];

            foreach (Cluster::query()->orderBy('name')->get(['id', 'name']) as $cluster) {
                $buttons[] = [
                    'id' => (int) $cluster->id,
                    'name' => (string) $cluster->name,
                    'count' => (int) ($counts[$cluster->id] ?? 0),
                    'active' => (int) $this->orphanCluster === (int) $cluster->id,
                ];
            }

            return $buttons;
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    public function setOrphanCluster(?int $clusterId = null): void
    {
        $this->orphanCluster = $clusterId ?: null;

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    /** Leaving or re-entering a tab starts again with all clusters. */
    public function updatingActiveTab(): void
    {
        $this->orphanCluster = null;
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'assigned';
    }
}
