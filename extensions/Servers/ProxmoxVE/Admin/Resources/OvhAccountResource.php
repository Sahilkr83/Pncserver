<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\OvhAccountResource\Pages\CreateOvhAccount;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\OvhAccountResource\Pages\EditOvhAccount;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\OvhAccountResource\Pages\ListOvhAccounts;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\OvhAccountResource\RelationManagers\PurchasesRelationManager;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\OvhAccount;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\OvhApiClient;

class OvhAccountResource extends Resource
{
    protected static ?string $model = OvhAccount::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cloud';

    protected static string|\UnitEnum|null $navigationGroup = 'Proxmox VE';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'OVH Accounts';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Account')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(60)
                            ->placeholder('OVH Main'),
                        Select::make('endpoint')
                            ->options(self::endpointOptions())
                            ->default('ovh-eu')
                            ->required()
                            ->helperText('Must match the region the API credentials were created in'),
                        TextInput::make('application_key')
                            ->label('Application key')
                            ->required()
                            ->maxLength(255),
                        Toggle::make('active')
                            ->label('Active')
                            ->default(true)
                            ->helperText('Inactive accounts are skipped by provisioning and auto-purchase'),
                        TextInput::make('application_secret')
                            ->label('Application secret')
                            ->password()
                            ->revealable()
                            ->required()
                            ->maxLength(255)
                            ->helperText('Stored encrypted — never leaves this server, only its request signature is sent'),
                        TextInput::make('consumer_key')
                            ->label('Consumer key')
                            ->password()
                            ->revealable()
                            ->required()
                            ->maxLength(255)
                            ->helperText('Stored encrypted — needs GET/POST/PUT/DELETE rights on /dedicated/server/*, /ip/* and /order/*'),
                    ]),
                Section::make('Automatic IP purchasing')
                    ->description('When a node bound to this account runs out of free failover IPs, an IP is ordered and paid for automatically. THIS SPENDS REAL MONEY on the OVH account — keep the daily cap tight and use "Check payment method" on the edit page to verify the charged payment mean.')
                    ->collapsible()
                    ->collapsed()
                    ->columns(2)
                    ->schema([
                        Toggle::make('auto_purchase_enabled')
                            ->label('Auto-purchase failover IPs')
                            ->default(false)
                            ->live()
                            ->helperText('Off by default — enable only after the account has a valid default payment mean'),
                        TextInput::make('auto_purchase_plan')
                            ->label('Order plan code')
                            ->default('ip-failover-ripe')
                            ->required()
                            ->maxLength(120)
                            ->helperText('Usually "ip-failover-ripe" (EU) or "ip-failover-arin" (CA/US)'),
                        TextInput::make('auto_purchase_daily_cap')
                            ->label('Daily purchase cap')
                            ->numeric()
                            ->default(2)
                            ->required()
                            ->minValue(1)
                            ->maxValue(100)
                            ->helperText('Hard limit of purchase attempts per day, failed ones included'),
                        DateTimePicker::make('last_purchase_at')
                            ->label('Last purchase')
                            ->disabled()
                            ->helperText('Written by the auto-purchase flow'),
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
                TextColumn::make('endpoint')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('active')
                    ->badge()
                    ->state(fn (OvhAccount $record) => $record->active ? 'active' : 'inactive')
                    ->color(fn (string $state) => $state === 'active' ? 'success' : 'gray')
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                TextColumn::make('auto_purchase')
                    ->label('Auto-purchase')
                    ->badge()
                    ->state(fn (OvhAccount $record) => $record->auto_purchase_enabled
                        ? 'Cap ' . $record->auto_purchase_daily_cap . '/day'
                        : 'Off')
                    ->color(fn (string $state) => $state === 'Off' ? 'gray' : 'warning'),
                TextColumn::make('purchases_today_count')
                    ->label('Purchases today')
                    ->sortable(),
                TextColumn::make('nodes_count')
                    ->label('Nodes')
                    ->sortable(),
                TextColumn::make('last_purchase_at')
                    ->label('Last purchase')
                    ->since()
                    ->placeholder('never')
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount([
                'nodes',
                'purchases as purchases_today_count' => fn (Builder $query) => $query->where('created_at', '>=', now()->startOfDay()),
            ]))
            ->filters([
                SelectFilter::make('endpoint')
                    ->options(self::endpointOptions()),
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

    public static function getRelations(): array
    {
        return [
            PurchasesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOvhAccounts::route('/'),
            'create' => CreateOvhAccount::route('/create'),
            'edit' => EditOvhAccount::route('/{record}/edit'),
        ];
    }

    /**
     * Endpoint alias => label, derived from the client's canonical map.
     *
     * @return array<string, string>
     */
    private static function endpointOptions(): array
    {
        $brands = [
            'ovh' => 'OVH',
            'kimsufi' => 'Kimsufi',
            'soyoustart' => 'So you Start',
        ];
        $regions = ['eu' => 'Europe', 'ca' => 'Canada', 'us' => 'US'];

        return collect(array_keys(OvhApiClient::ENDPOINTS))
            ->mapWithKeys(function (string $alias) use ($brands, $regions) {
                [$brand, $region] = explode('-', $alias, 2);

                return [$alias => ($brands[$brand] ?? $brand) . ' ' . ($regions[$region] ?? strtoupper($region))];
            })
            ->all();
    }
}
