<?php

namespace Paymenter\Extensions\Servers\ProxTree\Admin\Pages;

use App\Models\Property;
use App\Models\Server;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\ProxTree\Services\AuditLog;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Paymenter\Extensions\Servers\ProxTree\Services\IpPools;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Throwable;

/**
 * Every proxy instance on the control plane with Start / Stop / Restart.
 */
class ProxTreeProxies extends Page implements HasActions
{
    use InteractsWithActions;

    private const PAGE_SIZE = 100;

    protected static string|\UnitEnum|null $navigationGroup = 'ProxTree';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-shield-flash-line';

    protected static ?string $navigationLabel = 'Proxies';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'ProxTree Proxies';

    protected string $view = 'proxtree::admin.proxies';

    public ?int $serverId = null;

    public array $instances = [];

    public ?string $loadError = null;

    /** How the proxy list was loaded (pagination used, fallback), for the admin. */
    public string $listNote = '';

    /** @var list<string> instance ids ticked in the table (re-validated on every bulk run) */
    public array $selected = [];

    /** @var list<array<string, string>> */
    #[Locked]
    public array $bulkResults = [];

    /** @var array<string, array{service: ?int, email: string, name: string, locked: bool}> instance id => owner + admin-lock */
    public array $meta = [];

    public string $search = '';

