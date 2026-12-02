<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Pages;

use App\Admin\Resources\ServiceResource;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\IpStorageResource;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpAddress;
use Paymenter\Extensions\Servers\VirtPanel\Models\IpRotationRequest;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;
use Paymenter\Extensions\Servers\VirtPanel\Models\Task;
use Paymenter\Extensions\Servers\VirtPanel\Services\SuspensionSync;
use Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService;
use Throwable;

/**
 * Dashboard: everything in one place (numbers, expiring VMs, clusters, IPs, traffic, recent tasks)
 * and a customer list where every customer opens up to their VMs with plan, expiry date and details.
 * Database only: this page never calls the Proxmox API, so it opens fast.
 */
class Dashboard extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-pie';

    protected static string|\UnitEnum|null $navigationGroup = 'VirtPanel';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'VirtPanel Dashboard';

    protected static ?string $slug = 'virtpanel-dashboard';

    protected string $view = 'virtpanel::admin.dashboard';

    /** Days before the expiry date a VM counts as "expiring soon". */
    public const SOON_DAYS = 7;

    public string $search = '';

    /** all | active | suspended | soon | expired */
    public string $filter = 'all';

    public int $limit = 12;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && $user->hasPermission('admin.virtpanel.view');
    }

    public function canUpdate(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && $user->hasPermission('admin.virtpanel.update');
    }

    /**
     * The default time of day for a new expiry (Settings → Billing), as [hour, minute], or null.
     *
     * @return array{0: int, 1: int}|null
     */
    private function defaultExpiryTime(?Service $service = null): ?array
    {
        $raw = trim((string) Setting::get('default_expiry_time', ''));

        return preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $raw, $m) ? [(int) $m[1], (int) $m[2]] : null;
    }

    /** The service the open "Expiry & price" window is about. */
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

        // Only services that belong to a VirtPanel VM can be changed from here.
        if ($id <= 0 || !Server::where('service_id', $id)->exists()) {
            return null;
        }

        return Service::find($id);
    }

    /**
     * Change the expiry date and the renewal price of one customer's service (the VM's billing).
     * Only that service changes: the plan in the product catalog and invoices that already exist stay as they are.
     */
    public function editServiceAction(): Action
    {
        return Action::make('editService')
            ->authorize(fn () => $this->canUpdate())
            ->modalWidth('md')
            ->modalSubmitActionLabel('Save')
            ->modalHeading(fn (array $arguments) => 'Expiry & price — service #' . ($arguments['id'] ?? ''))
            ->modalDescription('Changes this customer\'s service only. The plan in the catalog and invoices that already exist are not changed.')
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
                abort_unless($this->canUpdate(), 403);

                $service = $this->mountedService($arguments);

                if (!$service) {
                    Notification::make()->title('This service was not found')->body('Reload the dashboard.')->warning()->send();

                    return;
                }

                // Same minute as before = leave the stored expiry (with its seconds) untouched, so a
                // price-only edit never moves the expiry.
                $new = !empty($data['expires_at']) ? Carbon::parse($data['expires_at']) : null;
                $old = $service->expires_at ? Carbon::parse($service->expires_at) : null;
                $expiresAt = ($new && $old && $new->format('Y-m-d H:i') === $old->format('Y-m-d H:i')) ? $old : $new;

                $sync = new SuspensionSync;
                $vpsSuspended = $sync->isServiceSuspended($service);
                $wasSuspended = $vpsSuspended || $service->status === 'suspended';

                $service->update([
                    'expires_at' => $expiresAt,
                    'price' => (float) $data['price'],
                ]);

                // Extending a suspended service into the future brings the VPS back.
                $unsuspended = false;
                if ($wasSuspended && $expiresAt && $expiresAt->isFuture() && (!$old || $expiresAt->gt($old))) {
                    if ($service->status === 'suspended') {
                        $service->update(['status' => 'active']); // listener releases the VPS
                    }
                    $sync->release($service);
                    $unsuspended = $vpsSuspended;
                }

                Notification::make()
                    ->title('Service #' . $service->id . ' updated')
                    ->body('Expires ' . ($expiresAt ? $expiresAt->format('M j, Y H:i') : '— (no date)') . ' · price ' . number_format((float) $data['price'], 2) . ($unsuspended ? ' · VPS unsuspended' : ''))
                    ->success()
                    ->send();
            });
    }

    public function updatedSearch(): void
    {
        $this->limit = 12;
    }

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['all', 'active', 'suspended', 'soon', 'expired'], true) ? $filter : 'all';
        $this->limit = 12;
    }

    public function loadMore(): void
    {
        $this->limit += 12;
    }

    protected function getViewData(): array
    {
        try {
            $rows = $this->serverRows();
        } catch (Throwable $e) {
            report($e);

            return ['error' => $e->getMessage(), 'canUpdate' => false, 'stats' => [], 'soon' => [], 'customers' => [], 'totalCustomers' => 0, 'moreCustomers' => false,
                'clusters' => [], 'ips' => null, 'topTraffic' => [], 'tasks' => [], 'filters' => []];
        }

        $customersAll = $this->customers($rows);

        return [
            'error' => null,
            'canUpdate' => $this->canUpdate(),
            'stats' => $this->stats($rows, $customersAll),
            'soon' => $this->expiringSoon($rows),
            'filters' => $this->filterCounts($rows),
            ...$this->customerPage($customersAll),
            'clusters' => $this->clusters($rows),
            'ips' => $this->ipNumbers(),
            'topTraffic' => $this->topTraffic($rows),
            'tasks' => $this->recentTasks(),
        ];
    }

    /**
     * One array per managed VM, with the service / customer / plan details the cards need.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function serverRows(): Collection
    {
        $with = ['service.user', 'service.product.settings', 'cluster', 'ipAddresses'];

        // Older Paymenter versions may not have a plan relation on services: skip it then.
        if (method_exists(\App\Models\Service::class, 'plan')) {
            $with[] = 'service.plan';
        }

        $servers = Server::query()
            ->with($with)
            ->orderBy('hostname')
            ->get();

        $traffic = new TrafficService;
        $now = now();

        return $servers->map(function (Server $server) use ($traffic, $now) {
            $service = $server->service_id ? $server->service : null;
            $product = $service?->product;
            $settings = $product ? $product->settings->pluck('value', 'key')->all() : [];

            $expires = null;
            try {
                $expires = $service?->expires_at ? Carbon::parse($service->expires_at) : null;
            } catch (Throwable) {
            }

            $days = $expires ? (int) $now->copy()->startOfDay()->diffInDays($expires->copy()->startOfDay(), false) : null;

            $cores = $product ? (int) ($settings['cores'] ?? 0) * max(1, (int) ($settings['sockets'] ?? 1)) : (int) ($server->stock_cores ?? 0);
            $memory = $product ? (int) ($settings['memory'] ?? 0) : (int) ($server->stock_memory ?? 0);
            $disk = $product ? (int) ($settings['disk'] ?? 0) : (int) ($server->stock_disk ?? 0);

            $limitGb = 0;
            $used = 0;
            try {
                $used = $traffic->used($server);
                $limitGb = $traffic->limitGb($server, $settings);
            } catch (Throwable) {
            }

            $price = null;
            if ($service && $service->price !== null && $service->price !== '') {
                $price = trim(($service->currency_code ? strtoupper((string) $service->currency_code) . ' ' : '') . number_format((float) $service->price, 2));
            }

            $ips = $server->ipAddresses->pluck('address')->filter()->values()->all();
            if ($ips === []) {
                $ips = collect($server->ips ?? [])->pluck('address')->filter()->values()->all();
            }

            $isOrphan = $server->isOrphan();

            return [
                'id' => $server->id,
                'hostname' => $server->hostname ?: ('VM ' . $server->vmid),
                'vmid' => $server->vmid,
                'status' => $server->status,
                'orphan' => $isOrphan,
                'admin' => $server->isAdmin(),
                'url' => ServerResource::getUrl('view', ['record' => $server]),
                'cluster_id' => $server->cluster_id,
                'cluster' => $server->cluster?->name,
                'node' => $server->node,
                'ips' => $ips,
                'ip' => $ips[0] ?? null,
                'ddos' => $server->ddos_state,
                'traffic_state' => $server->traffic_state,
                'service_id' => $server->service_id,
                'service_url' => $server->service_id ? $this->serviceUrl((int) $server->service_id) : null,
                'service_status' => $service?->status,
                'product' => $product?->name,
                'plan' => $this->planName($service),
                'price' => $price,
                'expires' => $expires,
                'expires_text' => $expires?->format('M j, Y'),
                'days' => $days,
                'cores' => $cores,
                'memory_mb' => $memory,
                'disk_gb' => $disk,
                'traffic_bytes' => $used,
                'traffic_used' => TrafficService::human($used),
                'traffic_limit' => $limitGb > 0 ? $limitGb . ' GB' : 'Unlimited',
                'traffic_percent' => $limitGb > 0 ? min(100, round($used / ($limitGb * 1024 ** 3) * 100)) : null,
                'provisioned' => $server->created_at?->format('M j, Y'),
                'user_id' => $service?->user_id,
                'user_name' => $service?->user?->name ?: trim(($service?->user?->first_name ?? '') . ' ' . ($service?->user?->last_name ?? '')),
                'user_email' => $service?->user?->email,
            ];
        });
    }

    private function planName($service): ?string
    {
        if (!$service) {
            return null;
        }

        try {
            $plan = $service->plan;
            $name = $plan?->name;
            if ($name) {
                return (string) $name;
            }

            // plans without a name: show the billing period (e.g. "1 month")
            if ($plan && !empty($plan->billing_period)) {
                return trim(($plan->billing_period ?? '') . ' ' . ($plan->billing_unit ?? ''));
            }
        } catch (Throwable) {
        }

        return null;
    }

    private function serviceUrl(int $id): ?string
    {
        try {
            return ServiceResource::getUrl('edit', ['record' => $id]);
        } catch (Throwable) {
            return null;
        }
    }

    private function userUrl(int $id): ?string
    {
        try {
            $class = '\\App\\Admin\\Resources\\UserResource';

            return class_exists($class) ? $class::getUrl('edit', ['record' => $id]) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function customers(Collection $rows): Collection
    {
        return $rows
            ->filter(fn (array $r) => $r['user_id'] !== null)
            ->groupBy('user_id')
            ->map(function (Collection $vms, $userId) {
                $first = $vms->first();
                $name = $first['user_name'] ?: ($first['user_email'] ?: 'User #' . $userId);
                $soonest = $vms->filter(fn ($v) => $v['days'] !== null)->sortBy('days')->first();

                return [
                    'id' => (int) $userId,
                    'name' => $name,
                    'email' => $first['user_email'],
                    'initial' => mb_strtoupper(mb_substr($name, 0, 1)),
                    'url' => $this->userUrl((int) $userId),
                    'vms' => $vms->sortBy('hostname')->values()->all(),
                    'count' => $vms->count(),
                    'active' => $vms->where('status', 'active')->count(),
                    'suspended' => $vms->where('status', 'suspended')->count(),
                    'soonest_days' => $soonest['days'] ?? null,
                    'soonest_text' => $soonest['expires_text'] ?? null,
                    'cores' => $vms->sum('cores'),
                    'memory_mb' => $vms->sum('memory_mb'),
                    'disk_gb' => $vms->sum('disk_gb'),
                ];
            })
            ->sortBy(fn ($c) => mb_strtolower($c['name']))
            ->values();
    }

    /** @return array{customers: array<int, array<string, mixed>>, totalCustomers: int, moreCustomers: bool} */
    private function customerPage(Collection $customers): array
    {
        $needle = mb_strtolower(trim($this->search));
        $filter = $this->filter;

        $matches = fn (array $v) => match ($filter) {
            'active' => $v['status'] === 'active',
            'suspended' => $v['status'] === 'suspended',
            'soon' => $v['days'] !== null && $v['days'] >= 0 && $v['days'] <= self::SOON_DAYS,
            'expired' => $v['days'] !== null && $v['days'] < 0,
            default => true,
        };

        $list = $customers
            ->map(function (array $c) use ($needle, $matches) {
                $customerHit = $needle === '' || str_contains(mb_strtolower($c['name'] . ' ' . $c['email']), $needle);

                $vms = collect($c['vms'])->filter(function (array $v) use ($needle, $customerHit, $matches) {
                    if (!$matches($v)) {
                        return false;
                    }

                    if ($customerHit) {
                        return true;
                    }

                    $hay = mb_strtolower(implode(' ', array_filter([$v['hostname'], $v['ip'], implode(' ', $v['ips']), $v['product'], $v['plan'], $v['cluster'], $v['node'], (string) $v['vmid'], '#' . $v['service_id']])));

                    return str_contains($hay, $needle);
                })->values();

                return $vms->isEmpty() ? null : [...$c, 'vms' => $vms->all(), 'shown' => $vms->count()];
            })
            ->filter()
            ->values();

        return [
            'customers' => $list->take($this->limit)->all(),
            'totalCustomers' => $list->count(),
            'moreCustomers' => $list->count() > $this->limit,
        ];
    }

    /** @return array<string, int> */
    private function filterCounts(Collection $rows): array
    {
        $owned = $rows->filter(fn ($r) => $r['user_id'] !== null);

        return [
            'all' => $owned->count(),
            'active' => $owned->where('status', 'active')->count(),
            'suspended' => $owned->where('status', 'suspended')->count(),
            'soon' => $owned->filter(fn ($r) => $r['days'] !== null && $r['days'] >= 0 && $r['days'] <= self::SOON_DAYS)->count(),
            'expired' => $owned->filter(fn ($r) => $r['days'] !== null && $r['days'] < 0)->count(),
        ];
    }

    /** @return array<int, array{label: string, value: string, hint: ?string, tone: string}> */
    private function stats(Collection $rows, Collection $customers): array
    {
        $owned = $rows->filter(fn ($r) => $r['user_id'] !== null);
        $soon = $owned->filter(fn ($r) => $r['days'] !== null && $r['days'] >= 0 && $r['days'] <= self::SOON_DAYS)->count();
        $expired = $owned->filter(fn ($r) => $r['days'] !== null && $r['days'] < 0)->count();
        $orphans = $rows->filter(fn ($r) => $r['orphan'])->count();
        $holds = $rows->filter(fn ($r) => !empty($r['ddos']))->count();

        $pending = 0;
        try {
            $pending = IpRotationRequest::query()->where('status', 'pending')->count();
        } catch (Throwable) {
        }

        return [
            ['label' => 'Customers', 'value' => (string) $customers->count(), 'hint' => 'with a VM', 'tone' => 'primary'],
            ['label' => 'VMs', 'value' => (string) $rows->count(), 'hint' => $owned->where('status', 'active')->count() . ' active', 'tone' => 'primary'],
            ['label' => 'Suspended', 'value' => (string) $owned->where('status', 'suspended')->count(), 'hint' => null, 'tone' => $owned->where('status', 'suspended')->count() > 0 ? 'warning' : 'gray'],
            ['label' => 'Expiring in ' . self::SOON_DAYS . ' days', 'value' => (string) $soon, 'hint' => null, 'tone' => $soon > 0 ? 'warning' : 'gray'],
            ['label' => 'Expired', 'value' => (string) $expired, 'hint' => $expired > 0 ? 'past the expiry date' : null, 'tone' => $expired > 0 ? 'danger' : 'gray'],
            ['label' => 'Orphan VMs', 'value' => (string) $orphans, 'hint' => $orphans > 0 ? 'no customer' : null, 'tone' => $orphans > 0 ? 'warning' : 'gray'],
            ['label' => 'DDoS holds', 'value' => (string) $holds, 'hint' => null, 'tone' => $holds > 0 ? 'danger' : 'gray'],
            ['label' => 'IP requests', 'value' => (string) $pending, 'hint' => $pending > 0 ? 'waiting' : null, 'tone' => $pending > 0 ? 'warning' : 'gray'],
        ];
    }

    /** The 8 VMs that expire first (expired ones on top). */
    private function expiringSoon(Collection $rows): array
    {
        return $rows
            ->filter(fn ($r) => $r['user_id'] !== null && $r['days'] !== null && $r['days'] <= 30)
            ->sortBy('days')
            ->take(8)
            ->values()
            ->all();
    }

    /** Clusters with their nodes: VM counts and what the products reserve. Database only. */
    private function clusters(Collection $rows): array
    {
        try {
            $clusters = Cluster::with('nodes')->orderBy('name')->get();
        } catch (Throwable) {
            return [];
        }

        return $clusters->map(function (Cluster $cluster) use ($rows) {
            $vms = $rows->where('cluster_id', $cluster->id);

            return [
                'name' => $cluster->name,
                'active' => (bool) $cluster->active,
                'vms' => $vms->count(),
                'running' => $vms->where('status', 'active')->count(),
                'cores' => $vms->sum('cores'),
                'memory_mb' => $vms->sum('memory_mb'),
                'disk_gb' => $vms->sum('disk_gb'),
                'nodes' => $cluster->nodes->map(fn (Node $node) => [
                    'name' => $node->name,
                    'vms' => $vms->where('node', $node->name)->count(),
                ])->all(),
            ];
        })->all();
    }

    /** @return array{total: int, used: int, free: int, reserved: int, percent: float, url: string}|null */
    private function ipNumbers(): ?array
    {
        try {
            $total = IpAddress::count();
            $used = IpAddress::whereNotNull('assigned_server_id')->count();
            $reserved = IpAddress::whereNull('assigned_server_id')->where('reserved', true)->count();
            $free = max(0, $total - $used - $reserved);

            return [
                'total' => $total,
                'used' => $used,
                'free' => $free,
                'reserved' => $reserved,
                'percent' => $total > 0 ? round($used / $total * 100) : 0,
                'url' => IpStorageResource::getUrl('index'),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /** Top 5 VMs by traffic used in the current cycle. */
    private function topTraffic(Collection $rows): array
    {
        return $rows
            ->filter(fn ($r) => $r['traffic_bytes'] > 0)
            ->sortByDesc('traffic_bytes')
            ->take(5)
            ->values()
            ->all();
    }

    private function recentTasks(): array
    {
        try {
            return Task::with('server')->latest('started_at')->limit(8)->get()->map(fn (Task $task) => [
                'type' => $task->type,
                'status' => $task->status,
                'server' => $task->server?->hostname,
                'when' => $task->started_at?->diffForHumans(),
            ])->all();
        } catch (Throwable) {
            return [];
        }
    }
}
