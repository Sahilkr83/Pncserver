<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpPoolResource\Pages\CreateIpPool;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpPoolResource\Pages\EditIpPool;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpPoolResource\Pages\ListIpPools;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpPoolResource\RelationManagers\AddressesRelationManager;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpPool;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;

class IpPoolResource extends Resource
{
    protected static ?string $model = IpPool::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static string|\UnitEnum|null $navigationGroup = 'VirtPanel';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'IP Pools';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pool')
                    ->columns(2)
                    ->schema([
                        Select::make('cluster_id')
                            ->relationship('cluster', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live(),
                        TextInput::make('name')
                            ->required()
                            ->maxLength(120)
                            ->placeholder('Public IPv4 /24'),
                        Select::make('node_id')
                            ->label('Restrict to node')
                            ->options(fn (Get $get) => $get('cluster_id')
                                ? Node::where('cluster_id', $get('cluster_id'))->orderBy('name')->pluck('name', 'id')
                                : [])
                            ->searchable()
                            ->nullable()
                            ->helperText('Restrict this pool to one node — required for OVH auto-purchase. Empty = every node of the cluster allocates from it.'),
                        TextInput::make('bridge')
                            ->default('vmbr0')
                            ->required()
                            ->maxLength(60)
                            ->helperText('Proxmox bridge the VMs attach to'),
                        TextInput::make('vlan')
                            ->label('VLAN tag')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(4094)
                            ->placeholder('None'),
                        TextInput::make('mtu')
                            ->label('MTU')
                            ->numeric()
                            ->minValue(576)
                            ->maxValue(9000)
                            ->placeholder('1500'),
                        TextInput::make('gateway')
                            ->rules(['nullable', 'ip'])
                            ->placeholder('203.0.113.1'),
                        TextInput::make('netmask')
                            ->maxLength(60)
                            ->placeholder('24')
                            ->helperText('Prefix ("24") or dotted IPv4 mask ("255.255.255.0"); IPv6 pools use a prefix like "64"'),
                        TextInput::make('dns')
                            ->label('DNS servers')
                            ->maxLength(255)
                            ->placeholder('1.1.1.1 9.9.9.9')
                            ->helperText('Comma or space separated'),
                        Toggle::make('firewall')
                            ->label('Anti-spoof firewall')
                            ->default(true)
                            ->helperText('Pin each VM\'s ipfilter ipset to its assigned addresses'),
                        Toggle::make('enabled')
                            ->label('Enabled')
                            ->default(true)
                            ->helperText('Disabled pools are skipped by automatic IP allocation'),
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
                TextColumn::make('bridge')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('vlan')
                    ->label('VLAN')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('gateway')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('addresses_count')
                    ->label('Addresses')
                    ->sortable(),
                TextColumn::make('free_addresses_count')
                    ->label('Free')
                    ->color(fn ($state) => $state > 0 ? 'success' : 'danger')
                    ->sortable(),
                IconColumn::make('firewall')
                    ->label('Anti-spoof')
                    ->boolean(),
                IconColumn::make('enabled')
                    ->boolean(),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'addresses',
                'addresses as free_addresses_count' => fn (Builder $query) => $query->whereNull('assigned_server_id')->where('reserved', false),
            ]))
            ->filters([
                SelectFilter::make('cluster')
                    ->relationship('cluster', 'name')
                    ->searchable()
                    ->preload(),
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

    public static function getRelations(): array
    {
        return [
            AddressesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIpPools::route('/'),
            'create' => CreateIpPool::route('/create'),
            'edit' => EditIpPool::route('/{record}/edit'),
        ];
    }
}
