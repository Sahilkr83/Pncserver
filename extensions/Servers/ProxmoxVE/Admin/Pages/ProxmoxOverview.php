<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Pages;

use App\Models\User;
use Exception;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Concerns\InteractsWithProxmox;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ClusterResource;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\IpPoolResource;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ServerResource;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Cluster;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\IpPool;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Node;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\OvhAccount;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\OvhPurchase;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Task;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ProxmoxApiClient;

class ProxmoxOverview extends Page
{
    use InteractsWithProxmox;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|\UnitEnum|null $navigationGroup = 'Proxmox VE';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Overview';

    protected static ?string $title = 'Proxmox VE Overview';

    protected string $view = 'proxmoxve::admin.overview';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && $user->hasPermission('admin.proxmoxve.view');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testAll')
                ->label('Test all clusters')
                ->icon('heroicon-o-bolt')
                ->authorize('view')
                ->rateLimit(3)
                ->action(function () {
                    $clusters = Cluster::where('active', true)->get();
                    $results = [];

                    foreach ($clusters as $cluster) {
                        try {
                            $version = (new ProxmoxApiClient($cluster))->version()['version'] ?? 'unknown';
                            $results[] = $cluster->name . ': OK (' . $version . ')';
                        } catch (Exception $e) {
                            $results[] = $cluster->name . ': FAILED — ' . $e->getMessage();
                        }
                    }

                    Notification::make()
                        ->title('Cluster test results')
                        ->body(implode("\n", $results))
                        ->success()
                        ->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        $clusters = Cluster::with(['nodes.ovhAccount', 'servers'])->orderBy('name')->get();

        // Today's auto-purchase counts per OVH account, one grouped query for
        // the whole page. This page deliberately never calls the OVH API.
        $accountIds = $clusters->flatMap(fn (Cluster $cluster) => $cluster->nodes->pluck('ovh_account_id'))
            ->filter()
            ->unique()
            ->values();

        $purchasesToday = OvhPurchase::whereIn('ovh_account_id', $accountIds)
            ->where('created_at', '>=', now()->startOfDay())
            ->selectRaw('ovh_account_id, COUNT(*) as aggregate')
            ->groupBy('ovh_account_id')
            ->pluck('aggregate', 'ovh_account_id');

        return [
            'clusters' => $clusters
                ->map(fn (Cluster $cluster) => $this->clusterCard($cluster, $purchasesToday))
                ->all(),
            'poolUsage' => $this->poolUsage($clusters),
            'recentTasks' => $this->recentTasks(),
        ];
    }

    /**
     * IP pool usage grouped by cluster, with free/total bars.
     *
     * @return array<int, array{name: string, pools: array}>
     */
    private function poolUsage(Collection $clusters): array
    {
        $poolIds = $clusters->flatMap(fn (Cluster $cluster) => $cluster->ipPools->pluck('id'))->filter()->unique()->values();
        if ($poolIds->isEmpty()) {
            return [];
        }

        $pools = IpPool::whereIn('id', $poolIds)
            ->withCount([
                'addresses',
                'addresses as free_addresses_count' => fn ($query) => $query->whereNull('assigned_server_id')->where('reserved', false),
            ])
            ->orderBy('cluster_id')
            ->orderBy('name')
            ->get();

        return $pools
            ->groupBy('cluster_id')
            ->map(fn (Collection $group, int $clusterId) => [
                'name' => $clusters->firstWhere('id', $clusterId)?->name ?? 'Cluster ' . $clusterId,
                'pools' => $group->map(fn (IpPool $pool) => [
                    'id' => $pool->id,
                    'name' => $pool->name,
                    'total' => $pool->addresses_count,
                    'free' => $pool->free_addresses_count,
                    'used' => $pool->addresses_count - $pool->free_addresses_count,
                    'percent' => $pool->addresses_count > 0 ? ($pool->addresses_count - $pool->free_addresses_count) / $pool->addresses_count * 100 : 0,
                    'bar' => self::usageBar(
                        $pool->addresses_count > 0 ? ($pool->addresses_count - $pool->free_addresses_count) / $pool->addresses_count * 100 : 0,
                        ($pool->addresses_count - $pool->free_addresses_count) . ' / ' . $pool->addresses_count
                    )->toHtml(),
                    'edit_url' => IpPoolResource::getUrl('edit', ['record' => $pool]),
                ])->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Last 10 tasks across all managed servers.
     */
    private function recentTasks(): array
    {
        return Task::with('server')
            ->latest('started_at')
            ->limit(10)
            ->get()
            ->map(fn (Task $task) => [
                'id' => $task->id,
                'type' => $task->type,
                'status' => $task->status,
                'server' => $task->server?->hostname ?? '—',
                'server_url' => $task->server ? ServerResource::getUrl('view', ['record' => $task->server]) : null,
                'when' => $task->started_at?->diffForHumans() ?? '—',
                'error' => $task->error,
            ])
            ->all();
    }

    /**
     * One overview card: version, reachability, node/VM counts and live
     * capacity gauges (all provider reads cached, everything degrades to
     * last-synced DB data when the cluster is unreachable).
     */
    private function clusterCard(Cluster $cluster, Collection $purchasesToday): array
    {
        $live = self::liveNodes($cluster);

        // Cache the failure string too — remember() re-runs the callback on null,
        // which would cost a connect-timeout on every render of a dead cluster.
        $version = Cache::remember('proxmoxve_admin_version_' . $cluster->id, 60, function () use ($cluster) {
            try {
                return (new ProxmoxApiClient($cluster))->version()['version'] ?? 'unknown';
            } catch (Exception) {
                return 'unknown';
            }
        });

        $totalCpu = 0;
        $usedCpu = 0.0;
        $totalMem = 0;
        $usedMem = 0;
        $totalDisk = 0;
        $usedDisk = 0;
        $online = 0;

        foreach ($live as $node) {
            $maxCpu = (int) ($node['maxcpu'] ?? 0);
            $maxMem = (int) ($node['maxmem'] ?? 0);

            $totalCpu += $maxCpu;
            $usedCpu += (float) ($node['cpu'] ?? 0) * max(1, $maxCpu);
            $totalMem += $maxMem;
            $usedMem += (int) ($node['mem'] ?? 0);
            $totalDisk += (int) ($node['maxdisk'] ?? 0);
            $usedDisk += (int) ($node['disk'] ?? 0);

            if (($node['status'] ?? '') === 'online') {
                $online++;
            }
        }

        $reachable = $live !== [];

        // Fall back to last-synced rows for counts when the API is down
        if (!$reachable) {
            $online = $cluster->nodes->where('status', 'online')->count();
            $totalCpu = (int) $cluster->nodes->sum('maxcpu');
            $totalMem = (int) $cluster->nodes->sum('maxmem');
        }

        // OVH stat line (DB only): bound nodes, active accounts, today's
        // auto-purchases against the combined daily cap of enabled accounts.
        $ovhNodes = $cluster->nodes->filter(fn (Node $node) => $node->hasOvh());
        $ovh = null;

        if ($ovhNodes->isNotEmpty()) {
            $accounts = $ovhNodes->map(fn (Node $node) => $node->ovhAccount)->filter()->unique('id');
            $purchasing = $accounts->where('active', true)->where('auto_purchase_enabled', true);

            $ovh = [
                'nodes' => $ovhNodes->count(),
                'accounts' => $accounts->where('active', true)->count(),
                'purchases_today' => $purchasing->sum(fn (OvhAccount $account) => (int) ($purchasesToday[$account->id] ?? 0)),
                'purchases_cap' => (int) $purchasing->sum('auto_purchase_daily_cap'),
            ];
        }

        return [
            'id' => $cluster->id,
            'name' => $cluster->name,
            'host' => $cluster->host . ':' . ($cluster->port ?? 8006),
            'active' => (bool) $cluster->active,
            'reachable' => $reachable,
            'version' => $version,
            'nodes' => $cluster->nodes->count(),
            'nodes_online' => $online,
            'vms' => $cluster->servers->count(),
            'last_sync' => $cluster->nodes->max('last_synced_at'),
            'edit_url' => ClusterResource::getUrl('edit', ['record' => $cluster]),
            'cpu' => $this->gauge($totalCpu > 0 && $reachable ? $usedCpu / $totalCpu * 100 : null, round($usedCpu, 1) . ' / ' . $totalCpu . ' cores'),
            'mem' => $this->gauge($totalMem > 0 && $reachable ? $usedMem / $totalMem * 100 : null, self::humanBytes($usedMem) . ' / ' . self::humanBytes($totalMem)),
            'disk' => $this->gauge($totalDisk > 0 && $reachable ? $usedDisk / $totalDisk * 100 : null, self::humanBytes($usedDisk) . ' / ' . self::humanBytes($totalDisk)),
            'ovh' => $ovh,
        ];
    }

    /**
     * Gauge payload for the blade (percent + label + rendered bar).
     */
    private function gauge(?float $percent, string $label): array
    {
        return [
            'percent' => $percent,
            'label' => $label,
            'bar' => self::usageBar($percent, $label)->toHtml(),
        ];
    }
}
