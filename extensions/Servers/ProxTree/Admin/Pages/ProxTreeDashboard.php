<?php

namespace Paymenter\Extensions\Servers\ProxTree\Admin\Pages;

use App\Admin\Resources\ServiceResource;
use App\Models\Property;
use App\Models\Server;
use App\Models\Service;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Paymenter\Extensions\Servers\ProxTree\Jobs\SyncExpiryJob;
use Paymenter\Extensions\Servers\ProxTree\Services\AddonSettings;
use Paymenter\Extensions\Servers\ProxTree\Services\AuditLog;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\IpPools;
use Paymenter\Extensions\Servers\ProxTree\Services\NodeNames;
use Paymenter\Extensions\Servers\ProxTree\Services\NodeHealth;
use Paymenter\Extensions\Servers\ProxTree\Services\Notifier;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Throwable;

/**
 * Overview built only from GET /v1/nodes, GET /v1/nodes/{id} and GET /v1/proxies
 * plus the stored node-check history. Anything the API does not report is
 * shown as "Not Available" — nothing is estimated.
 */
class ProxTreeDashboard extends Page implements HasActions
{
    use InteractsWithActions;

    protected static string|\UnitEnum|null $navigationGroup = 'ProxTree';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-dashboard-line';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'ProxTree Dashboard';

    protected string $view = 'proxtree::admin.dashboard';

    public ?int $serverId = null;

    public string $search = '';

    public string $customerSearch = '';

    public string $ipSearch = '';

    /** The free-IP list stays hidden until the admin asks for it. */
    public bool $showFreeIps = false;

