<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ClusterResource\Pages\CreateCluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ClusterResource\Pages\EditCluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ClusterResource\Pages\ListClusters;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;

class ClusterResource extends Resource
{
    protected static ?string $model = Cluster::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-server-stack';

    protected static string|\UnitEnum|null $navigationGroup = 'Proxmox VE';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Connection')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(60)
                            ->placeholder('EU Cluster'),
                        TextInput::make('host')
                            ->label('Host')
                            ->required()
                            ->maxLength(255)
                            ->rules(['regex:/^[a-zA-Z0-9.\\-:]+$/'])
                            ->helperText('Hostname or IP only — no https:// prefix, no path'),
                        TextInput::make('port')
                            ->numeric()
                            ->default(8006)
                            ->required()
                            ->minValue(1)
                            ->maxValue(65535),
                        Toggle::make('verify_ssl')
                            ->label('Verify SSL')
                            ->default(true)
                            ->helperText('Disable only for self-signed certificates'),
                        TextInput::make('token_id')
                            ->label('API Token ID')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('root@pam!paymenter')
                            ->helperText('Full token identifier: user@realm!tokenid'),
                        TextInput::make('token_secret')
                            ->label('API Token Secret')
                            ->password()
                            ->revealable()
                            ->required()
                            ->maxLength(255)
                            ->helperText('Stored encrypted — only ever sent in the Authorization header'),
                        Toggle::make('console_enabled')
                            ->label('Console enabled')
                            ->default(true)
                            ->helperText('Allow noVNC console sessions on this cluster'),
                        Toggle::make('active')
                            ->label('Active')
                            ->default(true)
                            ->helperText('Inactive clusters are skipped by provisioning and connection tests'),
                    ]),
                Section::make('Placement & capacity')
                    ->columns(2)
                    ->schema([
                        Select::make('node_strategy')
                            ->options([
                                'balance' => 'Balance — spread VMs evenly',
                                'fill-first' => 'Fill first — pack the busiest node',
                                'most-free' => 'Most free — node with most free memory',
                                'random' => 'Random',
                            ])
                            ->default('balance')
                            ->required(),
                        TextInput::make('max_vms_per_node')
                            ->label('Max VMs per node')
                            ->numeric()
                            ->minValue(1)
                            ->placeholder('Unlimited'),
                        Toggle::make('allow_overcommit')
                            ->label('Allow overcommit')
                            ->live()
                            ->default(false)
                            ->helperText('Multiply node CPU/memory capacity by the ratios below when placing VMs'),
                        Grid::make(2)
                            ->columnSpanFull()
                            ->visible(fn (Get $get) => $get('allow_overcommit'))
                            ->schema([
                                TextInput::make('cpu_overcommit_ratio')
                                    ->label('CPU overcommit ratio')
                                    ->numeric()
                                    ->default(1)
                                    ->minValue(0.1)
                                    ->maxValue(64)
                                    ->step(0.1)
                                    ->required(fn (Get $get) => (bool) $get('allow_overcommit')),
                                TextInput::make('mem_overcommit_ratio')
                                    ->label('Memory overcommit ratio')
                                    ->numeric()
                                    ->default(1)
                                    ->minValue(0.1)
                                    ->maxValue(64)
                                    ->step(0.1)
                                    ->required(fn (Get $get) => (bool) $get('allow_overcommit')),
                            ]),
                        TextInput::make('default_storage')
                            ->label('Default disk storage')
                            ->maxLength(255)
                            ->placeholder('local-lvm')
                            ->helperText('Must support disk images; first matching storage is used when empty'),
                        TextInput::make('backup_storage')
                            ->label('Backup storage')
                            ->maxLength(255)
                            ->placeholder('local')
                            ->helperText('vzdump target; falls back to the first backup-capable storage'),
                    ]),
                Section::make('Client area features')
                    ->description('Master switches for what customers of this cluster see in the client area. Unchecked features hide the matching tab and block the action.')
                    ->columnSpanFull()
                    ->schema([
                        Grid::make(3)
                            ->schema(
                                collect(Cluster::FEATURES)
                                    ->map(fn (string $label, string $key) => Checkbox::make('features.' . $key)
                                        ->label($label)
                                        ->default(!in_array($key, Cluster::FEATURES_DEFAULT_OFF, true)))
                                    ->values()
                                    ->all()
                            ),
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
                TextColumn::make('host')
                    ->formatStateUsing(fn (Cluster $record) => $record->host . ':' . ($record->port ?? 8006))
                    ->searchable(),
                TextColumn::make('node_strategy')
                    ->badge()
                    ->color('gray')
                    ->label('Strategy'),
                TextColumn::make('nodes_count')
                    ->counts('nodes')
                    ->label('Nodes')
                    ->sortable(),
                TextColumn::make('servers_count')
                    ->counts('servers')
                    ->label('VMs')
                    ->sortable(),
                IconColumn::make('console_enabled')
                    ->label('Console')
                    ->boolean(),
                IconColumn::make('active')
                    ->boolean(),
                TextColumn::make('updated_at')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('name'))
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
            'index' => ListClusters::route('/'),
            'create' => CreateCluster::route('/create'),
            'edit' => EditCluster::route('/{record}/edit'),
        ];
    }
}
