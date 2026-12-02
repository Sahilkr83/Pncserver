<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource\Pages;

use App\Helpers\ExtensionHelper;
use App\Jobs\Server\TerminateJob;
use Exception;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\Rule;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Concerns\InteractsWithProxmox;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource;
use Paymenter\Extensions\Servers\VirtPanel\Jobs\ReinstallServerJob;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\Template;
use Paymenter\Extensions\Servers\VirtPanel\Services\DdosService;
use Paymenter\Extensions\Servers\VirtPanel\Services\ExtraIpService;
use Paymenter\Extensions\Servers\VirtPanel\Services\ProvisioningService;
use Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService;
use Paymenter\Extensions\Servers\VirtPanel\Services\VmService;

class ViewServer extends ViewRecord
{
    use InteractsWithProxmox;

    protected static string $resource = ServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ServerResource::transferAction()
                ->visible(fn () => $this->record->status !== 'installing'),
            ServerResource::removeOrphanAction()
                ->successRedirectUrl(ServerResource::getUrl('index')),
            ActionGroup::make([
                Action::make('start')
                    ->icon('heroicon-o-play')
                    ->color('success')
                    ->rateLimit(5)
                    ->authorize('update')
                    ->visible(fn () => $this->record->status !== 'installing')
                    ->action(fn () => $this->runPowerAction('start')),
                Action::make('shutdown')
                    ->icon('heroicon-o-stop-circle')
                    ->rateLimit(5)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalDescription('Graceful ACPI shutdown of the guest OS.')
                    ->visible(fn () => $this->record->status !== 'installing')
                    ->action(fn () => $this->runPowerAction('shutdown')),
                Action::make('reboot')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->rateLimit(5)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->visible(fn () => $this->record->status !== 'installing')
                    ->action(fn () => $this->runPowerAction('reboot')),
                Action::make('stop')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->rateLimit(5)
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->modalHeading('Force stop?')
                    ->modalDescription('Pulls the plug — the guest OS gets no chance to shut down cleanly.')
                    ->visible(fn () => $this->record->status !== 'installing')
                    ->action(fn () => $this->runPowerAction('stop')),
            ])
                ->label('Power')
                ->icon('heroicon-o-power')
                ->button(),
            Action::make('syncStatus')
                ->label('Sync status')
                ->icon('heroicon-o-arrow-path')
                ->rateLimit(5)
                ->authorize('update')
                ->action(function () {
                    $record = $this->record;

                    try {
                        $vm = collect($record->api()->clusterResources('vm'))->firstWhere('vmid', $record->vmid);

                        $record->update([
                            'node' => $vm['node'] ?? $record->node,
                            'last_synced_at' => now(),
                        ]);

                        $status = self::liveVmStatus($record->fresh());

                        Notification::make()
                            ->title('Status synchronized')
                            ->body('Node ' . $record->node . ', live status: ' . ($status['status'] ?? 'unknown'))
                            ->success()
                            ->send();
                    } catch (Exception $e) {
                        Notification::make()->title('Sync failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('openConsole')
                ->label('Open console')
                ->icon('heroicon-o-command-line')
                ->visible(fn () => (bool) $this->record->cluster?->console_enabled)
                ->url(function () {
                    $service = $this->record->service;

                    return $service
                        ? route('virtpanel.console', $service)
                        : route('virtpanel.admin.console', $this->record);
                }, true),
            Action::make('reinstall')
                ->label('Reinstall')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('warning')
                ->rateLimit(3)
                ->authorize('update')
                ->visible(fn () => $this->record->status !== 'installing')
                ->schema([
                    Select::make('template_id')
                        ->label('OS template')
                        ->options(fn () => Template::where('cluster_id', $this->record->cluster_id)
                            ->where('enabled', true)
                            ->orderBy('sort_order')
                            ->orderBy('name')
                            ->pluck('name', 'id'))
                        ->default(fn () => $this->record->template_id)
                        ->searchable()
                        ->required(),
                    Checkbox::make('confirm')
                        ->label('I understand the VM is destroyed and re-cloned — all data on it is lost')
                        ->accepted()
                        ->required(),
                ])
                ->action(function (array $data) {
                    $record = $this->record;

                    $template = Template::where('cluster_id', $record->cluster_id)
                        ->where('enabled', true)
                        ->find($data['template_id']);

                    if (!$template) {
                        Notification::make()->title('Template not available on this cluster')->danger()->send();

                        return;
                    }

                    if (!$record->service) {
                        Notification::make()->title('Linked service not found — reinstall aborted')->danger()->send();

                        return;
                    }

                    // Queued: destroy + full clone + configure can take several minutes.
                    // The job emails the new root password to the customer.
                    ReinstallServerJob::dispatch(
                        $record->id,
                        $template->id,
                        ExtensionHelper::settingsToArray($record->service->product->settings),
                        $record->service->user_id,
                    );

                    Notification::make()
                        ->title('Reinstall queued')
                        ->body('The VM is being reinstalled in the background; the customer receives the new root password by email when it finishes.')
                        ->success()
                        ->send();
                }),
            Action::make('assignIp')
                ->label('Assign IP')
                ->icon('heroicon-o-plus-circle')
                ->rateLimit(5)
                ->authorize('update')
                ->schema([
                    Select::make('address_id')
                        ->label('IP address')
                        ->helperText('Free addresses from this cluster\'s pools. In NIC mode the address gets its own virtual interface + cloud-init config (applied on the next guest reboot); otherwise it is only recorded.')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => $this->freeAddressOptions($search))
                        ->getOptionLabelUsing(fn ($value): ?string => IpAddress::find($value)?->address)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $record = $this->record;

                    $address = IpAddress::whereNull('assigned_server_id')
                        ->where('reserved', false)
                        ->whereHas('pool', fn ($query) => $query->where('cluster_id', $record->cluster_id))
                        ->find($data['address_id']);

                    if (!$address) {
                        Notification::make()->title('Address no longer available')->danger()->send();

                        return;
                    }

                    try {
                        (new ExtraIpService)->attachSpecific($record, $address, $record->effectiveSettings());
                    } catch (Exception $e) {
                        Notification::make()->title('Could not assign the address')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()
                        ->title($address->address . ' assigned to ' . $record->hostname)
                        ->body('Restart the server so the guest picks up the new interface.')
                        ->success()
                        ->send();
                }),
            Action::make('unassignIp')
                ->label('Unassign IP')
                ->icon('heroicon-o-minus-circle')
                ->color('warning')
                ->rateLimit(5)
                ->authorize('update')
                ->requiresConfirmation()
                ->visible(fn () => $this->record->ipAddresses()->exists())
                ->schema([
                    Select::make('address_id')
                        ->label('IP address')
                        ->options(fn () => $this->record->ipAddresses()->with('pool')->get()
                            ->mapWithKeys(fn (IpAddress $ip) => [$ip->id => $ip->address . ' (' . ($ip->pool?->name ?? 'pool') . ')']))
                        ->required(),
                ])
                ->action(function (array $data) {
                    $address = $this->record->ipAddresses()->find($data['address_id']);

                    if (!$address) {
                        Notification::make()->title('Address is not attached to this server')->danger()->send();

                        return;
                    }

                    try {
                        (new ExtraIpService)->release($this->record, $address);
                    } catch (Exception $e) {
                        Notification::make()->title('Could not release the address')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title($address->address . ' released back to the pool')->success()->send();
                }),
            Action::make('editResources')
                ->label('Edit resources')
                ->icon('heroicon-o-adjustments-horizontal')
                ->rateLimit(5)
                ->authorize('update')
                ->visible(fn () => $this->record->status !== 'installing')
                ->fillForm(function () {
                    $config = self::vmConfig($this->record);

                    return [
                        'cores' => (int) ($config['cores'] ?? 1),
                        'memory' => (int) ($config['memory'] ?? 512),
                    ];
                })
                ->schema([
                    TextInput::make('cores')
                        ->label('CPU cores')
                        ->numeric()
                        ->required()
                        ->minValue(1)
                        ->maxValue(128),
                    TextInput::make('memory')
                        ->label('Memory (MiB)')
                        ->numeric()
                        ->required()
                        ->minValue(128),
                    TextInput::make('disk_grow')
                        ->label('Grow disk to (GiB)')
                        ->numeric()
                        ->minValue(1)
                        ->helperText('Grow-only — must exceed the current disk size. Leave empty to keep the disk as is.'),
                ])
                ->action(function (array $data) {
                    $record = $this->record;
                    $vm = new VmService($record);

                    try {
                        $config = self::vmConfig($record);

                        $vm->applyResources([
                            'cores' => $data['cores'],
                            'memory' => $data['memory'],
                            // Preserve the current ballooning state (applyResources ties it to memory)
                            'balloon' => ((int) ($config['balloon'] ?? 0)) > 0,
                        ]);

                        if (!empty($data['disk_grow'])) {
                            $disk = $vm->bootDisk($config);

                            if (!$disk) {
                                throw new Exception('No boot disk found on the VM');
                            }

                            $current = $vm->diskSizeGb($config[$disk] ?? null);

                            if ($current !== null && (int) $data['disk_grow'] <= $current) {
                                throw new Exception('Disk is already ' . $current . ' GiB — only growing is possible');
                            }

                            $vm->resizeDisk($disk, (int) $data['disk_grow'] . 'G');
                        }
                    } catch (Exception $e) {
                        Notification::make()->title('Resource update failed')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Resources updated')->success()->send();
                }),
            ActionGroup::make([
                Action::make('releaseDdos')
                    ->label('Release DDoS hold')
                    ->icon('heroicon-o-shield-check')
                    ->color('success')
                    ->requiresConfirmation()
                    ->authorize('update')
                    ->visible(fn () => $this->record->isUnderDdosHold())
                    ->action(function () {
                        $ok = (new DdosService)->release($this->record, true);

                        Notification::make()->title($ok ? 'Hold released' : 'Release failed — check the logs')->color($ok ? 'success' : 'danger')->send();
                        $this->record->refresh();
                    }),
                Action::make('toggleDdosWhitelist')
                    ->label(fn () => $this->record->ddos_whitelisted ? 'Include in DDoS auto-protect' : 'Exclude from DDoS auto-protect')
                    ->icon('heroicon-o-shield-exclamation')
                    ->authorize('update')
                    ->action(function () {
                        $this->record->update(['ddos_whitelisted' => !$this->record->ddos_whitelisted]);

                        Notification::make()->title($this->record->ddos_whitelisted ? 'Excluded from DDoS auto-protect' : 'DDoS auto-protect applies again')->success()->send();
                    }),
                Action::make('trafficLimit')
                    ->label('Traffic limit override')
                    ->icon('heroicon-o-arrows-right-left')
                    ->authorize('update')
                    ->fillForm(fn () => ['limit' => $this->record->traffic_limit_override_gb])
                    ->schema([
                        TextInput::make('limit')
                            ->label('Limit for this server (GB)')
                            ->numeric()
                            ->minValue(0)
                            ->helperText('Empty = follow the product / global limit. 0 = unlimited for this server.'),
                    ])
                    ->action(function (array $data) {
                        $limit = ($data['limit'] ?? '') === '' || $data['limit'] === null ? null : (int) $data['limit'];

                        $this->record->update(['traffic_limit_override_gb' => $limit]);

                        Notification::make()->title('Traffic limit updated')->body('Applied on the next monitor run (within a minute).')->success()->send();
                    }),
                Action::make('resetTraffic')
                    ->label('Reset traffic counters')
                    ->icon('heroicon-o-arrow-path-rounded-square')
                    ->requiresConfirmation()
                    ->modalDescription('Zeroes this cycle\'s usage and lifts any throttle / traffic suspension.')
                    ->authorize('update')
                    ->action(function () {
                        (new TrafficService)->reset($this->record);

                        Notification::make()->title('Traffic counters reset')->success()->send();
                        $this->record->refresh();
                    }),
            ])
                ->label('Protection & traffic')
                ->icon('heroicon-o-shield-check')
                ->button(),
            Action::make('terminate')
                ->label('Terminate')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->rateLimit(3)
                ->authorize('delete')
                ->schema([
                    TextInput::make('confirm_hostname')
                        ->label(fn () => 'Type "' . $this->record->hostname . '" to confirm')
                        ->helperText('Destroys the VM with purge, wipes its backups and releases its IPs. The customer receives the termination email.')
                        ->required()
                        ->rule(fn () => Rule::in([$this->record->hostname])),
                ])
                ->successRedirectUrl(ServerResource::getUrl('index'))
                ->action(function () {
                    $service = $this->record->service;

                    if ($service) {
                        // Core job: extension terminateServer + termination email, off the web request.
                        TerminateJob::dispatch($service);
                    } else {
                        try {
                            (new ProvisioningService)->destroy($this->record);
                        } catch (\Throwable $e) {
                            Notification::make()->title('Termination failed')->body($e->getMessage())->danger()->send();

                            return;
                        }
                    }

                    Notification::make()
                        ->title('Termination queued')
                        ->body('The VM is being destroyed in the background.')
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * Free-address options for the assign-IP select (searchable, capped).
     *
     * @return array<int, string>
     */
    private function freeAddressOptions(string $search): array
    {
        return IpAddress::query()
            ->whereNull('assigned_server_id')
            ->where('reserved', false)
            ->whereHas('pool', fn ($query) => $query->where('cluster_id', $this->record->cluster_id))
            ->when($search !== '', fn ($query) => $query->where('address', 'like', $search . '%'))
            ->with('pool')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (IpAddress $ip) => [$ip->id => $ip->address . ' (' . ($ip->pool?->name ?? 'pool') . ')'])
            ->all();
    }

    private function runPowerAction(string $action): void
    {
        try {
            $vm = new VmService($this->record);

            match ($action) {
                'start' => $vm->start(),
                'shutdown' => $vm->shutdown(),
                'reboot' => $vm->reboot(),
                'stop' => $vm->stop(),
                default => throw new Exception('Unknown power action: ' . $action),
            };

            Notification::make()->title(ucfirst($action) . ' completed on ' . $this->record->hostname)->success()->send();
        } catch (Exception $e) {
            Notification::make()->title(ucfirst($action) . ' failed')->body($e->getMessage())->danger()->send();
        }
    }
}
