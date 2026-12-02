<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpStorageResource\Pages\ListIpStorage;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Services\ClusterIpScanService;
use Paymenter\Extensions\Servers\VirtPanel\Services\IpStorageService;
use Paymenter\Extensions\Servers\VirtPanel\Services\MacService;

/**
 * IP Storage: every IP the extension knows — in a pool or not, free or used — in one place.
 */
class IpStorageResource extends Resource
{
    protected static ?string $model = IpAddress::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static string|\UnitEnum|null $navigationGroup = 'VirtPanel';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'IP Storage';

    protected static ?string $modelLabel = 'IP address';

    protected static ?string $pluralModelLabel = 'IP Storage';

    protected static ?string $slug = 'ip-storage';

    /** Short reasons offered as suggestions in the Note field (free text is still allowed). */
    public const NOTE_PRESETS = ['Customer hold', 'Gateway', 'Spare', 'Blacklisted', 'Reserved for upgrade', 'Test'];

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    /** @return array<int, string> pool id => "Pool name · Cluster (N free)" */
    public static function poolOptions(): array
    {
        return IpPool::with('cluster')->orderBy('name')->get()
            ->mapWithKeys(fn (IpPool $pool) => [
                $pool->id => $pool->name . ' · ' . ($pool->cluster?->name ?? '—') . ' (' . $pool->freeAddressesCount() . ' free)',
            ])
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pool.cluster', 'server', 'detectedCluster']))
            ->columns([
                // The IP cell: just the IP; click it and that IP's buttons and details open underneath.
                ViewColumn::make('address')
                    ->label('IP address')
                    ->view('virtpanel::admin.ip-cell')
                    // The IP box takes the whole row width (phone and desktop).
                    ->extraHeaderAttributes(['style' => 'width:100%'])
                    ->extraCellAttributes(['style' => 'width:100%'])
                    ->searchable(query: fn (Builder $query, string $search) => static::searchQuery($query, $search))
                    ->sortable(),
                // The status badge is shown inside the IP box (see ip-cell), so this column is hidden and the box gets the full row width.
                TextColumn::make('state')
                    ->label('Status')
                    ->hidden()
                    ->state(fn (IpAddress $record) => static::statusOf($record))
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Used' => 'danger',
                        'Reserved' => 'warning',
                        default => 'success',
                    })
                    ->icon(fn (string $state) => match ($state) {
                        'Used' => 'heroicon-m-computer-desktop',
                        'Reserved' => 'heroicon-m-lock-closed',
                        default => 'heroicon-m-check-circle',
                    }),
                // Everything below is in the Columns menu (and in the open IP cell); switch on what you want to see.
                TextColumn::make('pool.name')
                    ->label('Pool')
                    ->state(fn (IpAddress $record) => $record->pool?->name ?? 'Not in pool')
                    ->badge()
                    ->color(fn (IpAddress $record) => $record->ip_pool_id ? 'info' : 'gray')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('server.hostname')
                    ->label('Used by')
                    ->placeholder('—')
                    ->description(fn (IpAddress $record) => $record->server?->status === 'orphan' ? 'Orphan VM' : null)
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('mac')
                    ->label('MAC')
                    ->placeholder('No MAC yet')
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->copyMessage('MAC copied')
                    ->searchable()
                    ->sortable()
                    ->icon(fn (IpAddress $record) => $record->macDiffers() ? 'heroicon-m-exclamation-triangle' : null)
                    ->iconPosition(IconPosition::After)
                    ->iconColor('warning')
                    ->tooltip(fn (IpAddress $record) => $record->macDiffers() ? 'The VM uses a different MAC: ' . $record->detected_mac : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('detected_mac')
                    ->label('MAC on VM')
                    ->placeholder('—')
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->searchable()
                    ->color(fn (IpAddress $record) => $record->macDiffers() ? 'danger' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('detected_vm')
                    ->label('Found on VM')
                    ->placeholder('Not scanned')
                    ->description(fn (IpAddress $record) => $record->detected_cluster_id
                        ? ($record->detectedCluster?->name ?? 'Cluster #' . $record->detected_cluster_id) . ' · VMID ' . $record->detected_vmid
                        : null)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $q) => $q->where('detected_vm', 'like', '%' . $search . '%')->orWhere('detected_mac', 'like', '%' . $search . '%')))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('gateway')
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('pool.cluster.name')
                    ->label('Cluster')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source')
                    ->label('Added from')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'orphan' => 'Orphan VM',
                        'manual' => 'IP Storage',
                        'cluster' => 'Cluster scan',
                        default => 'Pool',
                    })
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('note')
                    ->limit(40)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->persistColumnsInSession()
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateIcon('heroicon-o-archive-box')
            ->emptyStateHeading('No IPs here')
            ->emptyStateDescription('Nothing matches the current tab, series, search or filters. Use Add IPs to put addresses into storage.')
            // IPs of one series together, series in numeric order, IPs in numeric order inside a series.
            ->groups([
                Group::make('series')
                    ->label('IP series')
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn (IpAddress $record) => $record->series ?? 'No series')
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderByRaw("INET_ATON(SUBSTRING_INDEX(series, '/', 1)) {$direction}")),
                Group::make('pool.name')
                    ->label('Pool')
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn (IpAddress $record) => $record->pool?->name ?? 'Not in pool'),
            ])
            ->defaultGroup('series')
            ->defaultSort(fn (Builder $query, string $direction) => $query->orderByRaw("INET_ATON(address) {$direction}")->orderBy('address', $direction))
            ->filters([
                SelectFilter::make('pool')
                    ->label('Pool')
                    ->options(fn () => [0 => 'Not in pool'] + IpPool::orderBy('name')->pluck('name', 'id')->all())
                    ->query(function (Builder $query, array $data) {
                        $value = $data['value'] ?? null;

                        return match (true) {
                            $value === null || $value === '' => $query,
                            (string) $value === '0' => $query->whereNull('ip_pool_id'),
                            default => $query->where('ip_pool_id', (int) $value),
                        };
                    }),
                SelectFilter::make('detected_cluster')
                    ->label('Found on cluster')
                    ->options(fn () => Cluster::orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => !empty($data['value']) ? $query->where('detected_cluster_id', (int) $data['value']) : $query),
                SelectFilter::make('problem')
                    ->label('Problem')
                    ->options(fn () => collect(\Paymenter\Extensions\Servers\VirtPanel\Services\IpHealthService::PROBLEMS)->map(fn ($p) => $p[1])->all())
                    ->query(function (Builder $query, array $data) {
                        $code = $data['value'] ?? null;

                        return $code ? $query->whereIn('id', \Paymenter\Extensions\Servers\VirtPanel\Services\IpHealthService::idsWith($code) ?: [0]) : $query;
                    }),
                Filter::make('mac_differs')
                    ->label('MAC differs from VM')
                    ->query(fn (Builder $query) => $query->whereNotNull('detected_mac')->whereNotNull('mac')->whereColumn('detected_mac', '!=', 'mac')),
                Filter::make('no_mac')
                    ->label('Without MAC')
                    ->query(fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNull('mac')->orWhere('mac', ''))),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('scanSelected')
                        ->label('Scan selected')
                        ->icon('heroicon-o-arrow-path')
                        ->authorize('update')
                        ->action(function (Collection $records) {
                            @set_time_limit(0);

                            try {
                                $result = (new ClusterIpScanService)->refresh($records->all());
                            } catch (\Throwable $e) {
                                report($e);
                                Notification::make()->title('Scan failed')->body($e->getMessage())->danger()->send();

                                return;
                            }

                            Notification::make()
                                ->title('Scan finished')
                                ->body(ClusterIpScanService::describeRefresh($result))
                                ->color($result['errors'] !== [] ? 'warning' : 'success')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('moveToPool')
                        ->label('Move to pool')
                        ->icon('heroicon-o-arrow-right-circle')
                        ->authorize('update')
                        ->schema([
                            Select::make('pool_id')->label('Pool')->options(fn () => static::poolOptions())->searchable()->required(),
                        ])
                        ->modalDescription('IPs outside the pool subnet or already in the pool are skipped. An IP in use by a VM stays with its VM.')
                        ->action(function (Collection $records, array $data) {
                            static::reportMove((new IpStorageService)->moveToPool($records, IpPool::findOrFail($data['pool_id'])));
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('removeFromPool')
                        ->label('Remove from pool')
                        ->icon('heroicon-o-arrow-left-circle')
                        ->color('warning')
                        ->authorize('update')
                        ->requiresConfirmation()
                        ->modalHeading(fn (?Collection $records) => 'Take ' . ($records?->count() ?? 0) . ' IP(s) out of their pool?')
                        ->modalDescription('Free IPs only. They stay in IP Storage without a pool.')
                        ->action(function (Collection $records) {
                            $count = (new IpStorageService)->removeFromPool($records);
                            Notification::make()->title($count . ' IP(s) taken out of their pool')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('generateMacs')
                        ->label('Generate MACs')
                        ->icon('heroicon-o-finger-print')
                        ->authorize('update')
                        ->action(function (Collection $records) {
                            $filled = MacService::enabled() ? MacService::fillMissing(IpAddress::whereIn('id', $records->modelKeys())) : 0;
                            Notification::make()
                                ->title($filled . ' MAC(s) generated')
                                ->body(MacService::enabled() ? 'IPs that already had a MAC were not changed.' : 'Automatic MACs are switched off in Settings.')
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('reserve')
                        ->label('Reserve')
                        ->icon('heroicon-o-lock-closed')
                        ->authorize('update')
                        ->action(function (Collection $records) {
                            $records->filter(fn (IpAddress $ip) => $ip->assigned_server_id === null)->each->update(['reserved' => true]);
                            Notification::make()->title('Reserved')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('unreserve')
                        ->label('Remove reservation')
                        ->icon('heroicon-o-lock-open')
                        ->authorize('update')
                        ->action(function (Collection $records) {
                            $records->each->update(['reserved' => false]);
                            Notification::make()->title('Reservation removed')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deleteFree')
                        ->label('Delete (free & used)')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->authorize('delete')
                        ->requiresConfirmation()
                        ->modalHeading(fn (?Collection $records) => 'Delete ' . ($records?->count() ?? 0) . ' IP(s)?')
                        ->modalDescription('Removes the selected IPs from storage. IPs in use by a VM are detached from the VM first.')
                        ->action(function (Collection $records) {
                            $service = new IpStorageService;
                            $used = 0;

                            foreach ($records as $ip) {
                                if ($ip->assigned_server_id !== null) {
                                    $used++;
                                    $service->detachFromServer($ip);
                                }
                                $ip->delete();
                            }

                            Notification::make()
                                ->title($records->count() . ' IP(s) deleted')
                                ->body($used > 0 ? $used . ' in use were detached from their VM.' : null)
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    /** Search box: IP, MAC (stored or found on the VM), series, note, pool name and the name of the VM that uses it. */
    protected static function searchQuery(Builder $query, string $search): Builder
    {
        $like = '%' . $search . '%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('address', 'like', $like)
                ->orWhere('mac', 'like', $like)
                ->orWhere('detected_mac', 'like', $like)
                ->orWhere('detected_vm', 'like', $like)
                ->orWhere('series', 'like', $like)
                ->orWhere('note', 'like', $like)
                ->orWhereHas('pool', fn (Builder $p) => $p->where('name', 'like', $like))
                ->orWhereHas('server', fn (Builder $s) => $s->where('hostname', 'like', $like));
        });
    }

    public static function statusOf(IpAddress $ip): string
    {
        return $ip->assigned_server_id ? 'Used' : ($ip->reserved ? 'Reserved' : 'Free');
    }

    /** Scan one stored IP again (the Scan button in the open IP cell) and tell what changed. */
    public static function scanRecord(IpAddress $record): void
    {
        @set_time_limit(0);
        $before = static::statusOf($record);

        try {
            $result = (new ClusterIpScanService)->refresh([$record]);
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title('Scan failed')->body($e->getMessage())->danger()->send();

            return;
        }

        $record->refresh();
        $after = static::statusOf($record);

        Notification::make()
            ->title($record->address . ': ' . ($before === $after ? $after . ' — no change' : $before . ' → ' . $after))
            ->body(
                ($result['found'] > 0 && $record->detected_vm ? 'Found on ' . $record->detected_vm . ' (VMID ' . $record->detected_vmid . '). ' : 'Not seen on any VM. ')
                . ClusterIpScanService::describeRefresh($result)
            )
            ->color($result['errors'] !== [] ? 'warning' : 'success')
            ->send();
    }

    /** @param  array{moved: int, skipped: array<int, string>}  $result */
    public static function reportMove(array $result): void
    {
        $skipped = $result['skipped'];

        Notification::make()
            ->title($result['moved'] . ' IP(s) moved to the pool')
            ->body($skipped === [] ? null : count($skipped) . ' skipped: ' . implode(', ', array_slice($skipped, 0, 4)) . (count($skipped) > 4 ? '…' : ''))
            ->color($result['moved'] > 0 ? 'success' : 'warning')
            ->send();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['pool.cluster', 'server', 'detectedCluster']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIpStorage::route('/'),
        ];
    }
}