    /** How many customers are listed before "Show more". */
    public int $customerLimit = 25;

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.proxtree.view');
    }

    public function canManage(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.proxtree.manage');
    }

    public function toggleFreeIps(): void
    {
        $this->showFreeIps = !$this->showFreeIps;
    }

    public function showMoreCustomers(): void
    {
        $this->customerLimit += $this->customersPerPage();
    }

    private function customersPerPage(): int
    {
        return max(10, (int) AddonSettings::get($this->serverId, 'customers_per_page', 25));
    }

    /** Days before expiry from which the Customers list shows an "expires in N d" warning. */
    public function expiringSoonDays(): int
    {
        return max(1, (int) AddonSettings::get($this->serverId, 'expiring_soon_days', 7));
    }

    public function mount(): void
    {
        $this->serverId = Server::where('extension', 'ProxTree')->orderBy('name')->value('id');
        $this->customerLimit = $this->customersPerPage();
    }

    #[Computed]
    public function servers(): array
    {
        return Server::where('extension', 'ProxTree')->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array{error: ?string, nodes: list<array<string, mixed>>, proxies: array<string, mixed>, ips: int}
     */
    #[Computed]
    public function data(): array
    {
        $out = ['error' => null, 'nodes' => [], 'proxies' => ['total' => null, 'running' => 0, 'stopped' => 0], 'ips' => 0, 'pools' => [], 'customers' => [], 'free' => null, 'free_ips' => []];

        $server = $this->serverId ? Server::where('id', $this->serverId)->where('extension', 'ProxTree')->first() : null;
        if (!$server) {
            $out['error'] = 'No ProxTree server is configured.';

            return $out;
        }

        try {
            $client = ControlPlaneClient::forServer($server)->withTimeout(6);
            $states = NodeHealth::states((int) $server->id);
            [$v4, $v6] = IpPools::prefixes(Notifier::settingsFor($server));
            $aliases = NodeNames::all((int) $server->id);
            $allIps = []; // address => location
            $ipInfo = []; // normalized address => node / location / mode / max instances

            foreach ($client->nodes()['nodes'] ?? [] as $node) {
                $detail = [];
                try {
                    $detail = $client->node((string) $node['id']);
                } catch (Throwable $e) {
                    // node detail unavailable: counts stay "Not Available"
                }
                $ips = $detail['ips'] ?? null;
                $state = $states[(string) $node['id']] ?? null;

                $out['nodes'][] = [
                    'id' => (string) $node['id'],
                    'name' => $aliases[(string) $node['id']] ?? $node['name'] ?? $node['id'],
                    'location' => $node['location'] ?? '',
                    'status' => $node['status'] ?? 'unknown',
                    'state' => $state->state ?? null,
                    'last_heartbeat' => $node['last_heartbeat_at'] ?? null,
                    'response_ms' => $state->response_ms ?? null,
                    'ip_count' => is_array($ips) ? count($ips) : null,
                ];
                $out['ips'] += is_array($ips) ? count($ips) : 0;
                foreach (is_array($ips) ? $ips : [] as $ip) {
                    $allIps[(string) ($ip['address'] ?? '')] = (string) ($node['location'] ?? '');
                    $ipInfo[(string) @inet_ntop((string) @inet_pton((string) ($ip['address'] ?? '')))] = [
                        'address' => (string) ($ip['address'] ?? ''),
                        'node' => (string) ($aliases[(string) $node['id']] ?? $node['name'] ?? $node['id'] ?? ''),
                        'location' => (string) ($node['location'] ?? ''),
                        'mode' => (string) ($ip['mode'] ?? ''),
                        'max' => $ip['max_instances'] ?? null,
                    ];
                }
            }

            $live = null; // address => live instance count; null when unknown
            $liveInstances = [];
            try {
                $instances = $client->allProxies()['instances'] ?? [];
                ProxTreeProvisioner::healStoredIps($instances);
                $live = [];
                $out['proxies']['total'] = 0;
                foreach ($instances as $i) {
                    $status = strtolower((string) ($i['status'] ?? ''));
                    if (in_array($status, ['deleted', 'terminated', 'removed'], true)) {
                        continue;
                    }
                    $out['proxies']['total']++;
                    $liveInstances[] = $i;
                    $address = (string) @inet_ntop((string) @inet_pton((string) ($i['ip'] ?? '')));
                    if ($address !== '' && ControlPlaneClient::occupiesIp((array) $i)) {
                        $live[$address] = ($live[$address] ?? 0) + 1;
                    }
                    in_array($status, ['suspended', 'stopped'], true) ? $out['proxies']['stopped']++ : $out['proxies']['running']++;
                }
            } catch (Throwable $e) {
                // proxies stay null => "Not Available"
            }

            // Sold proxies (Paymenter services) count as active even when the proxy list is incomplete.
            if ($live !== null) {
                try {
                    foreach (ProxTreeProvisioner::soldCountsByIp($instances) as $soldIp => $soldCount) {
                        $live[$soldIp] = max($live[$soldIp] ?? 0, $soldCount);
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }

            // Series (pool) overview: "active" = at least one live proxy on the IP.
            // IPs registered but missing on the host are not detectable here.
            foreach ($allIps as $address => $location) {
                $pool = IpPools::poolOf($address, $v4, $v6) ?? 'Other';
                $norm = (string) @inet_ntop((string) @inet_pton($address));
                $out['pools'][$pool] ??= ['pool' => $pool, 'ips' => 0, 'active' => $live === null ? null : 0, 'locations' => []];
                $out['pools'][$pool]['ips']++;
                if ($location !== '') {
                    $out['pools'][$pool]['locations'][$location] = true;
                }
                if ($live !== null && ($live[$norm] ?? 0) > 0) {
                    $out['pools'][$pool]['active']++;
                }
            }
            uksort($out['pools'], fn ($a, $b) => strcmp(IpPools::sortKey(explode('/', $a, 2)[0]), IpPools::sortKey(explode('/', $b, 2)[0])));
            $out['pools'] = array_values($out['pools']);

            // Free IPs: registered with no live proxy bound.
            if ($live !== null) {
                $free = [];
                foreach ($ipInfo as $norm => $info) {
                    if (($live[$norm] ?? 0) === 0) {
                        $info['pool'] = IpPools::poolOf($info['address'], $v4, $v6) ?? 'Other';
                        $free[] = $info;
                    }
                }
                usort($free, fn ($a, $b) => strcmp(IpPools::sortKey($a['address']), IpPools::sortKey($b['address'])));
                $out['free'] = count($free);
                $out['free_ips'] = $free;
                $out['customers'] = $this->customers($liveInstances, $server);
            }

        } catch (Throwable $e) {
            $out['error'] = $e->getMessage();
        }

        return $out;
    }

    /**
     * The default time of day for a new expiry (ProxTree → Settings), as [hour, minute], or null.
     *
     * @return array{0: int, 1: int}|null
     */
    private function defaultExpiryTime(?Service $service = null): ?array
    {
        return AddonSettings::expiryTime($service?->product?->server?->id ? (int) $service->product->server->id : null);
    }

    /** The service the open "Expiry & price" window is about (ProxTree services only). */
    private function mountedService(?array $arguments = null): ?Service
    {
        if ($arguments === null) {
            try {
                $arguments = $this->getMountedAction()?->getArguments() ?? [];
            } catch (Throwable) {
                $arguments = [];
            }

            if (!isset($arguments['id'])) {
                $last = is_array($this->mountedActions ?? null) ? end($this->mountedActions) : null;
                $arguments = is_array($last) ? ($last['arguments'] ?? []) : [];
            }
        }

        $id = (int) ($arguments['id'] ?? 0);
        $service = $id > 0 ? Service::with('product.server')->find($id) : null;

        return $service && $service->product?->server?->extension === 'ProxTree' ? $service : null;
    }

    /**
     * Change the expiry date and the renewal price of one customer's service. Only that service
     * changes: the plan in the catalog and invoices that already exist stay as they are. A new
     * future expiry is pushed to the control plane in the background (SyncExpiryJob).
     */
    public function editServiceAction(): Action
    {
        return Action::make('editService')
            ->authorize(fn () => $this->canManage())
            ->modalWidth('md')
            ->modalSubmitActionLabel('Save')
            ->modalHeading(fn (array $arguments) => 'Expiry & price — service #' . ($arguments['id'] ?? ''))
            ->modalDescription('Changes this customer\'s service only. The plan in the catalog and invoices that already exist are not changed. The proxy itself is deleted only after the "Keep proxy after expiry" days (Settings), like Paymenter cancels a suspended service.')
            ->fillForm(function (array $arguments): array {
                $service = $this->mountedService($arguments);

                if (!$service) {
                    return [];
                }

                return [
                    'expires_at' => $service->expires_at ? Carbon::parse($service->expires_at)->format('Y-m-d H:i:s') : null,
                    'price' => $service->price !== null ? round((float) $service->price, 2) : null,
                ];
            })
            ->schema([
                Select::make('extend')
                    ->label('Quick extend')
                    ->placeholder('Pick to move the date forward')
                    ->options([
                        '7d' => '+ 7 days',
                        '1m' => '+ 1 month',
                        '3m' => '+ 3 months',
                        '6m' => '+ 6 months',
                        '12m' => '+ 1 year',
                    ])
                    ->helperText('Counts from the current expiry date and time (from now when it has already passed). The time of day is kept.')
                    ->live()
                    ->dehydrated(false)
                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                        if (!$state) {
                            return;
                        }

                        $service = $this->mountedService();
                        $current = $service?->expires_at ? Carbon::parse($service->expires_at) : null;
                        $fromNow = $current === null || $current->lt(now());
                        $base = $fromNow ? now() : $current;

                        $date = match ($state) {
                            '7d' => $base->copy()->addDays(7),
                            '1m' => $base->copy()->addMonthNoOverflow(),
                            '3m' => $base->copy()->addMonthsNoOverflow(3),
                            '6m' => $base->copy()->addMonthsNoOverflow(6),
                            '12m' => $base->copy()->addYearNoOverflow(),
                            default => $base,
                        };

                        // Counting from "now" (no expiry yet / already passed): use the default time of day, if one is set.
                        if ($fromNow && ($time = $this->defaultExpiryTime($service))) {
                            $date = $date->copy()->setTime($time[0], $time[1], 0);
                        }

                        $set('expires_at', $date->format('Y-m-d H:i:s'));
                    }),
                DateTimePicker::make('expires_at')
                    ->label('Expiry date & time')
                    ->seconds(false)
                    ->live()
                    ->afterStateUpdated(function ($state, $old, Set $set) {
                        // First expiry for a service that had none: start at the default time of day, if one is set.
                        if (empty($state) || !empty($old)) {
                            return;
                        }

                        if ($time = $this->defaultExpiryTime($this->mountedService())) {
                            $set('expires_at', Carbon::parse($state)->setTime($time[0], $time[1], 0)->format('Y-m-d H:i:s'));
                        }
                    })
                    ->helperText(function () {
                        $time = $this->defaultExpiryTime($this->mountedService());

                        return 'Time zone: ' . config('app.timezone') . '. Shown to the customer and used for the next renewal invoice. Empty = no expiry date.'
                            . ($time ? ' A new expiry starts at ' . sprintf('%02d:%02d', $time[0], $time[1]) . ' (Settings).' : '');
                    }),
                TextInput::make('price')
                    ->label('Renewal price')
                    ->numeric()
                    ->minValue(0)
                    ->required()
                    ->suffix(fn () => $this->mountedService()?->currency_code ? strtoupper((string) $this->mountedService()->currency_code) : null)
                    ->helperText('What this service is billed on its next renewal.'),
            ])
            ->action(function (array $data, array $arguments) {
                abort_unless($this->canManage(), 403);

                $service = $this->mountedService($arguments);

                if (!$service) {
                    Notification::make()->title('This service was not found')->body('Reload the page.')->warning()->send();

                    return;
                }

                // Same minute as before = leave the stored expiry (with its seconds) untouched, so a
                // price-only edit never moves the expiry (nor re-syncs it to the control plane).
                $new = !empty($data['expires_at']) ? Carbon::parse($data['expires_at']) : null;
                $old = $service->expires_at ? Carbon::parse($service->expires_at) : null;
                $unchanged = $new && $old && $new->format('Y-m-d H:i') === $old->format('Y-m-d H:i');
                $expiresAt = $unchanged ? $old : $new;

                $service->update([
                    'expires_at' => $expiresAt,
                    'price' => (float) $data['price'],
                ]);

                AuditLog::record('service.billing', 'service', $service->id, 'success', [
                    'expires_at' => $expiresAt?->toDateTimeString(),
                    'price' => (float) $data['price'],
                ]);

                $syncs = $expiresAt !== null && !$unchanged && (ProxTreeProvisioner::cpExpiry($service->refresh())?->isFuture() ?? false);
                if ($syncs) {
                    SyncExpiryJob::dispatch($service->id);
                }

                Notification::make()
                    ->title('Service #' . $service->id . ' updated')
                    ->body('Expires ' . ($expiresAt ? $expiresAt->format('M j, Y H:i') : '— (no date)') . ' · price ' . number_format((float) $data['price'], 2)
                        . ($syncs ? '. The proxy expiry on the control plane follows in a moment.' : ''))
                    ->success()
                    ->send();
            });
    }

    /**
     * "Restart" for a node: restarts every RUNNING proxy on it (stop, then start).
     * The control-plane API has no call to reboot the node server itself.
     */
    public function restartNodeAction(): Action
    {
        return Action::make('restartNode')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => 'Restart proxies on ' . ($arguments['name'] ?? 'this node'))
            ->modalDescription('Restarts every running proxy on this node (stop, then start). Active connections are dropped for a few seconds. Stopped proxies and proxies suspended by an admin are left alone. The node server itself is not rebooted: the control-plane API has no call for that.')
            ->modalSubmitActionLabel('Restart proxies')
            ->color('warning')
            ->action(function (array $arguments): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');
                $this->runNodeRestart((string) ($arguments['id'] ?? ''));
            });
    }

    /**
     * One run at a time per server (same lock as the Proxies bulk actions),
     * 50 s budget; the node's proxies are matched through the IPs registered on it.
     */
    private function runNodeRestart(string $nodeId): void
    {
        $server = $this->serverId ? Server::where('id', $this->serverId)->where('extension', 'ProxTree')->first() : null;
        if (!$server || $nodeId === '') {
            Notification::make()->danger()->title('No ProxTree server or node selected.')->send();

            return;
        }

        $client = ControlPlaneClient::forServer($server)->withTimeout(15);

        try {
            $node = $client->node($nodeId);
            $instances = $client->allProxies()['instances'] ?? [];
        } catch (Throwable $e) {
            Notification::make()->danger()->title('Control plane unavailable')->body($e->getMessage())->send();

            return;
        }

        $nodeName = (string) (NodeNames::all((int) $server->id)[$nodeId] ?? $node['name'] ?? $nodeId);
        $norm = fn ($a): string => (string) (@inet_ntop((string) @inet_pton(trim((string) $a))) ?: trim((string) $a));
        $nodeIps = [];
        foreach ($node['ips'] ?? [] as $ip) {
            $n = $norm($ip['address'] ?? '');
            if ($n !== '') {
                $nodeIps[$n] = true;
            }
        }

        $targets = array_values(array_filter($instances, function ($i) use ($nodeIps, $nodeId, $norm) {
            if (in_array(strtolower((string) ($i['status'] ?? '')), ['deleted', 'terminated', 'removed', 'failed'], true)) {
                return false;
            }
            $onNode = (string) ($i['node_id'] ?? ($i['node']['id'] ?? ''));

            return $onNode !== '' ? $onNode === $nodeId : isset($nodeIps[$norm($i['ip'] ?? '')]);
        }));
        if ($targets === []) {
            Notification::make()->warning()->title('No proxies found on ' . $nodeName . '.')->send();

            return;
        }

        $ids = array_values(array_filter(array_map(fn ($i) => (string) ($i['id'] ?? ''), $targets)));
        $serviceOf = $this->serviceMap($ids);
        $serviceIds = array_values(array_unique($serviceOf));
        $locked = $this->lockedInstances($serviceIds);
        $services = $serviceIds === [] ? collect() : Service::whereIn('id', $serviceIds)->get()->keyBy('id');

        $lock = Cache::lock('proxtree-admin-bulk-' . $this->serverId, 120);
        if (!$lock->get()) {
            Notification::make()->warning()->title('A bulk action is already running for this server.')->send();

            return;
        }

        $started = microtime(true);
        $counts = ['ok' => 0, 'failed' => 0, 'skipped' => 0];
        $timedOut = false;
        $firstError = '';

        try {
            foreach ($targets as $instance) {
                $id = (string) ($instance['id'] ?? '');
                if (ProxTreeProxies::isStopped($instance) || isset($locked[$id])) {
                    $counts['skipped']++;

                    continue;
                }
                if (microtime(true) - $started > 50) {
                    $counts['skipped']++;
                    $timedOut = true;

                    continue;
                }

                $sid = $serviceOf[$id] ?? null;
                $expiresAt = $sid ? ProxTreeProvisioner::cpExpiryString($services->get($sid)) : null;

                try {
                    ProxTreeProvisioner::power($client, $id, 'restart', $expiresAt);
                    $counts['ok']++;
                } catch (Throwable $e) {
                    $counts['failed']++;
                    $firstError = $firstError !== '' ? $firstError : Str::limit($e->getMessage(), 120);
                }
            }
        } finally {
            try {
                $lock->release();
            } catch (Throwable $e) {
            }
        }

        AuditLog::record('node.restart_proxies', 'node', $nodeId, $counts['failed'] > 0 ? 'failed' : 'success', [
            'node' => $nodeName, 'total' => count($targets), 'counts' => $counts,
        ]);

        $body = $counts['ok'] . ' restarted, ' . $counts['skipped'] . ' skipped (stopped / admin-suspended' . ($timedOut ? ' / time budget reached — run again for the rest' : '') . '), ' . $counts['failed'] . ' failed.'
            . ($firstError !== '' ? ' ' . $firstError : '');

        $notification = Notification::make()->title('Node ' . $nodeName . ': proxy restart finished')->body($body);
        ($counts['failed'] > 0 || $timedOut ? $notification->warning() : $notification->success())->send();
    }

    /**
     * @param  list<string>  $ids  instance ids
     * @return array<string, int> instance id => Paymenter service id
     */
    private function serviceMap(array $ids): array
    {
        $serviceOf = [];
        foreach (array_chunk($ids, 400) as $chunk) {
            $rows = Property::where('model_type', Service::class)
                ->whereIn('key', array_map(fn ($id) => ProxTreeProvisioner::REF_PREFIX . $id, $chunk))
                ->get(['key', 'model_id']);
            foreach ($rows as $row) {
                $serviceOf[substr((string) $row->key, strlen(ProxTreeProvisioner::REF_PREFIX))] = (int) $row->model_id;
            }
        }

        return $serviceOf;
    }

    /**
     * Instances an admin suspended (customers cannot start them again).
     *
     * @param  list<int>  $serviceIds
     * @return array<string, true>
     */
    private function lockedInstances(array $serviceIds): array
    {
        $locked = [];
        if ($serviceIds === []) {
            return $locked;
        }
        foreach (Property::where('model_type', Service::class)->where('key', ProxTreeProvisioner::ADMIN_SUSPENDED_KEY)->whereIn('model_id', $serviceIds)->get(['model_id', 'value']) as $row) {
            $list = json_decode((string) $row->value, true);
            foreach (is_array($list) ? $list : [] as $lockedId) {
                $locked[(string) $lockedId] = true;
            }
        }

        return $locked;
    }

    /**
     * Customers with their ProxTree plans (services) and the live proxies on each. Services come
     * from Paymenter (so a plan with no live proxy is still listed and editable); proxies with no
     * Paymenter service are listed under "(not linked to a service)".
     *
     * @param  list<array<string, mixed>>  $instances
     * @return list<array<string, mixed>>
     */
    private function customers(array $instances, Server $server): array
    {
        $ids = array_values(array_filter(array_map(fn ($i) => (string) ($i['id'] ?? ''), $instances)));
        $serviceOf = $this->serviceMap($ids);

        $services = Service::with(['user', 'product'])
            ->whereHas('product', fn ($query) => $query->where('server_id', $server->id))
            ->whereNotIn('status', ['cancelled'])
            ->get();

        $extraIds = array_values(array_diff(array_unique(array_values($serviceOf)), $services->pluck('id')->all()));
        if ($extraIds !== []) {
            $services = $services->concat(Service::with(['user', 'product'])->whereIn('id', $extraIds)->get());
        }
        $services = $services->keyBy('id');

        $liveById = [];
        foreach ($instances as $i) {
            if ((string) ($i['id'] ?? '') !== '') {
                $liveById[(string) $i['id']] = $i;
            }
        }

        $byService = [];
        $unlinked = [];
        foreach ($instances as $i) {
            $stopped = in_array(strtolower((string) ($i['status'] ?? '')), ['suspended', 'stopped'], true);
            $row = ['address' => ($i['ip'] ?? '?') . ':' . ($i['port'] ?? '?'), 'state' => $stopped ? 'stopped' : 'running'];
            $sid = $serviceOf[(string) ($i['id'] ?? '')] ?? null;

            if ($sid && $services->has($sid)) {
                $byService[$sid][] = $row;
            } else {
                $unlinked[] = $row + ['service' => $sid ? '#' . $sid : '—'];
            }
        }

        $today = now()->startOfDay();
        $groups = [];
        foreach ($services as $service) {
            $user = $service->user;
            $email = (string) ($user->email ?? '');
            $key = $email !== '' ? strtolower($email) : '_none_' . $service->id;

            $groups[$key] ??= [
                'email' => $email !== '' ? $email : '(no customer)',
                'name' => trim((string) ($user->name ?? (($user->first_name ?? '') . ' ' . ($user->last_name ?? '')))),
                'total' => 0, 'running' => 0, 'stopped' => 0, 'soonest' => null,
                'services' => [], 'unlinked' => [],
            ];

            $proxies = $byService[$service->id] ?? [];

            // No live proxy linked to this service (e.g. an order on a newly added series / node whose
            // instance reference or control-plane list entry is missing): show the proxies stored on
            // the service itself, so the customer row is never empty.
            if ($proxies === []) {
                try {
                    foreach (ProxTreeProvisioner::instances($service) as $stored) {
                        if (trim((string) ($stored['ip'] ?? '')) === '') {
                            continue;
                        }
                        $live = $liveById[(string) ($stored['id'] ?? '')] ?? null;
                        $status = strtolower((string) ($live['status'] ?? ($service->status === 'suspended' ? 'suspended' : 'running')));
                        $proxies[] = [
                            'address' => ($stored['ip'] ?? '?') . ':' . ($stored['port'] ?? '?'),
                            'state' => in_array($status, ['suspended', 'stopped'], true) ? 'stopped' : 'running',
                        ];
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }

            $expires = $service->expires_at ? Carbon::parse($service->expires_at) : null;
            $days = $expires ? (int) $today->diffInDays($expires->copy()->startOfDay(), false) : null;

            $price = '';
            if ($service->price !== null && $service->price !== '') {
                $price = trim(($service->currency_code ? strtoupper((string) $service->currency_code) . ' ' : '') . number_format((float) $service->price, 2));
            }

            $groups[$key]['services'][] = [
                'id' => (int) $service->id,
                'plan' => (string) ($service->product->name ?? 'Service'),
                'status' => (string) $service->status,
                'price' => $price,
                'expires' => $expires?->format('M j, Y H:i'),
                'days' => $days,
                'proxies' => $proxies,
                'url' => $this->serviceUrl((int) $service->id),
            ];

            foreach ($proxies as $proxy) {
                $groups[$key]['total']++;
                $groups[$key][$proxy['state'] === 'stopped' ? 'stopped' : 'running']++;
            }

            if ($days !== null && ($groups[$key]['soonest'] === null || $days < $groups[$key]['soonest'])) {
                $groups[$key]['soonest'] = $days;
            }
        }

        if ($unlinked !== []) {
            $groups['_unlinked'] = [
                'email' => '(not linked to a service)',
                'name' => '',
                'total' => count($unlinked),
                'running' => count(array_filter($unlinked, fn ($p) => $p['state'] === 'running')),
                'stopped' => count(array_filter($unlinked, fn ($p) => $p['state'] === 'stopped')),
                'soonest' => null,
                'services' => [],
                'unlinked' => $unlinked,
            ];
        }

        uasort($groups, fn ($a, $b) => $b['total'] <=> $a['total'] ?: strcmp($a['email'], $b['email']));

        return array_values($groups);
    }

    private function serviceUrl(int $id): ?string
    {
        try {
            return ServiceResource::getUrl('edit', ['record' => $id]);
        } catch (Throwable) {
            return null;
        }
    }
}
