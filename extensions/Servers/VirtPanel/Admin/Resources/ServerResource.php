<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources;

use App\Admin\Resources\ServiceResource;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Concerns\InteractsWithProxmox;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource\Pages\ListServers;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource\Pages\ViewServer;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource\RelationManagers\SharesRelationManager;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource\RelationManagers\TasksRelationManager;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Services\OrphanService;
use Paymenter\Extensions\Servers\VirtPanel\Services\ProvisioningService;
use Paymenter\Extensions\Servers\VirtPanel\Services\VmService;
use Paymenter\Extensions\Servers\VirtPanel\VirtPanel;

class ServerResource extends Resource
{
    use InteractsWithProxmox;

    protected static ?string $model = Server::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-computer-desktop';

    protected static string|\UnitEnum|null $navigationGroup = 'VirtPanel';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Managed Servers';

    /** Orphan VMs waiting for an owner. */
    public static function getNavigationBadge(): ?string
    {
        try {
            $count = Server::query()->where(function (Builder $q) {
                $q->where(function (Builder $inner) {
                    $inner->whereNull('service_id')->where('status', '!=', 'admin');
                })->orWhere('status', 'orphan');
            })->count();

            return $count > 0 ? (string) $count : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Orphan VMs without an owner';
    }

    protected static ?string $modelLabel = 'Managed Server';

    protected static ?string $pluralModelLabel = 'Managed Servers';

    /**
     * Explicit slug: the default would be derived from the model name
     * ("servers") and collide with Paymenter's own ServerResource, which
     * silently made this whole resource unreachable (404 on list/detail).
     * Matches the admin console route prefix.
     */
    protected static ?string $slug = 'virtpanel-servers';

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
                                'admin' => 'info',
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
                Section::make('Traffic & protection')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('traffic_used')
                            ->label('Traffic this cycle')
                            ->state(function (Server $record) {
                                $traffic = new \Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService;
                                $limit = $traffic->limitGb($record, $record->effectiveSettings());

                                return \Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService::human($traffic->used($record))
                                    . ' / ' . ($limit > 0 ? $limit . ' GB' : 'unlimited');
                            }),
                        TextEntry::make('traffic_state')
                            ->label('Traffic state')
                            ->badge()
                            ->color(fn (?string $state) => match ($state) {
                                'throttled' => 'warning',
                                'suspended', 'review' => 'danger',
                                default => 'success',
                            })
                            ->formatStateUsing(fn (?string $state) => $state === 'review' ? 'Admin review' : ucfirst($state ?: 'ok')),
                        TextEntry::make('ddos_state')
                            ->label('DDoS protection')
                            ->badge()
                            ->state(fn (Server $record) => $record->ddos_state ?: ($record->ddos_whitelisted ? 'excluded' : 'normal'))
                            ->color(fn (string $state) => match ($state) {
                                'mitigating' => 'danger',
                                'review' => 'danger',
                                'excluded' => 'gray',
                                default => 'success',
                            })
                            ->formatStateUsing(fn (string $state) => match ($state) {
                                'mitigating' => 'Paused',
                                'review' => 'Needs review',
                                'excluded' => 'Excluded',
                                default => 'Normal',
                            }),
                        TextEntry::make('ddos_until')
                            ->label('Back online')
                            ->since()
                            ->placeholder('—'),
                        TextEntry::make('ddos_strikes')
                            ->label('Recent attacks')
                            ->placeholder('0'),
                        TextEntry::make('last_polled_at')
                            ->label('Last measured')
                            ->since()
                            ->placeholder('never'),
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

                                $usedDisk = (int) ($status['disk'] ?? 0);
                                $totalDisk = (int) $status['maxdisk'];

                                // PVE reports disk = 0 for QEMU: read the real usage from the guest agent.
                                if (($status['status'] ?? '') === 'running') {
                                    $guest = (new \Paymenter\Extensions\Servers\VirtPanel\Services\VmService($record))->diskUsage();
                                    if ($guest['known']) {
                                        $usedDisk = $guest['used'];
                                        $totalDisk = $guest['total'];
                                    }
                                }

                                if ($usedDisk <= 0) {
                                    return self::usageBar(0.0, '— / ' . self::humanBytes($totalDisk));
                                }

                                return self::usageBar(
                                    $usedDisk / max(1, $totalDisk) * 100,
                                    self::humanBytes($usedDisk) . ' / ' . self::humanBytes($totalDisk)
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

    /**
     * "Transfer ownership": works for every VM.
     *  - orphan / admin VM (no service yet): pick customer + product, a service is created.
     *  - VM that already has a service: pick the new customer, the service moves to that account.
     */
    public static function transferAction(string $name = 'transfer'): Action
    {
        return Action::make($name)
            ->label('Transfer ownership')
            ->icon('heroicon-o-arrow-right-end-on-rectangle')
            ->color('primary')
            ->authorize('update')
            ->modalHeading(fn (Server $record) => $record->service_id ? 'Transfer VM to another account' : 'Transfer orphan ownership')
            ->modalDescription(fn (Server $record) => $record->service_id
                ? 'Currently owned by ' . ($record->service?->user ? self::userLabel($record->service->user) : 'unknown') . '. Billing and client-area access move to the new account. Invoices already issued stay with the old account.'
                : 'This VM has no customer yet. Choose who gets it and which product it is billed as.')
            ->modalSubmitActionLabel('Transfer')
            ->schema(fn (Server $record) => array_values(array_filter([
                // Searches by whatever name/email columns this Paymenter version has
                // (a plain orderBy('name') crashed the modal where `name` is not a real column).
                Select::make('user_id')
                    ->label($record->service_id ? 'New owner (search name or email)' : 'Customer (search name or email)')
                    ->searchable()
                    ->getSearchResultsUsing(function (string $search): array {
                        $cols = array_values(array_filter(
                            ['name', 'first_name', 'last_name', 'email'],
                            fn ($c) => \Illuminate\Support\Facades\Schema::hasColumn((new User)->getTable(), $c)
                        ));

                        return User::query()
                            ->where(function ($q) use ($cols, $search) {
                                foreach ($cols as $c) {
                                    $q->orWhere($c, 'like', '%' . $search . '%');
                                }
                            })
                            ->limit(50)
                            ->get()
                            ->mapWithKeys(fn ($u) => [$u->id => self::userLabel($u)])
                            ->all();
                    })
                    ->getOptionLabelUsing(fn ($value) => ($u = User::find($value)) ? self::userLabel($u) : (string) $value)
                    ->placeholder('Type a name or email to search')
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::syncBilling($get, $set, false))
                    ->required(),
                $record->service_id ? null : Select::make('product_id')
                    ->label('Product')
                    ->options(fn () => Product::orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set) {
                        // A plan belongs to one product: start over when the product changes.
                        $set('plan_id', null);
                        $set('price', null);
                    })
                    ->required(),
                $record->service_id ? null : Select::make('plan_id')
                    ->label('Billing plan')
                    ->helperText('Required: a service without a plan crashes the service pages of Paymenter. Pick the plan this VM is billed on (its prices per currency are shown).')
                    ->options(fn (Get $get): array => self::planOptions($get('product_id')))
                    ->required(fn (Get $get): bool => count(self::planOptions($get('product_id'))) > 0)
                    ->placeholder('Choose the product first')
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::syncBilling($get, $set, true)),
                $record->service_id ? null : Select::make('currency_code')
                    ->label('Billing currency')
                    ->helperText('The customer is billed in this currency. With a plan selected, only the currencies that plan has a price for are offered.')
                    ->options(fn (Get $get): array => self::currencyOptions($get('plan_id')))
                    ->default(fn () => (string) config('settings.currency', 'USD'))
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::syncBilling($get, $set, true))
                    ->required(),
                $record->service_id ? null : DatePicker::make('expires_at')
                    ->label('Expiry date (optional)')
                    ->helperText('Shown to the customer and used for renewals.'),
                $record->service_id ? null : TextInput::make('price')
                    ->label('Price (optional)')
                    ->numeric()
                    ->minValue(0)
                    ->suffix(fn (Get $get) => $get('currency_code') ?: null)
                    ->helperText('Renewal price in the billing currency. Filled in from the plan — change it for a special price. Empty = the plan price.'),
            ])))
            ->action(function (Server $record, array $data) {
                $user = User::find($data['user_id'] ?? null);

                if (!$user) {
                    Notification::make()->title('Customer not found')->danger()->send();

                    return;
                }

                try {
                    if ($record->service_id) {
                        (new OrphanService)->reassign($record, $user);
                    } else {
                        $product = Product::find($data['product_id'] ?? null);
                        if (!$product) {
                            Notification::make()->title('Product not found')->danger()->send();

                            return;
                        }
                        (new OrphanService)->transfer($record, $user, $product, null, [
                            'plan_id' => $data['plan_id'] ?? null,
                            'currency_code' => $data['currency_code'] ?? null,
                            'expires_at' => $data['expires_at'] ?? null,
                            'price' => $data['price'] ?? null,
                        ]);
                    }
                } catch (\Throwable $e) {
                    Notification::make()->title('Transfer failed')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title('Ownership transferred')
                    ->body($record->hostname . ' is now assigned to ' . self::userLabel($user))
                    ->success()
                    ->send();
            });
    }

    /** Billing plans of a product as [id => "Monthly — USD 5.00 / EUR 4.60"]. */
    protected static function planOptions($productId): array
    {
        if (!$productId) {
            return [];
        }

        try {
            $product = Product::find($productId);
            $plans = $product ? ($product->plans ?? collect()) : collect();

            return $plans->mapWithKeys(function ($p) {
                $label = $p->name ?: ucfirst((string) $p->type);

                try {
                    $prices = collect($p->prices ?? [])
                        ->map(fn ($row) => strtoupper((string) $row->currency_code) . ' ' . number_format((float) $row->price, 2))
                        ->implode(' / ');
                } catch (\Throwable) {
                    $prices = '';
                }

                return [$p->id => $prices !== '' ? $label . ' — ' . $prices : $label];
            })->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Currencies offered for the billing: the ones the chosen plan has a price in,
     * otherwise every currency configured in Paymenter (shop default as last resort).
     *
     * @return array<string, string> code => code
     */
    protected static function currencyOptions($planId = null): array
    {
        $codes = [];

        if ($planId) {
            try {
                $codes = \App\Models\Plan::with('prices')->find($planId)?->prices?->pluck('currency_code')->filter()->map(fn ($c) => strtoupper((string) $c))->unique()->values()->all() ?? [];
            } catch (\Throwable) {
                $codes = [];
            }
        }

        if ($codes === []) {
            try {
                $codes = \App\Models\Currency::query()->pluck('code')->map(fn ($c) => strtoupper((string) $c))->unique()->values()->all();
            } catch (\Throwable) {
                $codes = [];
            }
        }

        if ($codes === []) {
            $codes = [strtoupper((string) config('settings.currency', 'USD'))];
        }

        sort($codes);

        return array_combine($codes, $codes);
    }

    /**
     * Keep currency and price consistent while the admin fills the transfer form:
     * pick a valid currency (customer's own, else the shop default, else the first one the plan
     * offers) and, when asked, load the plan's price in that currency.
     */
    protected static function syncBilling(Get $get, Set $set, bool $reprice): void
    {
        $options = self::currencyOptions($get('plan_id'));
        $current = strtoupper((string) $get('currency_code'));

        if (!isset($options[$current])) {
            $userId = $get('user_id');
            $own = $userId ? strtoupper((string) (User::find($userId)?->currency_code ?? '')) : '';
            $default = strtoupper((string) config('settings.currency', 'USD'));

            $current = isset($options[$own]) ? $own : (isset($options[$default]) ? $default : (string) array_key_first($options));
            $set('currency_code', $current);
            $reprice = true;
        }

        if ($reprice && $get('plan_id')) {
            $price = (new OrphanService)->planPrice((int) $get('plan_id'), $current);
            $set('price', $price !== null ? $price : null);
        }
    }

    /** Live Proxmox state of a server ('running', 'stopped' ... or 'unknown'), for the server box. */
    public static function liveStatusOf(Server $server): string
    {
        return $server->cluster ? (self::liveVms($server->cluster)[$server->vmid]['status'] ?? 'unknown') : 'unknown';
    }

    /** "Name (email)" for a user, whatever name columns exist. */
    protected static function userLabel(User $u): string
    {
        $name = trim((string) ($u->name ?? ''));
        if ($name === '') {
            $name = trim(((string) ($u->first_name ?? '')) . ' ' . ((string) ($u->last_name ?? '')));
        }

        return trim(($name !== '' ? $name . ' ' : '') . '(' . ($u->email ?? ('#' . $u->id)) . ')');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // One compact box per server: hostname, VMID and status; the arrow opens the rest and the buttons (see server-cell).
                ViewColumn::make('hostname')
                    ->label('Server')
                    ->view('virtpanel::admin.server-cell')
                    ->extraHeaderAttributes(['style' => 'width:100%'])
                    ->extraCellAttributes(['style' => 'width:100%'])
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(function (Builder $q) use ($search) {
                        $q->where('hostname', 'like', '%' . $search . '%')
                            ->orWhere('vmid', 'like', '%' . $search . '%')
                            ->orWhere('node', 'like', '%' . $search . '%');
                    }))
                    ->sortable(),
                // Everything below is in the Columns menu (and in the open server box); switch on what you want to see.
                TextColumn::make('service.id')
                    ->label('Service')
                    ->formatStateUsing(fn ($state) => $state ? '#' . $state : 'Orphan')
                    ->description(fn (Server $record) => $record->service?->user?->name)
                    ->placeholder('Orphan')
                    ->url(fn (Server $record) => $record->service_id ? ServiceResource::getUrl('edit', ['record' => $record->service_id]) : null)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('vmid')
                    ->label('VMID')
                    ->badge()
                    ->color('gray')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('node')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('cluster.name')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'active' => 'success',
                        'suspended' => 'warning',
                        'orphan' => 'danger',
                        'admin' => 'info',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ips')
                    ->label('IPs')
                    ->formatStateUsing(fn (Server $record) => collect($record->ips ?? [])->pluck('address')->join(', '))
                    ->limit(40)
                    ->tooltip(fn (Server $record) => collect($record->ips ?? [])->pluck('address')->join(', '))
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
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
                        'admin' => 'Admin',
                        'orphan' => 'Orphan',
                    ]),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('id', 'desc'))
            // No whole-row link: it wrapped the box in an <a> and the arrow opened the View page instead of the details.
            ->recordUrl(null)
            // The row buttons (View, Console, Transfer, Detect IPs, Remove) are inside the open server box: see server-cell + ListServers.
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
                    BulkAction::make('detectIps')
                        ->label('Detect IPs')
                        ->icon('heroicon-o-magnifying-glass-circle')
                        ->color('gray')
                        ->authorize('update')
                        ->requiresConfirmation()
                        ->modalHeading('Detect the IPs of the selected orphan VMs')
                        ->modalDescription('Reads the IPs from the VM config / guest agent and lists them in IP Storage. Nothing is changed on Proxmox. Servers that belong to a customer are skipped.')
                        ->action(function (Collection $records) {
                            $vms = 0;
                            $ips = 0;
                            $failed = 0;

                            foreach ($records as $server) {
                                if ($server->service_id !== null || $server->isAdmin() || !$server->isOrphan()) {
                                    continue;
                                }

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
                                ->title($ips . ' IP(s) from ' . $vms . ' VM(s) are in IP Storage')
                                ->body($failed > 0 ? $failed . ' VM(s) could not be read.' : null)
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('removeOrphans')
                        ->label('Remove from panel only')
                        ->icon('heroicon-o-x-circle')
                        ->color('warning')
                        ->authorize('delete')
                        ->requiresConfirmation()
                        ->modalHeading('Remove selected orphan VMs from the panel')
                        ->modalDescription('Only orphan VMs are removed, and only from this panel. The VMs keep running on Proxmox — nothing is stopped or deleted. Servers that belong to a customer are skipped.')
                        ->modalSubmitActionLabel('Remove from panel')
                        ->action(function (Collection $records) {
                            $removed = 0;
                            $skipped = 0;

                            foreach ($records as $server) {
                                if ($server->service_id !== null || $server->isAdmin() || !$server->isOrphan()) {
                                    $skipped++;

                                    continue;
                                }

                                try {
                                    (new OrphanService)->forget($server);
                                    $removed++;
                                } catch (\Throwable $e) {
                                    report($e);
                                    $skipped++;
                                }
                            }

                            Notification::make()
                                ->title($removed . ' orphan VM(s) removed from the panel')
                                ->body($skipped > 0 ? $skipped . ' skipped (not an orphan or failed). The VMs were not touched on Proxmox.' : 'The VMs were not touched on Proxmox.')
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
                                    if ($server->service) {
                                        $extension = new VirtPanel;
                                        $extension->terminateServer($server->service, $server->service->product->settings->pluck('value', 'key')->all(), []);
                                    } else {
                                        (new ProvisioningService)->destroy($server);
                                    }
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

    /** Read an orphan VM's IPs into IP Storage. Reads only — nothing is changed on Proxmox. */
    public static function detectIpsAction(string $name = 'detectIps'): Action
    {
        return Action::make($name)
            ->label('Detect IPs')
            ->icon('heroicon-o-magnifying-glass-circle')
            ->color('gray')
            ->authorize('update')
            ->visible(fn (Server $record) => $record->service_id === null && !$record->isAdmin() && $record->isOrphan())
            ->action(function (Server $record) {
                try {
                    $result = (new OrphanService)->detectIps($record);
                } catch (\Throwable $e) {
                    Notification::make()->title('Could not read the VM')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title('IP detection finished')
                    ->body(OrphanService::describe($result))
                    ->success()
                    ->send();
            });
    }

    /**
     * Remove an orphan VM from the panel WITHOUT touching it on Proxmox.
     * (Terminate is the action that destroys the VM; this one never does.)
     */
    public static function removeOrphanAction(string $name = 'removeOrphan'): Action
    {
        return Action::make($name)
            ->label('Remove from panel')
            ->icon('heroicon-o-x-circle')
            ->color('warning')
            ->authorize('delete')
            ->visible(fn (Server $record) => $record->service_id === null && !$record->isAdmin() && $record->isOrphan())
            ->requiresConfirmation()
            ->modalHeading(fn (Server $record) => 'Remove ' . $record->hostname . ' from the panel?')
            ->modalDescription('Only the panel entry is removed. The VM is NOT stopped or deleted on Proxmox — it keeps running with its disks and backups. It will not be listed again by "Discover orphans" unless you choose to re-import removed VMs there.')
            ->modalSubmitActionLabel('Remove from panel')
            ->action(function (Server $record, Action $action) {
                try {
                    (new OrphanService)->forget($record);
                } catch (\Throwable $e) {
                    Notification::make()->title('Could not remove the VM')->body($e->getMessage())->danger()->send();

                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('Removed from the panel')
                    ->body('The VM was not touched on Proxmox.')
                    ->success()
                    ->send();
            });
    }

    public static function getRelations(): array
    {
        return [
            TasksRelationManager::class,
            SharesRelationManager::class,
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
