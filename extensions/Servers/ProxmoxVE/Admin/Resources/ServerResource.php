<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources;

use App\Admin\Resources\ServiceResource;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Concerns\InteractsWithProxmox;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ServerResource\Pages\ListServers;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ServerResource\Pages\ViewServer;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ServerResource\RelationManagers\TasksRelationManager;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Node;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Server;
use Paymenter\Extensions\Servers\ProxmoxVE\ProxmoxVE;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\OrphanService;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\VmService;

class ServerResource extends Resource
{
    use InteractsWithProxmox;

    protected static ?string $model = Server::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-computer-desktop';

    protected static string|\UnitEnum|null $navigationGroup = 'Proxmox VE';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Managed Servers';

    protected static ?string $modelLabel = 'Managed Server';

    protected static ?string $pluralModelLabel = 'Managed Servers';

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Service')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('service.id')
                            ->label('Service')
                            ->formatStateUsing(fn ($state) => $state ? '#' . $state : '—')
                            ->placeholder('—')
                            ->url(fn (Server $record) => $record->service_id ? ServiceResource::getUrl('edit', ['record' => $record->service_id]) : null),
                        TextEntry::make('service.user.name')
                            ->label('Customer')
                            ->placeholder('—'),
                        TextEntry::make('service.product.name')
                            ->label('Product')
                            ->placeholder('—'),
                        TextEntry::make('hostname'),
                        TextEntry::make('username'),
                        TextEntry::make('status')
                            ->badge()
                            ->color(fn (string $state) => match ($state) {
                                'active' => 'success',
                                'suspended' => 'warning',
                                'orphan' => 'danger',
                                default => 'gray',
                            })
                            ->formatStateUsing(fn (string $state) => ucfirst($state)),
                    ]),
                Section::make('Proxmox')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('cluster.name'),
                        TextEntry::make('node'),
                        TextEntry::make('vmid')->label('VMID')->badge()->color('gray'),
                        TextEntry::make('template.name')->label('Template')->placeholder('—'),
                        TextEntry::make('last_synced_at')
                            ->label('Last synced')
                            ->since()
                            ->dateTimeTooltip()
                            ->placeholder('never'),
                        TextEntry::make('created_at')->dateTime()->label('Provisioned'),
                    ]),
                Section::make('Live status')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('live_status')
                            ->label('Status')
                            ->badge()
                            ->state(fn (Server $record) => self::liveVmStatus($record)['status'] ?? 'unknown')
                            ->color(fn (string $state) => match ($state) {
                                'running' => 'success',
                                'stopped' => 'gray',
                                'paused' => 'warning',
                                default => 'danger',
                            })
                            ->formatStateUsing(fn (string $state) => ucfirst($state)),
                        TextEntry::make('live_uptime')
                            ->label('Uptime')
                            ->state(function (Server $record) {
                                $status = self::liveVmStatus($record);

                                return $status !== null && ($status['status'] ?? '') === 'running'
                                    ? self::humanUptime((int) ($status['uptime'] ?? 0))
                                    : '—';
                            }),
                        IconEntry::make('live_agent')
                            ->label('Guest agent')
                            ->boolean()
                            ->state(fn (Server $record) => (bool) (self::liveVmStatus($record)['agent'] ?? false)),
                        TextEntry::make('live_cpu')
                            ->label('CPU')
                            ->state(function (Server $record) {
                                $status = self::liveVmStatus($record);

                                if ($status === null || !isset($status['cpu'])) {
                                    return self::usageBar(null);
                                }

                                $cores = (int) (self::vmConfig($record)['cores'] ?? 1);

                                return self::usageBar((float) $status['cpu'] * 100, round((float) $status['cpu'] * max(1, $cores), 1) . ' / ' . $cores . ' cores');
                            })
                            ->html(),
                        TextEntry::make('live_memory')
                            ->label('Memory')
                            ->state(function (Server $record) {
                                $status = self::liveVmStatus($record);

                                if ($status === null || empty($status['maxmem'])) {
                                    return self::usageBar(null);
                                }

                                return self::usageBar(
                                    (int) ($status['mem'] ?? 0) / max(1, (int) $status['maxmem']) * 100,
                                    self::humanBytes((int) ($status['mem'] ?? 0)) . ' / ' . self::humanBytes((int) $status['maxmem'])
                                );
                            })
                            ->html(),
                        TextEntry::make('live_disk')
                            ->label('Disk')
                            ->state(function (Server $record) {
                                $status = self::liveVmStatus($record);

                                if ($status === null || empty($status['maxdisk'])) {
                                    return self::usageBar(null);
                                }

                                return self::usageBar(
                                    (int) ($status['disk'] ?? 0) / max(1, (int) $status['maxdisk']) * 100,
                                    self::humanBytes((int) ($status['disk'] ?? 0)) . ' / ' . self::humanBytes((int) $status['maxdisk'])
                                );
                            })
                            ->html(),
                    ]),
                Section::make('Resources')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('res_cores')
                            ->label('CPU')
                            ->state(function (Server $record) {
                                $config = self::vmConfig($record);

                                return ($config['cores'] ?? '?') . ' core(s) × ' . ($config['sockets'] ?? 1) . ' socket(s)';
                            }),
                        TextEntry::make('res_cpu')
                            ->label('CPU model')
                            ->state(fn (Server $record) => self::vmConfig($record)['cpu'] ?? '—'),
                        TextEntry::make('res_memory')
                            ->label('Memory')
                            ->state(fn (Server $record) => isset(self::vmConfig($record)['memory']) ? self::vmConfig($record)['memory'] . ' MiB' : '—'),
                        TextEntry::make('res_disk')
                            ->label('Boot disk')
                            ->state(function (Server $record) {
                                $config = self::vmConfig($record);

                                if ($config === []) {
                                    return '—';
                                }

                                $vm = new VmService($record);
                                $disk = $vm->bootDisk($config);

                                if (!$disk) {
                                    return '—';
                                }

                                $size = $vm->diskSizeGb($config[$disk] ?? null);

                                return $disk . ($size !== null ? ' — ' . $size . ' GiB' : '');
                            }),
                    ]),
                Section::make('IP addresses')
                    ->schema([
                        TextEntry::make('ip_list')
                            ->label('')
                            ->state(fn (Server $record) => collect($record->ips ?? [])->map(fn (array $ip) => $ip['address'] . (!empty($ip['gateway']) ? ' (gw ' . $ip['gateway'] . ')' : ''))->all())
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->placeholder('No addresses assigned'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('service.id')
                    ->label('Service')
                    ->formatStateUsing(fn ($state) => $state ? '#' . $state : 'Orphan')
                    ->description(fn (Server $record) => $record->service?->user?->name)
                    ->placeholder('Orphan')
                    ->url(fn (Server $record) => $record->service_id ? ServiceResource::getUrl('edit', ['record' => $record->service_id]) : null)
                    ->sortable(),
                TextColumn::make('hostname')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('vmid')
                    ->label('VMID')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('node')
                    ->sortable(),
                TextColumn::make('cluster.name')
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'active' => 'success',
                        'suspended' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->sortable(),
                TextColumn::make('live')
                    ->label('Live')
                    ->badge()
                    ->state(fn (Server $record) => self::liveVms($record->cluster)[$record->vmid]['status'] ?? 'unknown')
                    ->color(fn (string $state) => match ($state) {
                        'running' => 'success',
                        'stopped' => 'gray',
                        default => 'danger',
                    })
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                TextColumn::make('ips')
                    ->label('IPs')
                    ->formatStateUsing(fn (Server $record) => collect($record->ips ?? [])->pluck('address')->join(', '))
                    ->limit(40)
                    ->tooltip(fn (Server $record) => collect($record->ips ?? [])->pluck('address')->join(', '))
                    ->placeholder('—'),
                TextColumn::make('last_synced_at')
                    ->label('Synced')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['service.user', 'service.product', 'cluster']))
            ->filters([
                SelectFilter::make('cluster')
                    ->relationship('cluster', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('node')
                    ->options(fn () => Node::query()->distinct()->orderBy('name')->pluck('name', 'name'))
                    ->searchable(),
                SelectFilter::make('status')
                    ->options([
                        'installing' => 'Installing',
                        'active' => 'Active',
                        'suspended' => 'Suspended',
                        'orphan' => 'Orphan',
                    ]),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('id', 'desc'))
            ->recordActions([
                ViewAction::make(),
                Action::make('console')
                    ->label('Console')
                    ->icon('heroicon-o-computer-desktop')
                    ->color('gray')
                    ->authorize('view')
                    ->visible(fn (Server $record) => $record->cluster->console_enabled && $record->cluster->feature('console'))
                    ->url(fn (Server $record) => route('proxmoxve.admin.console', $record))
                    ->openUrlInNewTab(),
                Action::make('transfer')
                    ->label('Transfer ownership')
                    ->icon('heroicon-o-arrow-right-end-on-rectangle')
                    ->color('primary')
                    ->authorize('update')
                    ->visible(fn (Server $record) => $record->isOrphan())
                    ->schema([
                        Select::make('user_id')
                            ->label('Customer')
                            ->options(fn () => User::orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                        Select::make('product_id')
                            ->label('Product')
                            ->options(fn () => Product::orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (Server $record, array $data) {
                        $user = User::find($data['user_id']);
                        $product = Product::find($data['product_id']);

                        if (!$user || !$product) {
                            Notification::make()->title('User or product not found')->danger()->send();

                            return;
                        }

                        try {
                            (new OrphanService)->transfer($record, $user, $product);
                        } catch (\Throwable $e) {
                            Notification::make()->title('Transfer failed')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()
                            ->title('Ownership transferred')
                            ->body($record->hostname . ' is now assigned to ' . $user->name)
                            ->success()
                            ->send();
                    })
                    ->modalHeading('Transfer orphan ownership')
                    ->modalSubmitActionLabel('Transfer'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('power')
                        ->label('Power')
                        ->icon('heroicon-o-power')
                        ->authorize('update')
                        ->rateLimit(5)
                        ->schema([
                            Select::make('action')
                                ->options([
                                    'start' => 'Start',
                                    'shutdown' => 'Shutdown',
                                    'reboot' => 'Reboot',
                                    'stop' => 'Stop (force)',
                                ])
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $action = $data['action'];
                            $sent = 0;
                            $failed = [];

                            foreach ($records as $server) {
                                try {
                                    (new VmService($server))->powerAsync($action);
                                    $sent++;
                                } catch (\Throwable $e) {
                                    $failed[] = $server->hostname . ': ' . $e->getMessage();
                                }
                            }

                            Notification::make()
                                ->title($sent . ' power command(s) sent')
                                ->body($failed !== [] ? 'Failed: ' . implode('; ', array_slice($failed, 0, 3)) . (count($failed) > 3 ? '…' : '') : null)
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('terminate')
                        ->label('Terminate')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->authorize('delete')
                        ->rateLimit(3)
                        ->requiresConfirmation()
                        ->modalHeading('Terminate selected servers')
                        ->modalDescription('This will permanently destroy the VMs, delete their backups, and release their IP addresses. This cannot be undone.')
                        ->modalSubmitActionLabel('Terminate')
                        ->action(function (Collection $records) {
                            $terminated = 0;
                            $failed = [];

                            foreach ($records as $server) {
                                try {
                                    $service = $server->service;
                                    $extension = new ProxmoxVE;
                                    $extension->terminateServer($service, $service->product->settings->pluck('value', 'key')->all(), []);
                                    $terminated++;
                                } catch (\Throwable $e) {
                                    $failed[] = $server->hostname . ': ' . $e->getMessage();
                                }
                            }

                            Notification::make()
                                ->title($terminated . ' server(s) terminated')
                                ->body($failed !== [] ? 'Failed: ' . implode('; ', array_slice($failed, 0, 3)) . (count($failed) > 3 ? '…' : '') : null)
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            TasksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServers::route('/'),
            'view' => ViewServer::route('/{record}'),
        ];
    }
}
