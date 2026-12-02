<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpStorageResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View as ViewComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpStorageResource;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Services\ClusterIpScanService;
use Paymenter\Extensions\Servers\VirtPanel\Services\IpAllocator;
use Paymenter\Extensions\Servers\VirtPanel\Services\IpHealthService;
use Paymenter\Extensions\Servers\VirtPanel\Services\IpStorageService;
use Paymenter\Extensions\Servers\VirtPanel\Services\MacService;

class ListIpStorage extends ListRecords
{
    protected static string $resource = IpStorageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('findFreeIp')
                ->label('Find free IP')
                ->icon('heroicon-o-magnifying-glass')
                ->color('success')
                ->authorize('view')
                ->modalHeading('Find free IPs')
                ->modalDescription('Shows the free IPs the auto-assign rules would give out next (IPs with a problem and held-back IPs are left out). Nothing is changed unless you press Reserve on the result.')
                ->modalSubmitActionLabel('Find')
                ->schema([
                    Select::make('family')
                        ->label('Type')
                        ->options(['ipv4' => 'IPv4', 'ipv6' => 'IPv6'])
                        ->default('ipv4')
                        ->required(),
                    TextInput::make('count')
                        ->label('How many')
                        ->numeric()->minValue(1)->maxValue(50)->default(1)->required(),
                    Select::make('cluster_id')
                        ->label('Cluster')
                        ->options(fn () => Cluster::where('active', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('Any cluster')
                        ->live(),
                    Select::make('pool_id')
                        ->label('Pool')
                        ->searchable()
                        ->options(fn (\Filament\Schemas\Components\Utilities\Get $get) => IpPool::query()
                            ->when($get('cluster_id'), fn ($q, $cluster) => $q->where('cluster_id', $cluster))
                            ->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('Any pool'),
                    Select::make('series')
                        ->label('Series')
                        ->searchable()
                        ->options(fn () => IpAddress::whereNotNull('series')->distinct()->orderBy('series')->pluck('series', 'series')->all())
                        ->placeholder('Any series'),
                    Select::make('order')
                        ->label('Order')
                        ->options(['rules' => 'Follow the auto-assign rules'] + IpAllocator::STRATEGIES)
                        ->default('rules')
                        ->required(),
                ])
                ->action(function (array $data) {
                    $this->findFree($data);
                }),
            Action::make('detectFromClusters')
                ->label('Detect from clusters')
                ->icon('heroicon-o-magnifying-glass-circle')
                ->color('info')
                ->authorize('create')
                ->modalHeading('Detect IPs and MACs from the clusters')
                ->modalDescription('Reads every VM on the cluster (cloud-init IPs, plus the guest agent where it is on) and puts the IPs with the MAC the VM really uses into IP Storage. Nothing is changed on Proxmox. IPs of VMs this panel does not manage are added as Reserved so they are never given out twice.')
                ->modalSubmitActionLabel('Detect now')
                ->schema([
                    Select::make('cluster_id')
                        ->label('Cluster')
                        ->options(fn () => Cluster::where('active', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->placeholder('All active clusters'),
                ])
                ->action(function (array $data) {
                    @set_time_limit(0);

                    try {
                        $cluster = !empty($data['cluster_id']) ? Cluster::find($data['cluster_id']) : null;
                        $result = (new ClusterIpScanService)->scan($cluster);
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->title('Detection failed')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()
                        ->title($result['found'] . ' IP(s) detected')
                        ->body(ClusterIpScanService::describe($result) . ($result['errors'] !== [] ? "\n\nProblems: " . implode('; ', array_slice($result['errors'], 0, 3)) : ''))
                        ->color($result['errors'] !== [] ? 'warning' : 'success')
                        ->persistent($result['errors'] !== [])
                        ->send();
                }),
            Action::make('scanAll')
                ->label('Scan all IPs')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->authorize('update')
                ->modalHeading('Scan all IPs in storage')
                ->modalDescription('Looks at every VM on your active clusters (read-only) and brings the IPs that are already in IP Storage up to date: the VM, its real MAC and the status (an IP used by a VM outside the panel is reserved; an IP whose VM is gone is released). No IP is added and nothing is changed on Proxmox. This can take a while on big clusters.')
                ->modalSubmitActionLabel('Scan now')
                ->action(function () {
                    @set_time_limit(0);

                    try {
                        $result = (new ClusterIpScanService)->refresh(IpAddress::query()->get());
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->title('Scan failed')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()
                        ->title('Scan finished')
                        ->body(ClusterIpScanService::describeRefresh($result) . ($result['errors'] !== [] ? "\n\nProblems: " . implode('; ', array_slice($result['errors'], 0, 3)) : ''))
                        ->color($result['errors'] !== [] ? 'warning' : 'success')
                        ->persistent($result['errors'] !== [])
                        ->send();
                }),
            ActionGroup::make([
                Action::make('checkProblems')
                    ->label('Check problems now')
                    ->icon('heroicon-o-shield-check')
                    ->action(fn () => $this->recheckProblems()),
                Action::make('generateMacs')
                    ->label('Generate MACs')
                    ->icon('heroicon-o-finger-print')
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalHeading('Generate the missing MACs')
                    ->modalDescription('Every IP without a MAC gets one now (IP-based, never changes afterwards). IPs that already have a MAC are not touched. OVH IPs are skipped.')
                    ->modalSubmitActionLabel('Generate')
                    ->action(function () {
                        if (!MacService::enabled()) {
                            Notification::make()->title('Automatic MACs are switched off')->body('Turn them on in VirtPanel → Settings → IP addresses.')->warning()->send();

                            return;
                        }

                        $filled = MacService::fillMissing(IpAddress::query());

                        Notification::make()->title($filled . ' MAC(s) generated')->success()->send();
                    }),
            ])
                ->label('More')
                ->icon('heroicon-m-ellipsis-vertical')
                ->color('gray')
                ->button(),
            Action::make('addIps')
                ->label('Add IPs')
                ->icon('heroicon-o-plus-circle')
                ->authorize('create')
                ->modalHeading('Add IPs to storage')
                ->modalDescription('Keep your IPs here so you never lose track of them. Leave the pool empty to store them without a pool; move them into a pool later.')
                ->modalSubmitActionLabel('Add')
                ->schema([
                    Textarea::make('ips')
                        ->label('IP addresses')
                        ->required()
                        ->rows(6)
                        ->placeholder("203.0.113.10\n203.0.113.20 - 203.0.113.40\n198.51.100.0/28")
                        ->helperText('One per line (or comma separated): a single IP, a range "first - last", or an IPv4 network like 203.0.113.0/28. Up to ' . IpStorageService::MAX_ADDRESSES . ' at a time. Each IP gets its MAC automatically.'),
                    Select::make('pool_id')
                        ->label('Pool (optional)')
                        ->options(fn () => IpStorageResource::poolOptions())
                        ->searchable()
                        ->placeholder('Not in a pool'),
                    TextInput::make('gateway')
                        ->label('Gateway (optional)')
                        ->rules(['nullable', 'ip']),
                    TextInput::make('note')
                        ->label('Note (optional)')
                        ->maxLength(255)
                        ->datalist(IpStorageResource::NOTE_PRESETS),
                    Toggle::make('reserved')
                        ->label('Reserved')
                        ->helperText('Reserved IPs are never given to a VM automatically.'),
                ])
                ->action(function (array $data) {
                    $service = new IpStorageService;
                    $parsed = $service->parse((string) $data['ips']);

                    if ($parsed['errors'] !== []) {
                        Notification::make()
                            ->title('Please check the list')
                            ->body(implode("\n", array_slice($parsed['errors'], 0, 5)))
                            ->danger()
                            ->send();

                        return;
                    }

                    if ($parsed['addresses'] === []) {
                        Notification::make()->title('No IP addresses found')->warning()->send();

                        return;
                    }

                    $pool = !empty($data['pool_id']) ? IpPool::find($data['pool_id']) : null;
                    $result = $service->add($parsed['addresses'], $pool, $data['gateway'] ?? null, $data['note'] ?? null, !empty($data['reserved']));

                    if ($result['outside'] !== []) {
                        Notification::make()
                            ->title('Some IPs are outside the pool subnet — nothing was added')
                            ->body(implode(', ', array_slice($result['outside'], 0, 5)) . (count($result['outside']) > 5 ? '…' : '') . ' (' . ($pool?->subnet() ?? 'pool subnet') . ')')
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title($result['created'] . ' IP(s) added')
                        ->body($result['existing'] > 0 ? $result['existing'] . ' already in storage were skipped.' : null)
                        ->success()
                        ->send();
                }),
        ];
    }

    /** The IP the currently mounted row action was opened for. */
    protected function mountedIp(?array $arguments = null): ?IpAddress
    {
        if ($arguments === null) {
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

        return IpAddress::with(['pool', 'server'])->find((int) ($arguments['id'] ?? 0));
    }

    private function ipGone(): void
    {
        Notification::make()->title('This IP no longer exists')->body('Reload the list.')->warning()->send();
    }

    public function scanIpAction(): Action
    {
        return Action::make('scanIp')
            ->authorize('update')
            ->action(function (array $arguments) {
                $ip = $this->mountedIp($arguments);

                $ip ? IpStorageResource::scanRecord($ip) : $this->ipGone();
            });
    }

    public function editIpAction(): Action
    {
        return Action::make('editIp')
            ->authorize('update')
            ->modalHeading(fn (array $arguments) => 'Edit ' . ($this->mountedIp($arguments)?->address ?? 'IP'))
            ->modalSubmitActionLabel('Save')
            ->fillForm(function (array $arguments): array {
                $ip = $this->mountedIp($arguments);

                return $ip ? [
                    'address' => $ip->address,
                    'gateway' => $ip->gateway,
                    'mac' => $ip->mac,
                    'reserved' => (bool) $ip->reserved,
                    'note' => $ip->note,
                ] : [];
            })
            ->schema([
                TextInput::make('address')
                    ->required()
                    ->rules([
                        'ip',
                        fn () => Rule::unique('ext_virtpanel_ip_addresses', 'address')->ignore($this->mountedIp()?->id),
                        fn () => function (string $attribute, mixed $value, \Closure $fail) {
                            $ip = $this->mountedIp();

                            if ($ip?->pool && !$ip->pool->contains($value)) {
                                $fail('The address must stay inside the pool subnet (' . ($ip->pool->subnet() ?? 'unknown') . ').');
                            }
                        },
                    ])
                    ->disabled(fn () => $this->mountedIp()?->assigned_server_id !== null)
                    ->helperText('Cannot be changed while a VM uses the IP.'),
                TextInput::make('gateway')->rules(['nullable', 'ip']),
                TextInput::make('mac')
                    ->label('MAC (manual)')
                    ->placeholder('02:00:67:97:C7:79')
                    ->rules([
                        ...IpAddress::macRule(),
                        fn () => function (string $attribute, mixed $value, \Closure $fail) {
                            $mac = IpAddress::normalizeMac((string) $value);
                            $ip = $this->mountedIp();

                            if ($mac !== null && $ip && MacService::isTaken($mac, $ip->address)) {
                                $fail('This MAC already belongs to another IP.');
                            }
                        },
                    ])
                    ->helperText(fn () => $this->mountedIp()?->assigned_server_id
                        ? 'A VM uses this IP: the VM keeps its current MAC until it is reinstalled.'
                        : 'Leave it as it is to keep the generated MAC, or type your own.'),
                Toggle::make('reserved')->helperText('Reserved IPs are never given to a VM automatically.'),
                TextInput::make('note')->maxLength(255)->datalist(IpStorageResource::NOTE_PRESETS),
            ])
            ->action(function (array $data, array $arguments) {
                $ip = $this->mountedIp($arguments);

                if (!$ip) {
                    $this->ipGone();

                    return;
                }

                $update = [
                    'gateway' => $data['gateway'] ?? null,
                    'mac' => IpAddress::normalizeMac($data['mac'] ?? null),
                    'reserved' => !empty($data['reserved']),
                    'note' => $data['note'] ?? null,
                ];

                // The address only changes while no VM uses the IP.
                if ($ip->assigned_server_id === null && !empty($data['address'])) {
                    $update['address'] = $data['address'];
                }

                $ip->update($update);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function moveIpToPoolAction(): Action
    {
        return Action::make('moveIpToPool')
            ->authorize('update')
            ->modalHeading(fn (array $arguments) => 'Move ' . ($this->mountedIp($arguments)?->address ?? 'IP') . ' to a pool')
            ->modalDescription('The IP must be inside the pool subnet. If a VM uses it, the VM keeps it.')
            ->schema([
                Select::make('pool_id')->label('Pool')->options(fn () => IpStorageResource::poolOptions())->searchable()->required(),
            ])
            ->action(function (array $data, array $arguments) {
                $ip = $this->mountedIp($arguments);

                if (!$ip) {
                    $this->ipGone();

                    return;
                }

                IpStorageResource::reportMove((new IpStorageService)->moveToPool(collect([$ip]), IpPool::findOrFail($data['pool_id'])));
            });
    }

    public function removeIpFromPoolAction(): Action
    {
        return Action::make('removeIpFromPool')
            ->authorize('update')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Take ' . ($this->mountedIp($arguments)?->address ?? 'IP') . ' out of its pool?')
            ->modalDescription('The IP stays in IP Storage, without a pool, and is no longer given to VMs.')
            ->action(function (array $arguments) {
                $ip = $this->mountedIp($arguments);

                if (!$ip) {
                    $this->ipGone();

                    return;
                }

                (new IpStorageService)->removeFromPool(collect([$ip]));
                Notification::make()->title('Taken out of the pool')->success()->send();
            });
    }

    public function ipMacAction(): Action
    {
        return Action::make('ipMac')
            ->authorize('update')
            ->requiresConfirmation(fn (array $arguments) => !empty($this->mountedIp($arguments)?->mac))
            ->modalHeading('Create a different MAC for this IP?')
            ->modalDescription('The old MAC is dropped. Only do this if you have not bound this IP to its MAC anywhere — or update the binding afterwards.')
            ->action(function (array $arguments) {
                $ip = $this->mountedIp($arguments);

                if (!$ip) {
                    $this->ipGone();

                    return;
                }

                if (!empty($ip->mac) && $ip->assigned_server_id !== null) {
                    Notification::make()->title('A VM uses this IP')->body('Its MAC cannot be changed while the VM runs.')->warning()->send();

                    return;
                }

                if (!MacService::appliesTo($ip)) {
                    Notification::make()->title('OVH IP')->body('The MAC of OVH IPs is an OVH virtual MAC and is handled by the OVH integration.')->warning()->send();

                    return;
                }

                $mac = empty($ip->mac)
                    ? (MacService::ensure($ip) ?? tap(MacService::uniqueFor($ip->address), fn (string $m) => $ip->update(['mac' => $m])))
                    : MacService::regenerate($ip);

                Notification::make()->title('MAC: ' . $mac)->success()->send();
            });
    }

    public function deleteIpAction(): Action
    {
        return Action::make('deleteIp')
            ->authorize('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Remove ' . ($this->mountedIp($arguments)?->address ?? 'IP') . ' from the panel?')
            ->modalDescription(fn (array $arguments) => $this->mountedIp($arguments)?->assigned_server_id
                ? 'Panel only: nothing is changed on Proxmox or on the VM. The IP is detached from the VM in the panel and removed from IP Storage.'
                : 'Panel only: the IP is removed from IP Storage. Nothing is changed on Proxmox.')
            ->modalSubmitActionLabel('Remove from panel')
            ->action(function (array $arguments) {
                $ip = $this->mountedIp($arguments);

                if (!$ip) {
                    $this->ipGone();

                    return;
                }

                (new IpStorageService)->detachFromServer($ip);
                $ip->delete();
                Notification::make()->title('IP removed from the panel')->success()->send();
            });
    }


    /** Use the MAC the VM really has as the stored MAC (fixes "MAC differs from the VM"). */
    public function useVmMacAction(): Action
    {
        return Action::make('useVmMac')
            ->authorize('update')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Store the VM\'s MAC for ' . ($this->mountedIp($arguments)?->address ?? 'this IP') . '?')
            ->modalDescription('The stored MAC becomes the MAC the VM uses now. Nothing is changed on Proxmox. Only do this when the VM is right and the old MAC is not bound anywhere else.')
            ->modalSubmitActionLabel('Use the VM\'s MAC')
            ->action(function (array $arguments) {
                $ip = $this->mountedIp($arguments);

                if (!$ip) {
                    $this->ipGone();

                    return;
                }

                $mac = IpAddress::normalizeMac($ip->detected_mac);

                if (!$mac) {
                    Notification::make()->title('No MAC found on the VM')->body('Scan the IP first.')->warning()->send();

                    return;
                }

                if (MacService::isTaken($mac, $ip->address)) {
                    Notification::make()->title('That MAC already belongs to another IP')->body('Fix the duplicate first.')->warning()->send();

                    return;
                }

                $ip->update(['mac' => $mac]);
                Notification::make()->title('MAC saved: ' . $mac)->success()->send();
            });
    }

    /** An IP assigned to a VM that no longer exists in the panel: make it free again. */
    public function releaseStaleAction(): Action
    {
        return Action::make('releaseStale')
            ->authorize('update')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Release ' . ($this->mountedIp($arguments)?->address ?? 'IP') . '?')
            ->modalDescription('The IP points to a VM that is gone from the panel. It becomes free and can be given out again. Nothing is changed on Proxmox.')
            ->modalSubmitActionLabel('Release')
            ->action(function (array $arguments) {
                $ip = $this->mountedIp($arguments);

                if (!$ip) {
                    $this->ipGone();

                    return;
                }

                if ($ip->server) {
                    Notification::make()->title('The VM still exists')->body('Use Remove, or detach it from the VM.')->warning()->send();

                    return;
                }

                $ip->update(['assigned_server_id' => null, 'nic_index' => null, 'is_extra' => false]);
                Notification::make()->title('IP released')->success()->send();
            });
    }

    /** Reserve one free IP so it is never given out automatically. */
    public function reserveIpAction(): Action
    {
        return Action::make('reserveIp')
            ->authorize('update')
            ->action(function (array $arguments) {
                $ip = $this->mountedIp($arguments);

                if (!$ip) {
                    $this->ipGone();

                    return;
                }

                if ($ip->assigned_server_id !== null) {
                    Notification::make()->title('A VM uses this IP')->warning()->send();

                    return;
                }

                $ip->update(['reserved' => true]);
                Notification::make()->title($ip->address . ' reserved')->success()->send();
            });
    }

    /** Result of the Find free IP button, shown in a card above the tabs. @var array<string, mixed> */
    public array $finder = [];

    /** Problem type picked on the Problems tab (null = all problems). */
    #[Url(as: 'problem')]
    public ?string $problem = null;

    public function findFree(array $data): void
    {
        $family = ($data['family'] ?? 'ipv4') === 'ipv6' ? 'ipv6' : 'ipv4';
        $count = max(1, min(50, (int) ($data['count'] ?? 1)));

        $candidates = IpAddress::query()
            ->whereNull('assigned_server_id')
            ->where('reserved', false)
            ->when(!empty($data['pool_id']), fn (Builder $q) => $q->where('ip_pool_id', (int) $data['pool_id']))
            ->when(!empty($data['cluster_id']), fn (Builder $q) => $q->whereHas('pool', fn (Builder $p) => $p->where('cluster_id', (int) $data['cluster_id'])))
            ->when(!empty($data['series']), fn (Builder $q) => $q->where('series', (string) $data['series']))
            ->with('pool')
            ->get()
            ->filter(fn (IpAddress $ip) => $family === 'ipv4' ? $ip->isIpv4() : $ip->isIpv6())
            ->values();

        $order = (string) ($data['order'] ?? 'rules');
        $ordered = (new IpAllocator)->order($candidates, $order === 'rules' ? null : $order);
        $skipped = IpAllocator::$lastSkipped;
        $picked = $ordered->take($count);

        if ($picked->isEmpty()) {
            $this->finder = [];

            Notification::make()
                ->title('No free IP found')
                ->body($candidates->isEmpty() ? 'Nothing is free with these filters.' : $skipped . ' free IP(s) were left out because of an IP problem or a "Hold back" rule.')
                ->warning()
                ->send();

            return;
        }

        $this->finder = [
            'family' => $family === 'ipv4' ? 'IPv4' : 'IPv6',
            'requested' => $count,
            'available' => $ordered->count(),
            'skipped' => $skipped,
            'order' => $order === 'rules' ? 'auto-assign rules' : (IpAllocator::STRATEGIES[$order] ?? $order),
            'items' => $picked->map(fn (IpAddress $ip) => [
                'id' => $ip->id,
                'address' => $ip->address,
                'pool' => $ip->pool?->name ?? 'Not in pool',
                'series' => $ip->series,
                'gateway' => $ip->gateway ?: $ip->pool?->gateway,
            ])->values()->all(),
        ];
    }

    public function reserveFound(): void
    {
        $ids = collect($this->finder['items'] ?? [])->pluck('id')->all();

        $count = IpAddress::query()
            ->whereIn('id', $ids)
            ->whereNull('assigned_server_id')
            ->where('reserved', false)
            ->get()
            ->each(fn (IpAddress $ip) => $ip->update(['reserved' => true, 'note' => $ip->note ?: 'Reserved (Find free IP)']))
            ->count();

        $this->finder = [];

        Notification::make()->title($count . ' IP(s) reserved')->success()->send();
    }

    public function clearFinder(): void
    {
        $this->finder = [];
    }

    public function recheckProblems(): void
    {
        $map = IpHealthService::map(true);
        $summary = IpHealthService::summary();

        Notification::make()
            ->title($map === [] ? 'No IP problems found' : $summary['ips'] . ' IP(s) need attention')
            ->body($map === [] ? 'Checked every IP in storage.' : $summary['errors'] . ' with an error, ' . $summary['warnings'] . ' with a warning.')
            ->color($map === [] ? 'success' : 'warning')
            ->send();
    }

    /** Problems chip picked in the banner: open the Problems tab filtered on that problem. */
    public function showProblems(?string $code = null): void
    {
        $this->problem = $code ?: null;
        $this->activeTab = 'problems';

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    /** @return array{errors: int, warnings: int, ips: int, by_code: array<string, int>} */
    public function healthSummary(): array
    {
        try {
            return IpHealthService::summary();
        } catch (\Throwable $e) {
            report($e);

            return ['errors' => 0, 'warnings' => 0, 'ips' => 0, 'by_code' => []];
        }
    }

    /** Series picked with the buttons under the tabs (null = all series). */
    #[Url(as: 'series')]
    public ?string $series = null;

    public function mount(): void
    {
        // Rows added by bulk inserts have no series yet: fill them (nothing to do most of the time).
        try {
            IpAddress::fillMissingSeries();
        } catch (\Throwable $e) {
            report($e);
        }

        parent::mount();
    }

    private function scopeSeries(Builder $query): Builder
    {
        return $this->series ? $query->where('series', $this->series) : $query;
    }

    /** The tab bar, followed by one button per IP series. */
    public function getTabsContentComponent(): Component
    {
        return Group::make([
            ViewComponent::make('virtpanel::admin.ip-problems-banner'),
            ViewComponent::make('virtpanel::admin.ip-finder-result'),
            ViewComponent::make('virtpanel::admin.ip-storage-summary'),
            parent::getTabsContentComponent(),
            ViewComponent::make('virtpanel::admin.ip-series-buttons'),
        ]);
    }

    /**
     * Numbers for the strip above the tabs (limited to the picked series, if any).
     *
     * @return array<int, array{label: string, value: int, tone: string, icon: string}>
     */
    public function summaryStats(): array
    {
        try {
            $row = $this->scopeSeries(IpAddress::query())->selectRaw(
                'COUNT(*) AS total,'
                . ' SUM(CASE WHEN assigned_server_id IS NULL AND reserved = 0 THEN 1 ELSE 0 END) AS free,'
                . ' SUM(CASE WHEN assigned_server_id IS NOT NULL THEN 1 ELSE 0 END) AS used,'
                . ' SUM(CASE WHEN assigned_server_id IS NULL AND reserved = 1 THEN 1 ELSE 0 END) AS reserved,'
                . ' SUM(CASE WHEN ip_pool_id IS NULL THEN 1 ELSE 0 END) AS unpooled'
            )->first();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }

        return [
            ['label' => 'Total IPs', 'value' => (int) ($row->total ?? 0), 'tone' => 'primary', 'icon' => 'heroicon-o-archive-box', 'of' => 0],
            ['label' => 'Free', 'value' => (int) ($row->free ?? 0), 'tone' => 'success', 'icon' => 'heroicon-o-check-circle', 'of' => (int) ($row->total ?? 0)],
            ['label' => 'Used', 'value' => (int) ($row->used ?? 0), 'tone' => 'danger', 'icon' => 'heroicon-o-computer-desktop', 'of' => (int) ($row->total ?? 0)],
            ['label' => 'Reserved', 'value' => (int) ($row->reserved ?? 0), 'tone' => 'warning', 'icon' => 'heroicon-o-lock-closed', 'of' => (int) ($row->total ?? 0)],
            ['label' => 'Not in pool', 'value' => (int) ($row->unpooled ?? 0), 'tone' => 'gray', 'icon' => 'heroicon-o-question-mark-circle', 'of' => (int) ($row->total ?? 0)],
        ];
    }

    /**
     * @return array<int, array{series: ?string, name: string, total: int, free: int, active: bool}>
     */
    public function seriesButtons(): array
    {
        try {
            $rows = IpAddress::query()
                ->whereNotNull('series')
                ->selectRaw('series, COUNT(*) AS total, SUM(CASE WHEN assigned_server_id IS NULL AND reserved = 0 THEN 1 ELSE 0 END) AS free')
                ->groupBy('series')
                ->orderByRaw("INET_ATON(SUBSTRING_INDEX(series, '/', 1))")
                ->orderBy('series')
                ->get();

            $buttons = [[
                'series' => null,
                'name' => 'All series',
                'total' => (int) $rows->sum('total'),
                'free' => (int) $rows->sum('free'),
                'active' => !$this->series,
            ]];

            foreach ($rows as $row) {
                $buttons[] = [
                    'series' => (string) $row->series,
                    'name' => (string) $row->series,
                    'total' => (int) $row->total,
                    'free' => (int) $row->free,
                    'active' => $this->series === $row->series,
                ];
            }

            return $buttons;
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    public function setSeries(?string $series = null): void
    {
        $this->series = $series ?: null;

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    public function getTabs(): array
    {
        $counts = null;

        try {
            $counts = IpAddress::query()->selectRaw(
                'COUNT(*) AS total,'
                . ' SUM(CASE WHEN assigned_server_id IS NULL AND reserved = 0 THEN 1 ELSE 0 END) AS free,'
                . ' SUM(CASE WHEN assigned_server_id IS NOT NULL THEN 1 ELSE 0 END) AS used,'
                . ' SUM(CASE WHEN assigned_server_id IS NULL AND reserved = 1 THEN 1 ELSE 0 END) AS reserved,'
                . ' SUM(CASE WHEN ip_pool_id IS NULL THEN 1 ELSE 0 END) AS unpooled,'
                . ' SUM(CASE WHEN detected_at IS NOT NULL THEN 1 ELSE 0 END) AS detected'
            )->first();
        } catch (\Throwable $e) {
            report($e);
        }

        $count = fn (string $key) => $counts ? ((int) $counts->{$key} ?: null) : null;
        $problemCount = IpHealthService::summary()['ips'] ?: null;

        return [
            'all' => Tab::make('All')->icon('heroicon-o-archive-box')->badge($count('total'))
                ->modifyQueryUsing(fn (Builder $query) => $this->scopeSeries($query)),
            'free' => Tab::make('Free')->icon('heroicon-o-check-circle')->badge($count('free'))->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $this->scopeSeries($query)->whereNull('assigned_server_id')->where('reserved', false)),
            'used' => Tab::make('Used')->icon('heroicon-o-computer-desktop')->badge($count('used'))->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $this->scopeSeries($query)->whereNotNull('assigned_server_id')),
            'reserved' => Tab::make('Reserved')->icon('heroicon-o-lock-closed')->badge($count('reserved'))->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $this->scopeSeries($query)->whereNull('assigned_server_id')->where('reserved', true)),
            'detected' => Tab::make('Found on clusters')->icon('heroicon-o-server-stack')->badge($count('detected'))->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $this->scopeSeries($query)->whereNotNull('detected_at')),
            'problems' => Tab::make('Problems')->icon('heroicon-o-exclamation-triangle')->badge($problemCount)->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $this->scopeSeries($query)->whereIn('id', $this->problem && isset(IpHealthService::PROBLEMS[$this->problem])
                    ? IpHealthService::idsWith($this->problem)
                    : (IpHealthService::idsWith() ?: [0]))),
            'unpooled' => Tab::make('Not in pool')->icon('heroicon-o-question-mark-circle')->badge($count('unpooled'))->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $this->scopeSeries($query)->whereNull('ip_pool_id')),
        ];
    }
}
