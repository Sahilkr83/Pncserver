<?php

namespace Paymenter\Extensions\Servers\ProxTree\Admin\Pages;

use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\ProxTree\Services\AddonSettings;
use Paymenter\Extensions\Servers\ProxTree\Services\AuditLog;
use Paymenter\Extensions\Servers\ProxTree\Services\CheckoutChoices;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Throwable;

/**
 * ProxTree → Settings. Settings are kept per ProxTree server (control plane); with more than one
 * server a selector at the top switches between them. Saving needs `admin.proxtree.manage`.
 */
class ProxTreeSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|\UnitEnum|null $navigationGroup = 'ProxTree';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-settings-3-line';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?int $navigationSort = 9;

    protected static ?string $title = 'ProxTree Settings';

    protected static ?string $slug = 'proxtree-settings';

    protected string $view = 'proxtree::admin.settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * The server being edited. Kept here (not only in the form) because the server selector is
     * hidden when there is just one ProxTree server, and hidden fields are not in the form state.
     */
    #[Locked]
    public ?int $serverId = null;

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.proxtree.view');
    }

    /** @var list<string> */
    public array $pickerReport = [];

    /**
     * Explains, per product of the selected server, why the checkout node / IP picker is (not)
     * shown. Read-only; runs only when the button is pressed.
     */
    public function runPickerCheck(): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.view');

        $lines = [];
        $server = $this->serverId ? Server::where('id', $this->serverId)->where('extension', 'ProxTree')->first() : null;

        if (!$server) {
            $this->pickerReport = ['No ProxTree server selected.'];

            return;
        }

        try {
            $client = ControlPlaneClient::forServer($server);
            $poolOk = CheckoutChoices::honoursIpPool($client, (string) $server->id);
            $lines[] = 'Control plane honours the ip_pool filter: ' . ($poolOk ? 'YES (node picker pins a free IP, IP picker available)' : 'NO (node picker uses the node location / node_id; IP picker stays hidden)');

            $eligible = CheckoutChoices::eligible($client, (int) $server->id);
            $nodes = [];
            foreach ($eligible as $candidate) {
                $key = $candidate['node_id'];
                $nodes[$key] ??= ['name' => $candidate['node_name'], 'location' => $candidate['location'], 'free' => 0];
                $nodes[$key]['free']++;
            }

            $lines[] = 'Online nodes with free IPs: ' . count($nodes);
            $unique = CheckoutChoices::nodesByUniqueLocation($eligible);
            foreach ($nodes as $id => $node) {
                $lines[] = '  • ' . $node['name'] . ' · location "' . ($node['location'] !== '' ? $node['location'] : '(none)') . '" · ' . $node['free'] . ' free IPs'
                    . ($poolOk ? '' : (isset($unique[$id]) ? ' · can be chosen (alone in its location)' : ' · can be chosen, but shares its location: the control plane must honour node_id, else another node of that location is used and you get an alert'));
            }
            if ($nodes === []) {
                $lines[] = '  No node is online with a free IP (or the node list could not be read).';
            }
        } catch (Throwable $e) {
            $this->pickerReport = array_merge($lines, ['Control plane check failed: ' . $e->getMessage()]);

            return;
        }

        $products = Product::where('server_id', $server->id)->get();
        if ($products->isEmpty()) {
            $lines[] = 'No product uses this ProxTree server.';
        }
        foreach ($products as $product) {
            try {
                $settings = ExtensionHelper::settingsToArray($product->settings);
            } catch (Throwable) {
                $settings = [];
            }
            $on = fn ($key) => filter_var($settings[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
            $ipCount = max(1, (int) ($settings['ip_count'] ?? 1));

            if (!$on('allow_node_choice') && !$on('allow_ip_choice')) {
                $verdict = 'no picker: "Customer chooses the node at checkout" is OFF on this product (product → Server tab, save the product)';
            } elseif ($ipCount !== 1 && !$on('allow_node_choice')) {
                $verdict = 'no picker: IP Count is ' . $ipCount . ' and only "Customer chooses the IP" is ON (the IP picker needs IP Count 1; turn on "Customer chooses the node")';
            } elseif ($ipCount !== 1) {
                $fits = count(array_filter($nodes, fn ($node) => $node['free'] >= $ipCount));
                $verdict = $fits === 0 ? 'no picker: no node has ' . $ipCount . ' free IPs' : 'node picker is shown (' . $fits . ' nodes with at least ' . $ipCount . ' free IPs)';
            } elseif ($on('allow_ip_choice') && $poolOk) {
                $verdict = 'IP picker is shown (IP choice is ON)';
            } elseif ($on('allow_node_choice')) {
                $verdict = $nodes === [] ? 'no picker: no node is online with a free IP' : 'node picker is shown (' . count($nodes) . ' nodes)';
            } else {
                $verdict = 'no picker: only "Customer chooses the IP" is ON and the control plane has no ip_pool filter';
            }
            $lines[] = 'Product "' . $product->name . '": ' . $verdict;
        }

        $this->pickerReport = $lines;
    }

    public function canManage(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.proxtree.manage');
    }

    public function mount(): void
    {
        $this->loadServer(Server::where('extension', 'ProxTree')->orderBy('name')->value('id'));
    }

    private function loadServer(?int $serverId): void
    {
        $this->serverId = $serverId ?: null;

        $values = AddonSettings::all($serverId);
        $values['default_expiry_time'] = $values['default_expiry_time'] !== '' ? $values['default_expiry_time'] : null;

        $this->form->fill(['server_id' => $serverId] + $values);
    }

    public function form(Schema $schema): Schema
    {
        $servers = Server::where('extension', 'ProxTree')->orderBy('name')->pluck('name', 'id')->all();

        return $schema
            ->components([
                Form::make([
                    Select::make('server_id')
                        ->label('ProxTree server')
                        ->options($servers)
                        ->required()
                        ->live()
                        ->visible(count($servers) > 1)
                        ->afterStateUpdated(fn ($state) => $this->loadServer($state ? (int) $state : null))
                        ->helperText('Every setting below is kept per server.'),

                    Section::make('Expiry & price')
                        ->description('Used by Dashboard → Customers → Edit expiry & price. Time zone: ' . config('app.timezone') . '.')
                        ->columns(2)
                        ->schema([
                            TextInput::make('default_expiry_time')
                                ->label('Default expiry time (24 h, HH:MM)')
                                ->placeholder('23:59')
                                ->maxLength(5)
                                ->rules(['nullable', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'])
                                ->validationMessages(['regex' => 'Use 24-hour time like 23:59 or 09:30.'])
                                ->helperText('The time of day a NEW expiry starts at: a service that had no expiry (when you pick its first date) and a service whose expiry already passed and is extended with Quick extend. An expiry that already exists keeps its own time. Empty = no default.'),
                            TextInput::make('proxy_grace_days')
                                ->label('Keep proxy after expiry (days)')
                                ->numeric()->minValue(0)->maxValue(90)->required()
                                ->helperText('The expiry date of a service is when Paymenter suspends it. The control plane deletes the proxy (and frees the IP) only this many days later, so the proxy follows Paymenter: suspend at expiry, cancel and delete after the grace period. Set it to your Paymenter "cancel after suspension" days (2). 0 = the control plane deletes the proxy right at the expiry date.'),
                            TextInput::make('expiring_soon_days')
                                ->label('"Expires soon" warning (days)')
                                ->numeric()->minValue(1)->maxValue(90)->required()
                                ->helperText('The Dashboard marks a customer with "expires in N d" when a plan expires within this many days.'),
                        ]),

                    Section::make('Dashboard')
                        ->columns(2)
                        ->schema([
                            TextInput::make('customers_per_page')
                                ->label('Customers listed before "Show more"')
                                ->numeric()->minValue(10)->maxValue(200)->required(),
                        ]),

                    Section::make('Rotation')
                        ->columns(2)
                        ->schema([
                            TextInput::make('released_ip_cooldown_days')
                                ->label('Released IP cooldown (days)')
                                ->numeric()->minValue(0)->maxValue(365)->required()
                                ->helperText('After a proxy is rotated away from an IP, that IP is not given to another rotation for this many days. The add-on then picks a clean free IP on the same node itself; the new username and password are regenerated in that case. If no clean IP is free, or the control plane cannot pin an IP, the normal control plane rotation is used. 0 = off (the control plane picks, and may reuse the IP right away).'),
                        ]),

                    Section::make('Checkout pickers')
                        ->description('For plans with "Customer chooses the node" / "Customer chooses the IP" turned on (product → Server tab).')
                        ->columns(2)
                        ->schema([
                            Toggle::make('picker_show_counts')
                                ->label('Show the free IP count next to each node')
                                ->helperText('Off = customers only see the node name and location, not how many IPs are free.')
                                ->columnSpanFull(),
                            TextInput::make('picker_min_free_ips')
                                ->label('Hide a node with fewer free IPs than')
                                ->numeric()->minValue(1)->maxValue(1000)->required()
                                ->helperText('1 = a node is listed while it has at least one free IP.'),
                            TextInput::make('picker_max_ips')
                                ->label('Most IPs listed in the IP picker')
                                ->numeric()->minValue(10)->maxValue(1000)->required(),
                        ]),
                ])
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Save settings')
                                ->submit('save')
                                ->visible(fn () => $this->canManage())
                                ->keyBindings(['mod+s']),
                        ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        $data = $this->form->getState();
        $serverId = (int) $this->serverId;

        if ($serverId <= 0 || !Server::where('id', $serverId)->where('extension', 'ProxTree')->exists()) {
            Notification::make()->danger()->title('No ProxTree server selected.')->send();

            return;
        }

        unset($data['server_id']);

        try {
            AddonSettings::set($serverId, $data);
        } catch (Throwable $e) {
            AuditLog::record('settings.update', 'server', (string) $serverId, 'failed', ['error' => $e->getMessage()]);
            Notification::make()->danger()->title('Could not save the settings')->body($e->getMessage())->send();

            return;
        }

        AuditLog::record('settings.update', 'server', (string) $serverId, 'success', $data);

        Notification::make()->success()->title('ProxTree settings saved')->send();
    }
}
