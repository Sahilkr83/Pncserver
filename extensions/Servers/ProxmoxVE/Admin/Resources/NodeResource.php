<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Concerns\InteractsWithProxmox;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\NodeResource\Pages\EditNode;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\NodeResource\Pages\ListNodes;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Node;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\OvhAccount;

class NodeResource extends Resource
{
    use InteractsWithProxmox;

    protected static ?string $model = Node::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected static string|\UnitEnum|null $navigationGroup = 'Proxmox VE';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Settings')
                    ->schema([
                        Toggle::make('enabled')
                            ->label('Enabled for provisioning')
                            ->helperText('Disabled nodes are skipped when new VMs are placed'),
                        Textarea::make('storage')
                            ->label('Storage inventory (JSON)')
                            ->rows(14)
                            ->columnSpanFull()
                            ->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $state)
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? (json_decode((string) $state, true) ?? []) : [])
                            ->rules(['nullable', 'json'])
                            ->helperText('List of {"storage", "content", "shared", "maxdisk", "disk"} — refreshed by every node sync; edit only to correct drift.'),
                    ]),
                Section::make('OVH provider')
                    ->description('Bind this node to an OVH dedicated server. Provisioning then allocates IPv4 only from pools bound to this node and auto-generates OVH vMACs (and enables rDNS) for the assigned addresses.')
                    ->collapsible()
                    ->collapsed(fn (?Node $record) => !$record?->hasOvh())
                    ->columns(2)
                    ->schema([
                        Select::make('ovh_account_id')
                            ->label('OVH account')
                            ->options(fn () => OvhAccount::where('active', true)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->nullable()
                            ->helperText('API credentials used for vMAC / rDNS / failover-IP purchases'),
                        TextInput::make('ovh_service_name')
                            ->label('OVH service name')
                            ->maxLength(255)
                            ->placeholder('ns123456.ip-51-89-12.eu')
                            ->helperText('Exact OVH dedicated server name (OVH manager → server list). Leave both fields empty on non-OVH nodes.'),
                    ]),
                Section::make('Inventory (read-only)')
                    ->columns(3)
                    ->schema([
                        TextInput::make('name')->disabled(),
                        TextInput::make('cluster.name')->label('Cluster')->disabled(),
                        TextInput::make('status')->disabled(),
                        TextInput::make('maxcpu')->label('CPU cores')->disabled(),
                        TextInput::make('maxmem')
                            ->label('Memory')
                            ->formatStateUsing(fn ($state) => self::humanBytes((int) $state))
                            ->disabled(),
                        TextInput::make('maxdisk')
                            ->label('Disk')
                            ->formatStateUsing(fn ($state) => self::humanBytes((int) $state))
                            ->disabled(),
                        TextInput::make('vm_count')->label('VMs')->disabled(),
                        DateTimePicker::make('last_synced_at')->label('Last synced')->disabled(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('cluster.name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Live status')
                    ->badge()
                    ->state(function (Node $record) {
                        $live = self::liveNodes($record->cluster)[$record->name] ?? null;

                        return $live['status'] ?? $record->status ?? 'unknown';
                    })
                    ->color(fn (string $state) => match ($state) {
                        'online' => 'success',
                        'offline' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                TextColumn::make('cpu')
                    ->label('CPU')
                    ->state(function (Node $record) {
                        $live = self::liveNodes($record->cluster)[$record->name] ?? null;

                        if ($live === null || !isset($live['cpu'])) {
                            return $record->maxcpu . ' cores';
                        }

                        $maxCpu = (int) ($live['maxcpu'] ?? $record->maxcpu);

                        return self::usageBar(
                            (float) $live['cpu'] * 100,
                            round((float) $live['cpu'] * max(1, $maxCpu), 1) . ' / ' . $maxCpu . ' cores'
                        );
                    })
                    ->html(),
                TextColumn::make('memory')
                    ->label('Memory')
                    ->state(function (Node $record) {
                        $live = self::liveNodes($record->cluster)[$record->name] ?? null;

                        if ($live === null || empty($live['maxmem'])) {
                            return self::humanBytes((int) $record->maxmem);
                        }

                        return self::usageBar(
                            (int) ($live['mem'] ?? 0) / max(1, (int) $live['maxmem']) * 100,
                            self::humanBytes((int) ($live['mem'] ?? 0)) . ' / ' . self::humanBytes((int) $live['maxmem'])
                        );
                    })
                    ->html(),
                TextColumn::make('disk')
                    ->label('Storage')
                    ->state(function (Node $record) {
                        $storages = collect($record->storage ?? []);
                        $max = (int) $storages->sum('maxdisk');
                        $used = (int) $storages->sum('disk');

                        if ($max <= 0) {
                            return self::usageBar(null);
                        }

                        return self::usageBar($used / $max * 100, self::humanBytes($used) . ' / ' . self::humanBytes($max));
                    })
                    ->html(),
                TextColumn::make('vm_count')
                    ->label('VMs')
                    ->formatStateUsing(fn (Node $record) => $record->vm_count . ($record->cluster?->max_vms_per_node ? ' / ' . $record->cluster->max_vms_per_node : ''))
                    ->sortable(),
                TextColumn::make('ovh')
                    ->label('OVH')
                    ->badge()
                    ->state(fn (Node $record) => $record->hasOvh() ? 'OVH' : null)
                    ->color('info')
                    ->placeholder('—'),
                ToggleColumn::make('enabled')
                    ->label('Enabled'),
                TextColumn::make('last_synced_at')
                    ->label('Synced')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('cluster')
                    ->relationship('cluster', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->options([
                        'online' => 'Online',
                        'offline' => 'Offline',
                        'unknown' => 'Unknown',
                    ]),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('cluster_id')->orderBy('name'))
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNodes::route('/'),
            'edit' => EditNode::route('/{record}/edit'),
        ];
    }
}
