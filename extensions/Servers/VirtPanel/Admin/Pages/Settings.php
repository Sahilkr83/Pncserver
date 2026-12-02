<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Pages;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Paymenter\Extensions\Servers\VirtPanel\Services\AdminNotifier;
use Paymenter\Extensions\Servers\VirtPanel\Services\CustomerMailService;

class Settings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|\UnitEnum|null $navigationGroup = 'VirtPanel';

    protected static ?int $navigationSort = 100;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'VirtPanel Settings';

    protected static ?string $slug = 'virtpanel-settings';

    protected string $view = 'virtpanel::admin.settings';

    public ?array $data = [];

    /** Settings stored as 1/0 and edited with a Toggle. */
    private const TOGGLE_KEYS = [
        'monitor_enabled', 'traffic_enabled', 'alerts_enabled', 'alerts_default_on', 'ip_alloc_skip_problems', 'ip_alloc_same_series',
        'alert_auto_restart_allowed', 'ddos_enabled', 'ddos_out_enabled', 'mac_auto_generate',
    ];

    /** Settings stored as free text / select values. */
    private const STRING_KEYS = [
        'traffic_default_action', 'traffic_count_mode', 'ddos_action', 'extra_ip_mode',
        'admin_alert_email', 'mac_prefix', 'default_expiry_time', 'ip_alloc_strategy',
    ];

    public function mount(): void
    {
        Setting::seedDefaults();

        $values = [];
        foreach (array_keys(Setting::defaults()) as $key) {
            $values[$key] = Setting::get($key);
        }

        $values['mail_logo_url'] = (string) Setting::get('mail_logo_url', '');
        $values['mail_logo_path'] = (string) Setting::get('mail_logo_path', '') ?: null;
        $values['mail_company_name'] = (string) Setting::get('mail_company_name', '');
        $values['mail_footer_text'] = (string) Setting::get('mail_footer_text', '');
        $values['mail_include_password'] = (int) Setting::get('mail_include_password', 1) === 1;

        foreach (self::TOGGLE_KEYS as $key) {
            $values[$key] = (int) Setting::get($key, 0) === 1;
        }
        foreach (self::STRING_KEYS as $key) {
            $values[$key] = (string) Setting::get($key, '');
        }
        $values['ip_alloc_rules'] = \Paymenter\Extensions\Servers\VirtPanel\Services\IpAllocator::rules();
        $values['default_expiry_time'] = (string) Setting::get('default_expiry_time', '') ?: null;
        $values['admin_webhook_events'] = array_values(array_filter(array_map('trim', explode(',', (string) Setting::get('admin_webhook_events', '')))));

        $this->form->fill($values);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    Tabs::make('Settings')->persistTabInQueryString()->columnSpanFull()->tabs([
                        Tab::make('Monitoring')->icon('heroicon-o-chart-bar')->schema([
                    Section::make('Monitoring')
                        ->description('One check per minute drives traffic accounting, alerts and DDoS auto-protect. It runs on the Laravel scheduler (the usual `* * * * * php artisan schedule:run` Paymenter cron). See VirtPanel → Monitoring for status and the optional cron URL.')
                        ->columns(2)
                        ->schema([
                            Toggle::make('monitor_enabled')->label('Enable the monitor')->columnSpanFull(),
                        ]),
                        ]),
                        Tab::make('Traffic')->icon('heroicon-o-arrows-right-left')->schema([
                    Section::make('Traffic')
                        ->description('Monthly traffic per VPS. The limit itself is set per product (Monthly traffic limit) or per order with a configurable option named traffic_limit_gb.')
                        ->columns(2)
                        ->schema([
                            Toggle::make('traffic_enabled')->label('Track traffic and enforce limits')->columnSpanFull(),
                            TextInput::make('traffic_default_limit_gb')
                                ->label('Default limit (GB)')
                                ->helperText('Used for products without their own limit. 0 = unlimited.')
                                ->numeric()->minValue(0)->maxValue(10000000)->required(),
                            Select::make('traffic_count_mode')
                                ->label('Counted traffic')
                                ->options(['out' => 'Outgoing only (recommended — attacks do not eat the quota)', 'both' => 'Incoming + outgoing', 'in' => 'Incoming only'])
                                ->required(),
                            Select::make('traffic_default_action')
                                ->label('When the limit is reached')
                                ->options(['warn' => 'Only send warning emails', 'throttle' => 'Throttle the network speed', 'review' => 'Admin review (stop the server until extra bandwidth is added or the traffic resets)'])
                                ->helperText('Per product this can be overridden.')
                                ->required(),
                            TextInput::make('traffic_throttle_mbps')
                                ->label('Throttle speed (Mbps)')
                                ->numeric()->minValue(1)->maxValue(100000)->required(),
                            TextInput::make('traffic_warn_percent')
                                ->label('Warn the customer at (%)')
                                ->numeric()->minValue(1)->maxValue(99)->required(),
                        ]),
                        ]),
                        Tab::make('Alerts')->icon('heroicon-o-bell-alert')->schema([
                    Section::make('Alerts')
                        ->description('Resource and downtime alerts, sent by e-mail. Customers fine-tune thresholds on their Alerts page; these are the defaults and global limits.')
                        ->columns(2)
                        ->schema([
                            Toggle::make('alerts_enabled')->label('Enable resource / downtime alerts'),
                            Toggle::make('alerts_default_on')->label('On by default for customers'),
                            TextInput::make('alert_cpu_threshold')->label('Default CPU threshold (%)')->numeric()->minValue(50)->maxValue(100)->required(),
                            TextInput::make('alert_mem_threshold')->label('Default memory threshold (%)')->numeric()->minValue(50)->maxValue(100)->required(),
                            TextInput::make('alert_disk_threshold')->label('Default disk threshold (%)')->numeric()->minValue(50)->maxValue(100)->required(),
                            TextInput::make('alert_sustain_minutes')->label('CPU / memory must stay high for (minutes)')->numeric()->minValue(1)->maxValue(120)->required(),
                            TextInput::make('alert_cooldown_minutes')->label('Minimum time between repeated alerts (minutes)')->numeric()->minValue(1)->maxValue(10080)->required(),
                            TextInput::make('alert_down_minutes')->label('Report downtime after (minutes)')->numeric()->minValue(1)->maxValue(120)->required(),
                            Toggle::make('alert_auto_restart_allowed')->label('Let customers enable auto-restart')->columnSpanFull(),
                        ]),
                        ]),
                        Tab::make('DDoS protect')->icon('heroicon-o-shield-exclamation')->schema([
                    Section::make('DDoS & traffic abuse auto-protect')
                        ->description('Takes a VPS offline when it receives sustained attack traffic and brings it back automatically. This protects the node and the other customers — it does not stop the attack itself (that needs upstream mitigation). Detection uses inbound bandwidth; small-packet floods with low Mbps are not caught.')
                        ->columns(2)
                        ->schema([
                            Toggle::make('ddos_enabled')->label('Enable DDoS auto-protect')->columnSpanFull(),
                            TextInput::make('ddos_threshold_mbps')->label('Inbound threshold (Mbps)')->numeric()->minValue(10)->maxValue(1000000)->required(),
                            TextInput::make('ddos_sustain_minutes')->label('…for at least (minutes)')->numeric()->minValue(1)->maxValue(60)->required(),
                            Select::make('ddos_action')
                                ->label('Action')
                                ->options(['disconnect' => 'Disconnect the network (server keeps running — safer)', 'stop' => 'Stop the server'])
                                ->required(),
                            Toggle::make('ddos_out_enabled')
                                ->label('Also protect against too much OUTGOING traffic')
                                ->helperText('A VPS that sends more than the limit below for the time below is stopped (a hacked or abusive server) and starts again automatically — the same escalation as above applies.')
                                ->columnSpanFull(),
                            TextInput::make('ddos_out_threshold_mbps')->label('Outgoing threshold (Mbps)')->numeric()->minValue(10)->maxValue(1000000)->required(),
                            TextInput::make('ddos_out_sustain_minutes')->label('…for at least (minutes)')->numeric()->minValue(1)->maxValue(60)->required(),
                            TextInput::make('ddos_strike_reset_hours')->label('Forget earlier attacks after (hours)')->numeric()->minValue(1)->maxValue(720)->required(),
                            TextInput::make('ddos_step1_minutes')->label('1st attack: offline for (minutes)')->numeric()->minValue(1)->maxValue(1440)->required(),
                            TextInput::make('ddos_step2_minutes')->label('2nd attack: offline for (minutes)')->numeric()->minValue(1)->maxValue(10080)->required(),
                            TextInput::make('ddos_max_strikes')
                                ->label('Suspend for manual review at attack number')
                                ->helperText('The server stays stopped and suspended until an administrator releases it. 3 = the third attack within the forget window.')
                                ->numeric()->minValue(2)->maxValue(20)->required(),
                        ]),
                        ]),
                        Tab::make('Billing')->icon('heroicon-o-calendar-days')->schema([
                    Section::make('Expiry time')
                        ->description('Used by Dashboard → Edit expiry & price. The window sets a date and a time; this is the time of day a NEW expiry starts at (a service that had no expiry, or whose expiry already passed and is extended with Quick extend). An expiry that already exists keeps its own time. Leave empty to not use a default. Time zone: ' . config('app.timezone') . '.')
                        ->columns(2)
                        ->schema([
                            TextInput::make('default_expiry_time')
                                ->label('Default expiry time (24 h, HH:MM)')
                                ->placeholder('23:59')
                                ->maxLength(5)
                                ->rules(['nullable', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'])
                                ->validationMessages(['regex' => 'Use 24-hour time like 23:59 or 09:30.']),
                        ]),
                        ]),
                        Tab::make('IP addresses')->icon('heroicon-o-globe-alt')->schema([
                    Section::make('Extra IP addresses')
                        ->columns(2)
                        ->schema([
                            Select::make('extra_ip_mode')
                                ->label('Applying extra IPs')
                                ->options(['nic' => 'Add a virtual NIC + cloud-init config per extra IP', 'record' => 'Bookkeeping only (configure inside the guest yourself)'])
                                ->helperText('Extra IPs on OVH virtual MACs need their own NIC. Cloud-init applies the new interface on the next reboot.')
                                ->required(),
                            TextInput::make('low_ip_threshold')
                                ->label('Warn when a pool has this many free IPs left')
                                ->numeric()->minValue(0)->maxValue(100000)->required(),
                        ]),
                    Section::make('MAC addresses')
                        ->description('Every IP gets its own MAC when it is added (IP Storage or a pool). The MAC stays with the IP: reinstalling or deleting the VM never changes it, and a new VM that receives the IP is created with the same MAC. Existing IPs without a MAC get one the first time they are used, or with the "Generate MACs" button in IP Storage. OVH failover IPs keep their OVH virtual MAC.')
                        ->columns(2)
                        ->schema([
                            Toggle::make('mac_auto_generate')
                                ->label('Generate MACs automatically')
                                ->columnSpanFull(),
                            TextInput::make('mac_prefix')
                                ->label('MAC prefix')
                                ->placeholder('02:00')
                                ->maxLength(5)
                                ->rules([fn () => function (string $attribute, mixed $value, \Closure $fail) {
                                    if (!\Paymenter\Extensions\Servers\VirtPanel\Services\MacService::validPrefix(strtoupper(trim((string) $value)))) {
                                        $fail('Use two hex pairs like 02:00 — the first one must be even (02 is the usual choice).');
                                    }
                                }])
                                ->helperText('Two hex pairs. The IP address fills the other four: 103.151.199.121 → 02:00:67:97:C7:79. Changing it only affects MACs generated from now on.')
                                ->required(),
                        ]),
                    Section::make('Auto-assign: which free IP a new VPS gets')
                        ->description('Used when an order is provisioned and by the "Find free IP" button in IP Storage. IPs with a problem (duplicate, outside the pool subnet, gateway, already in use by a VM) are never given out while the first switch is on. Rules are checked from the top.')
                        ->columns(2)
                        ->schema([
                            Select::make('ip_alloc_strategy')
                                ->label('Order inside the same rule')
                                ->options(\Paymenter\Extensions\Servers\VirtPanel\Services\IpAllocator::STRATEGIES)
                                ->helperText('"Pool order" is how it worked before. "Fill one series" finishes a /24 before the next one starts; "Spread" takes from the series with the most free IPs.')
                                ->required(),
                            Toggle::make('ip_alloc_skip_problems')
                                ->label('Never give out an IP that has a problem')
                                ->helperText('Recommended. See IP Storage → Problems.'),
                            Toggle::make('ip_alloc_same_series')
                                ->label('Keep the IPs of one VPS in the same series')
                                ->helperText('A VPS ordered with several IPv4 gets them from one /24 when possible.'),
                            Repeater::make('ip_alloc_rules')
                                ->label('Rules (by pool or by series)')
                                ->helperText('Use first: that pool / series is used before the others (the upper rule wins). Use last: only when nothing else is free. Hold back: never assigned automatically (keeps a series for later).')
                                ->addActionLabel('Add rule')
                                ->reorderable()
                                ->defaultItems(0)
                                ->columns(3)
                                ->columnSpanFull()
                                ->schema([
                                    Select::make('type')
                                        ->label('Applies to')
                                        ->options(['pool' => 'A pool', 'series' => 'A series (/24)'])
                                        ->default('series')
                                        ->live()
                                        ->required(),
                                    Select::make('target')
                                        ->label('Pool / series')
                                        ->searchable()
                                        ->options(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('type') === 'pool'
                                            ? \Paymenter\Extensions\Servers\VirtPanel\Models\IpPool::orderBy('name')->pluck('name', 'id')->all()
                                            : \Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress::whereNotNull('series')->distinct()->orderBy('series')->pluck('series', 'series')->all())
                                        ->required(),
                                    Select::make('action')
                                        ->label('Rule')
                                        ->options(\Paymenter\Extensions\Servers\VirtPanel\Services\IpAllocator::ACTIONS)
                                        ->default('first')
                                        ->required(),
                                ]),
                        ]),
                    Section::make('IP problems')
                        ->description('IP Storage checks the stored IPs for duplicates, MACs that differ from the VM, IPs outside their pool subnet, gateway / network addresses and more (every 15 minutes). New problems are e-mailed once when "IP problem found" is ticked under Notifications.')
                        ->columns(2)
                        ->schema([
                            TextInput::make('ip_auto_scan_hours')
                                ->label('Scan the IPs automatically every (hours)')
                                ->numeric()->minValue(0)->maxValue(168)->required()
                                ->helperText('0 = off. The scan is read-only (it reads the VMs on Proxmox like the "Scan all IPs" button) and runs on the queue. Without it, problems are found from the data of the last manual scan.'),
                        ]),
                        ]),
                        Tab::make('Notifications')->icon('heroicon-o-envelope')->schema([
                    Section::make('Admin notifications')
                        ->description('Administrator alerts are sent by e-mail to the address(es) below.')
                        ->columns(2)
                        ->schema([
                            TextInput::make('admin_alert_email')
                                ->label('Admin alert e-mail')
                                ->helperText('One or more addresses, separated by commas.')
                                ->maxLength(500)
                                ->columnSpanFull()
                                ->hintAction(
                                    Action::make('sendTestEmail')
                                        ->label('Send test e-mail')
                                        ->icon('heroicon-o-paper-airplane')
                                        ->action(function () {
                                            $addresses = AdminNotifier::parse((string) ($this->data['admin_alert_email'] ?? ''));

                                            if ($addresses === []) {
                                                Notification::make()->title('Enter at least one valid e-mail address first')->warning()->send();

                                                return;
                                            }

                                            try {
                                                (new CustomerMailService)->sendToAddresses($addresses, 'Test notification', 'Test notification from VirtPanel', 'This is only a test. VirtPanel administrator alerts will arrive at this address — nothing needs your attention.', [], 'info', true);
                                            } catch (\Throwable $e) {
                                                report($e);
                                                Notification::make()->title('The test e-mail could not be sent')->body('Check the mail settings of the panel.')->danger()->send();

                                                return;
                                            }

                                            Notification::make()->title('Test e-mail sent to ' . implode(', ', $addresses))->success()->send();
                                        })
                                )
                                ->rule(function () {
                                    return function (string $attribute, $value, \Closure $fail) {
                                        foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $email) {
                                            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                                $fail('"' . $email . '" is not a valid e-mail address.');
                                            }
                                        }
                                    };
                                }),
                            CheckboxList::make('admin_webhook_events')
                                ->label('E-mail me about')
                                ->options(AdminNotifier::ADMIN_EVENTS)
                                ->columns(2)
                                ->columnSpanFull(),
                        ]),
                        ]),
                        Tab::make('Rate limits')->icon('heroicon-o-clock')->schema([
                    Section::make('Rate limits')
                        ->description('These limits apply to customer-facing actions in the Proxmox VE client area. 0 = unlimited (not recommended).')
                        ->columns(2)
                        ->schema($this->rateLimitInputs()),
                        ]),
                        Tab::make('Email branding')->icon('heroicon-o-paint-brush')->schema([
                    Section::make('Email branding')
                        ->description('Customers get a branded email (logo + IP, username, password) when a VPS is installed, reinstalled or its password is changed, and for every alert. Upload a logo here, or leave everything blank to use the Paymenter company name and logo.')
                        ->columns(2)
                        ->schema([
                            FileUpload::make('mail_logo_path')
                                ->label('Logo (upload)')
                                ->helperText('PNG, JPG, WebP or GIF, max 2 MB, about 240px wide. SVG is not supported by most email clients. An uploaded logo wins over the URL below.')
                                ->disk('public')
                                ->directory('virtpanel/branding')
                                ->visibility('public')
                                ->image()
                                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp', 'image/gif'])
                                ->maxSize(2048)
                                ->imagePreviewHeight('80')
                                ->columnSpanFull(),
                            TextInput::make('mail_logo_url')
                                ->label('Logo URL (optional)')
                                ->helperText('Only used when no logo is uploaded. Absolute https:// URL — email clients cannot load relative paths.')
                                ->url()
                                ->maxLength(500),
                            TextInput::make('mail_company_name')
                                ->label('Company name')
                                ->maxLength(100),
                            Textarea::make('mail_footer_text')
                                ->label('Footer text')
                                ->rows(2)
                                ->maxLength(500)
                                ->columnSpanFull(),
                            Toggle::make('mail_include_password')
                                ->label('Include root password in the email')
                                ->default(true),
                        ]),
                        ]),
                    ]),
                ])
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Save settings')
                                ->submit('save')
                                ->keyBindings(['mod+s']),
                        ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        // Uploaded logo: keep one file only, delete the replaced / removed one.
        $newLogo = $data['mail_logo_path'] ?? null;
        $newLogo = is_array($newLogo) ? (string) (reset($newLogo) ?: '') : (string) $newLogo;
        $oldLogo = (string) Setting::get('mail_logo_path', '');

        if ($oldLogo !== '' && $oldLogo !== $newLogo) {
            try {
                Storage::disk('public')->delete($oldLogo);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $data['mail_logo_path'] = $newLogo;

        foreach ($data as $key => $value) {
            if (in_array($key, ['mail_logo_path', 'mail_logo_url', 'mail_company_name', 'mail_footer_text'], true) || in_array($key, self::STRING_KEYS, true)) {
                Setting::set($key, trim((string) $value));
            } elseif ($key === 'ip_alloc_rules') {
                $rules = [];
                foreach ((array) $value as $rule) {
                    if (in_array($rule['type'] ?? '', ['pool', 'series'], true) && trim((string) ($rule['target'] ?? '')) !== '' && isset(\Paymenter\Extensions\Servers\VirtPanel\Services\IpAllocator::ACTIONS[$rule['action'] ?? ''])) {
                        $rules[] = ['type' => $rule['type'], 'target' => trim((string) $rule['target']), 'action' => $rule['action']];
                    }
                }
                Setting::set($key, json_encode($rules));
            } elseif ($key === 'admin_webhook_events') {
                $allowed = array_keys(AdminNotifier::ADMIN_EVENTS);
                Setting::set($key, implode(',', array_values(array_intersect((array) $value, $allowed))));
            } elseif ($key === 'mail_include_password' || in_array($key, self::TOGGLE_KEYS, true)) {
                Setting::set($key, $value ? 1 : 0);
            } else {
                Setting::set($key, (int) $value);
            }
        }

        Notification::make()
            ->title('VirtPanel settings saved')
            ->success()
            ->send();
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && $user->hasPermission('admin.virtpanel.update');
    }

    private function rateLimitInputs(): array
    {
        $groups = [
            'General actions' => ['rate_limit_general'],
            'Console' => ['rate_limit_console'],
            'IP rotation requests' => ['rate_limit_ip_rotation_request', 'rate_limit_ip_rotation_cancel'],
            'Settings (hostname / onboot)' => ['rate_limit_settings_hostname', 'rate_limit_settings_onboot'],
        ];

        $inputs = [];
        foreach ($groups as $label => $prefixes) {
            foreach ($prefixes as $prefix) {
                $inputs[] = TextInput::make($prefix . '_max_attempts')
                    ->label($this->labelFromKey($prefix) . ' max attempts')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(1000)
                    ->required()
                    ->default(Setting::get($prefix . '_max_attempts'));

                $inputs[] = TextInput::make($prefix . '_decay_seconds')
                    ->label($this->labelFromKey($prefix) . ' decay (seconds)')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(86400)
                    ->required()
                    ->default(Setting::get($prefix . '_decay_seconds'));
            }
        }

        return $inputs;
    }

    private function labelFromKey(string $key): string
    {
        return ucwords(str_replace(['rate_limit_', '_'], ['', ' '], $key));
    }
}