    /** all | running | stopped | locked (suspended by admin) */
    public string $stateFilter = 'all';

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.proxtree.view');
    }

    public function mount(): void
    {
        $this->serverId = Server::where('extension', 'ProxTree')->orderBy('name')->value('id');
        $this->loadInstances();
    }

    #[Computed]
    public function servers(): array
    {
        return Server::where('extension', 'ProxTree')->orderBy('name')->pluck('name', 'id')->all();
    }

    public function updatedServerId(): void
    {
        $this->loadInstances();
    }

    public function loadInstances(): void
    {
        $this->loadError = null;
        $this->instances = [];

        $client = $this->client();
        if (!$client) {
            return;
        }

        try {
            $response = $client->allProxies();
            $this->listNote = implode(' · ', $client->listNotes);
        } catch (Throwable $e) {
            $this->loadError = $e->getMessage();

            return;
        }

        $instances = array_values(array_filter(
            $response['instances'] ?? [],
            fn ($instance) => !in_array(strtolower((string) ($instance['status'] ?? '')), ['deleted', 'terminated', 'removed'], true),
        ));

        usort($instances, fn ($a, $b) => strcmp(
            IpPools::sortKey((string) ($a['ip'] ?? '')) . ':' . (int) ($a['port'] ?? 0),
            IpPools::sortKey((string) ($b['ip'] ?? '')) . ':' . (int) ($b['port'] ?? 0),
        ));

        $this->instances = $instances;
        $this->meta = $this->buildMeta($instances);
    }

    /**
     * Owner (service + customer e-mail) and admin-suspension flag per instance,
     * resolved in a few batched queries.
     *
     * @return array<string, array{service: ?int, email: string, name: string, locked: bool}>
     */
    private function buildMeta(array $instances): array
    {
        $ids = array_values(array_filter(array_map(fn ($i) => (string) ($i['id'] ?? ''), $instances)));
        $serviceOf = [];
        foreach (array_chunk($ids, 400) as $chunk) {
            $rows = Property::where('model_type', Service::class)
                ->whereIn('key', array_map(fn ($id) => ProxTreeProvisioner::REF_PREFIX . $id, $chunk))
                ->get(['key', 'model_id']);
            foreach ($rows as $row) {
                $serviceOf[substr((string) $row->key, strlen(ProxTreeProvisioner::REF_PREFIX))] = (int) $row->model_id;
            }
        }

        $serviceIds = array_values(array_unique($serviceOf));
        $services = $serviceIds === [] ? collect() : Service::with('user')->whereIn('id', $serviceIds)->get()->keyBy('id');

        $locked = [];
        if ($serviceIds !== []) {
            foreach (Property::where('model_type', Service::class)->where('key', ProxTreeProvisioner::ADMIN_SUSPENDED_KEY)->whereIn('model_id', $serviceIds)->get(['model_id', 'value']) as $row) {
                $list = json_decode((string) $row->value, true);
                foreach (is_array($list) ? $list : [] as $lockedId) {
                    $locked[(string) $lockedId] = true;
                }
            }
        }

        $meta = [];
        foreach ($ids as $id) {
            $serviceId = $serviceOf[$id] ?? null;
            $user = $serviceId ? $services->get($serviceId)?->user : null;
            $meta[$id] = [
                'service' => $serviceId,
                'email' => (string) ($user->email ?? ''),
                'name' => trim((string) ($user->name ?? (($user->first_name ?? '') . ' ' . ($user->last_name ?? '')))),
                'locked' => isset($locked[$id]),
            ];
        }

        return $meta;
    }

    public function isLocked(string $instanceId): bool
    {
        return (bool) ($this->meta[$instanceId]['locked'] ?? false);
    }

    /**
     * Instances after the search / state filter, capped to one page.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function filtered(): array
    {
        $needle = strtolower(trim($this->search));

        $rows = array_values(array_filter($this->instances, function ($instance) use ($needle) {
            $stopped = self::isStopped($instance);
            if ($this->stateFilter === 'running' && $stopped) {
                return false;
            }
            if ($this->stateFilter === 'stopped' && !$stopped) {
                return false;
            }
            if ($this->stateFilter === 'locked' && !$this->isLocked((string) ($instance['id'] ?? ''))) {
                return false;
            }
            if ($needle === '') {
                return true;
            }

            $owner = $this->meta[(string) ($instance['id'] ?? '')] ?? [];
            $haystack = strtolower(($instance['ip'] ?? '') . ':' . ($instance['port'] ?? '') . ' ' . ($instance['id'] ?? '') . ' ' . ($instance['external_ref'] ?? '') . ' ' . ($owner['email'] ?? '') . ' ' . ($owner['name'] ?? ''));

            return str_contains($haystack, $needle)
                || (ctype_digit($needle) && (string) $this->serviceFor((string) ($instance['id'] ?? '')) === $needle);
        }));

        return ['rows' => array_slice($rows, 0, self::PAGE_SIZE), 'total' => count($rows)];
    }

    public static function isStopped(array $instance): bool
    {
        return in_array(strtolower((string) ($instance['status'] ?? '')), ['suspended', 'stopped'], true);
    }

    public function serviceFor(string $instanceId): ?int
    {
        static $map = [];

        if (isset($this->meta[$instanceId])) {
            return $this->meta[$instanceId]['service'];
        }
        if (!array_key_exists($instanceId, $map)) {
            $map[$instanceId] = ProxTreeProvisioner::serviceIdForInstance($instanceId);
        }

        return $map[$instanceId];
    }

    public function proxyPowerAction(): Action
    {
        return Action::make('proxyPower')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => ucfirst($arguments['action'] ?? 'start') . ' proxy')
            ->modalDescription(fn (array $arguments): string => match ($arguments['action'] ?? '') {
                'stop' => 'Stops the proxy: it refuses connections until started again. The customer sees it as Stopped and can start it again themselves while the service is active.',
                'restart' => 'Stops and starts the proxy. Active connections are dropped for a few seconds.',
                default => 'Starts the proxy. The expiry is first aligned with the service\'s due date.',
            })
            ->modalSubmitActionLabel(fn (array $arguments): string => ucfirst($arguments['action'] ?? 'start'))
            ->color(fn (array $arguments): string => ($arguments['action'] ?? '') === 'start' ? 'success' : 'warning')
            ->action(function (array $arguments): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');

                $action = in_array($arguments['action'] ?? '', ['start', 'stop', 'restart'], true) ? $arguments['action'] : null;
                $instanceId = (string) ($arguments['id'] ?? '');
                if (!$action || $instanceId === '' || !in_array($instanceId, array_column($this->instances, 'id'), true)) {
                    return;
                }

                if ($action !== 'stop' && $this->isLocked($instanceId)) {
                    Notification::make()->warning()->title('This proxy is suspended by an admin')->body('Use Unsuspend to lift the suspension first.')->send();

                    return;
                }

                $serviceId = $this->serviceFor($instanceId);
                $expiresAt = $serviceId ? ProxTreeProvisioner::cpExpiryString(Service::find($serviceId)) : null;

                try {
                    ProxTreeProvisioner::power($this->clientOrFail(), $instanceId, $action, $expiresAt);
                } catch (ControlPlaneException $e) {
                    AuditLog::record('proxy.' . $action, 'proxy', $instanceId, 'failed', ['service_id' => $serviceId, 'error' => $e->getMessage()]);
                    $this->loadInstances();
                    Notification::make()->danger()->title('Could not ' . $action . ' the proxy')->body($e->getMessage())->send();

                    return;
                }

                AuditLog::record('proxy.' . $action, 'proxy', $instanceId, 'success', ['service_id' => $serviceId]);
                $this->loadInstances();
                Notification::make()->success()->title('Proxy ' . ['start' => 'started', 'stop' => 'stopped', 'restart' => 'restarted'][$action] . '.')->send();
            });
    }

    /**
     * Admin suspend / unsuspend. Unlike Stop, a suspended proxy cannot be started by the
     * customer and is not switched back on by a renewal or billing unsuspend.
     *
     * @return bool true when the proxy is running afterwards (unsuspend of an inactive service stays stopped)
     */
    private function applyAdminSuspend(ControlPlaneClient $client, string $instanceId, bool $suspend): bool
    {
        $serviceId = $this->serviceFor($instanceId);
        $service = $serviceId ? Service::find($serviceId) : null;

        if ($suspend) {
            ProxTreeProvisioner::power($client, $instanceId, 'stop');
            if ($service) {
                ProxTreeProvisioner::setAdminSuspended($service, $instanceId, true);
            }

            return false;
        }

        if ($service) {
            ProxTreeProvisioner::setAdminSuspended($service, $instanceId, false);
            if ($service->status !== Service::STATUS_ACTIVE) {
                return false; // lock lifted; billing unsuspend will start it when the service is active
            }
        }

        ProxTreeProvisioner::power($client, $instanceId, 'start', ProxTreeProvisioner::cpExpiryString($service));

        return true;
    }

    public function adminSuspendAction(): Action
    {
        return Action::make('adminSuspend')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => ($arguments['action'] ?? '') === 'unsuspend' ? 'Unsuspend proxy' : 'Suspend proxy')
            ->modalDescription(fn (array $arguments): string => ($arguments['action'] ?? '') === 'unsuspend'
                ? 'Lifts the admin suspension and starts the proxy again (if the service is active).'
                : 'Stops the proxy and locks it: the customer cannot start it again and a renewal will not switch it on. The IP stays assigned to the customer.')
            ->modalSubmitActionLabel(fn (array $arguments): string => ($arguments['action'] ?? '') === 'unsuspend' ? 'Unsuspend' : 'Suspend')
            ->color(fn (array $arguments): string => ($arguments['action'] ?? '') === 'unsuspend' ? 'success' : 'danger')
            ->action(function (array $arguments): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');

                $suspend = ($arguments['action'] ?? '') !== 'unsuspend';
                $instanceId = (string) ($arguments['id'] ?? '');
                if ($instanceId === '' || !in_array($instanceId, array_column($this->instances, 'id'), true)) {
                    return;
                }

                $serviceId = $this->serviceFor($instanceId);
                $event = $suspend ? 'proxy.admin_suspend' : 'proxy.admin_unsuspend';

                try {
                    $running = $this->applyAdminSuspend($this->clientOrFail(), $instanceId, $suspend);
                } catch (ControlPlaneException $e) {
                    AuditLog::record($event, 'proxy', $instanceId, 'failed', ['service_id' => $serviceId, 'error' => $e->getMessage()]);
                    $this->loadInstances();
                    Notification::make()->danger()->title('Could not ' . ($suspend ? 'suspend' : 'unsuspend') . ' the proxy')->body($e->getMessage())->send();

                    return;
                }

                AuditLog::record($event, 'proxy', $instanceId, 'success', ['service_id' => $serviceId]);
                $this->loadInstances();
                Notification::make()->success()
                    ->title($suspend ? 'Proxy suspended.' : ($running ? 'Proxy unsuspended and started.' : 'Suspension lifted — the proxy stays stopped until its service is active.'))
                    ->send();
            });
    }

    /**
     * Force delete one proxy: removed from the control plane (even while running) and
     * from the customer's service. Frees the IP slot.
     */
    public function forceDeleteProxyAction(): Action
    {
        return Action::make('forceDeleteProxy')
            ->requiresConfirmation()
            ->modalHeading('Force delete proxy')
            ->modalDescription('DANGER: deletes this proxy right now, even if it is running, and removes it from the customer\'s service. The IP slot becomes free. This cannot be undone.')
            ->modalSubmitActionLabel('Force delete')
            ->color('danger')
            ->action(function (array $arguments): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');

                $instanceId = (string) ($arguments['id'] ?? '');
                if ($instanceId === '' || !in_array($instanceId, array_column($this->instances, 'id'), true)) {
                    return;
                }

                $result = $this->forceDeleteOne($this->clientOrFail(), $instanceId);
                $this->selected = array_values(array_diff($this->selected, [$instanceId]));
                $this->loadInstances();

                if ($result['status'] === 'failed') {
                    Notification::make()->danger()->title('Could not delete the proxy')->body($result['message'])->send();

                    return;
                }

                Notification::make()->success()->title('Proxy force deleted.')->send();
            });
    }

    public function bulkForceDeleteAction(): Action
    {
        return Action::make('bulkForceDelete')
            ->requiresConfirmation()
            ->modalHeading('Force delete selected proxies')
            ->modalDescription('DANGER: deletes every selected proxy right now, even if running, and removes them from the customers\' services. This cannot be undone.')
            ->modalSubmitActionLabel('Force delete all')
            ->color('danger')
            ->action(function (): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');
                $this->runBulkForceDelete();
            });
    }

    /**
     * @return array{status: string, message: string}
     */
    private function forceDeleteOne(ControlPlaneClient $client, string $instanceId): array
    {
        $serviceId = $this->serviceFor($instanceId);

        try {
            $client->deleteProxy($instanceId, true);
        } catch (ControlPlaneException $e) {
            if (!$e->isNotFound()) {
                AuditLog::record('proxy.force_delete', 'proxy', $instanceId, 'failed', ['service_id' => $serviceId, 'error' => $e->getMessage()]);

                return ['status' => 'failed', 'message' => \Illuminate\Support\Str::limit($e->getMessage(), 160)];
            }
        }

        // The control plane no longer has it: drop it from the customer's service too.
        try {
            ProxTreeProvisioner::forgetInstance($instanceId);
        } catch (Throwable $e) {
            AuditLog::record('proxy.force_delete', 'proxy', $instanceId, 'failed', ['service_id' => $serviceId, 'error' => 'deleted on the control plane, local cleanup failed: ' . $e->getMessage()]);

            return ['status' => 'failed', 'message' => 'Deleted on the control plane, but the service could not be updated: ' . \Illuminate\Support\Str::limit($e->getMessage(), 120)];
        }

        AuditLog::record('proxy.force_delete', 'proxy', $instanceId, 'success', ['service_id' => $serviceId]);

        return ['status' => 'ok', 'message' => ''];
    }

    private function runBulkForceDelete(): void
    {
        $this->bulkResults = [];
        $client = $this->clientOrFail();

        try {
            $fresh = collect($client->allProxies()['instances'] ?? [])->keyBy('id');
        } catch (Throwable $e) {
            Notification::make()->danger()->title('Control plane unavailable')->body($e->getMessage())->send();

            return;
        }

        $ids = array_slice(array_values(array_unique(array_filter(array_map('strval', $this->selected)))), 0, 100);
        $ids = array_values(array_filter($ids, fn ($id) => $fresh->has($id)));
        if ($ids === []) {
            Notification::make()->warning()->title('Select at least one proxy.')->send();

            return;
        }

        $lock = Cache::lock('proxtree-admin-bulk-' . $this->serverId, 120);
        if (!$lock->get()) {
            Notification::make()->warning()->title('A bulk action is already running for this server.')->send();

            return;
        }

        $started = microtime(true);
        $results = [];
        try {
            foreach ($ids as $id) {
                $instance = $fresh->get($id);
                $address = ($instance['ip'] ?? '?') . ':' . ($instance['port'] ?? '?');

                if (microtime(true) - $started > 50) {
                    $results[] = ['id' => $id, 'address' => $address, 'status' => 'skipped', 'message' => 'Time budget reached — run again for the rest.'];

                    continue;
                }

                $one = $this->forceDeleteOne($client, (string) $id);
                $results[] = ['id' => $id, 'address' => $address, 'status' => $one['status'], 'message' => $one['message']];
            }
        } finally {
            try {
                $lock->release();
            } catch (Throwable $e) {
            }
        }

        $this->bulkResults = $results;
        $counts = array_count_values(array_column($results, 'status'));
        AuditLog::record('proxy.bulk_force_delete', 'proxy', count($ids) . ' selected', ($counts['failed'] ?? 0) > 0 ? 'failed' : 'success', ['counts' => $counts, 'ids' => array_slice($ids, 0, 50)]);
        $this->selected = [];
        $this->loadInstances();

        Notification::make()->success()->title('Bulk force delete finished: ' . ($counts['ok'] ?? 0) . ' deleted, ' . ($counts['failed'] ?? 0) . ' failed, ' . ($counts['skipped'] ?? 0) . ' skipped.')->send();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function selectFiltered(): void
    {
        $this->selected = array_slice(array_values(array_filter(array_column($this->filtered()['rows'], 'id'))), 0, 100);
    }

    public function bulkPowerAction(): Action
    {
        return Action::make('bulkPower')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => ucfirst($arguments['action'] ?? 'start') . ' selected proxies')
            ->modalDescription(fn (array $arguments): string => match ($arguments['action'] ?? '') {
                'suspend' => 'Stops every selected proxy and locks it: customers cannot start them again until you unsuspend.',
                'unsuspend' => 'Lifts the admin suspension of every selected proxy and starts it (if its service is active).',
                'stop' => 'Stops every selected proxy: they refuse connections until started again.',
                'restart' => 'Restarts every selected proxy. Active connections are dropped.',
                default => 'Starts every selected proxy.',
            })
            ->color(fn (array $arguments): string => in_array($arguments['action'] ?? '', ['start', 'unsuspend'], true) ? 'success' : (($arguments['action'] ?? '') === 'suspend' ? 'danger' : 'warning'))
            ->action(function (array $arguments): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');
                $this->runBulk((string) ($arguments['action'] ?? ''));
            });
    }

    /**
     * Max 100 proxies per run, one run at a time per server, 50 s budget.
     * The ids are checked against a FRESH control-plane list (never against
     * browser state), and success is only claimed after re-reading the state.
     */
    private function runBulk(string $action): void
    {
        $this->bulkResults = [];
        if (!in_array($action, ['start', 'stop', 'restart', 'suspend', 'unsuspend'], true)) {
            return;
        }
        $wantStopped = in_array($action, ['stop', 'suspend'], true);
        $noConfirm = [];

        $client = $this->clientOrFail();
        try {
            $fresh = collect($client->allProxies()['instances'] ?? [])->keyBy('id');
        } catch (Throwable $e) {
            Notification::make()->danger()->title('Control plane unavailable')->body($e->getMessage())->send();

            return;
        }

        $ids = array_slice(array_values(array_unique(array_filter(array_map('strval', $this->selected)))), 0, 100);
        $ids = array_values(array_filter($ids, fn ($id) => $fresh->has($id)));
        if ($ids === []) {
            Notification::make()->warning()->title('Select at least one proxy.')->send();

            return;
        }

        $lock = Cache::lock('proxtree-admin-bulk-' . $this->serverId, 120);
        if (!$lock->get()) {
            Notification::make()->warning()->title('A bulk action is already running for this server.')->send();

            return;
        }

        $started = microtime(true);
        $results = [];
        try {
            foreach ($ids as $id) {
                $instance = $fresh->get($id);
                $address = ($instance['ip'] ?? '?') . ':' . ($instance['port'] ?? '?');
                $stopped = self::isStopped($instance);
                $locked = $this->isLocked((string) $id);

                if ($locked && in_array($action, ['start', 'restart'], true)) {
                    $results[$id] = ['id' => $id, 'address' => $address, 'status' => 'skipped', 'message' => 'Suspended by an admin — use Unsuspend.'];

                    continue;
                }
                if (($action === 'suspend' && $locked) || ($action === 'unsuspend' && !$locked)) {
                    $results[$id] = ['id' => $id, 'address' => $address, 'status' => 'skipped', 'message' => 'Already ' . ($locked ? 'suspended' : 'not suspended') . '.'];

                    continue;
                }
                if (($action === 'stop' && $stopped) || ($action === 'start' && !$stopped)) {
                    $results[$id] = ['id' => $id, 'address' => $address, 'status' => 'skipped', 'message' => 'Already ' . ($stopped ? 'stopped' : 'running') . '.'];

                    continue;
                }
                if (microtime(true) - $started > 50) {
                    $results[$id] = ['id' => $id, 'address' => $address, 'status' => 'skipped', 'message' => 'Time budget reached — run again for the rest.'];

                    continue;
                }

                $serviceId = $this->serviceFor($id);
                $expiresAt = $serviceId ? ProxTreeProvisioner::cpExpiryString(Service::find($serviceId)) : null;

                try {
                    if (in_array($action, ['suspend', 'unsuspend'], true)) {
                        if (!$this->applyAdminSuspend($client, (string) $id, $action === 'suspend') && $action === 'unsuspend') {
                            $noConfirm[$id] = true;
                        }
                    } else {
                        ProxTreeProvisioner::power($client, $id, $action, $expiresAt);
                    }
                    $results[$id] = ['id' => $id, 'address' => $address, 'status' => 'ok', 'message' => ''];
                } catch (Throwable $e) {
                    $results[$id] = ['id' => $id, 'address' => $address, 'status' => 'failed', 'message' => \Illuminate\Support\Str::limit($e->getMessage(), 160)];
                }
            }
        } finally {
            try {
                $lock->release();
            } catch (Throwable $e) {
            }
        }

        // Confirm against the control plane before calling anything a success.
        $this->loadInstances();
        $after = collect($this->instances)->keyBy('id');
        foreach ($results as $id => &$result) {
            if ($result['status'] !== 'ok') {
                continue;
            }
            if (isset($noConfirm[$id])) {
                $result['message'] = 'Suspension lifted; the proxy stays stopped until its service is active.';

                continue;
            }
            $now = $after->get($id);
            $stoppedNow = $now ? self::isStopped($now) : null;
            if ($stoppedNow === null || $wantStopped !== $stoppedNow) {
                $result['status'] = 'unconfirmed';
                $result['message'] = 'The control plane accepted the command but the state was not confirmed.';
            }
        }
        unset($result);

        $this->bulkResults = array_values($results);
        $counts = array_count_values(array_column($this->bulkResults, 'status'));
        AuditLog::record('proxy.bulk_' . $action, 'proxy', count($ids) . ' selected', ($counts['failed'] ?? 0) > 0 ? 'failed' : 'success', ['counts' => $counts, 'ids' => array_slice($ids, 0, 50)]);
        $this->selected = [];

        Notification::make()->success()->title('Bulk ' . $action . ' finished: ' . ($counts['ok'] ?? 0) . ' confirmed, ' . ($counts['failed'] ?? 0) . ' failed, ' . ($counts['skipped'] ?? 0) . ' skipped.')->send();
    }

    private function client(): ?ControlPlaneClient
    {
        if (!$this->serverId) {
            $this->loadError = 'No ProxTree server is configured yet. Add one under Servers first.';

            return null;
        }

        try {
            return ControlPlaneClient::forServer(Server::findOrFail($this->serverId));
        } catch (Throwable $e) {
            $this->loadError = $e->getMessage();

            return null;
        }
    }

    private function clientOrFail(): ControlPlaneClient
    {
        $client = $this->client();
        abort_unless($client !== null, 404);

        return $client;
    }
}
