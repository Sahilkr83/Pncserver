<?php

namespace Paymenter\Extensions\Servers\ProxTree\Livewire\Service;

use App\Exceptions\DisplayException;
use App\Livewire\Component;
use App\Models\Service;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Paymenter\Extensions\Servers\ProxTree\Services\IpPools;
use Paymenter\Extensions\Servers\ProxTree\Services\Notifier;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxyTester;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeCache;
use Throwable;

class Index extends Component
{
    #[Locked]
    public int $serviceId;

    #[Locked]
    public array $instances = [];

    #[Locked]
    public array $liveStatus = [];

    #[Locked]
    public array $pendingRotations = [];

    /** @var array<string, array{ok: bool, message: string, at: string}> last test result per instance id */
    #[Locked]
    public array $testResults = [];

    public const PAGE_SIZE = 12;

    private const BULK_MAX = 50;

    private const BULK_RESET_MAX = 10;

    private const BULK_ROTATE_MAX = 20;

    public string $search = '';

    public string $stateFilter = 'all';

    public int $page = 1;

    /** @var list<string> ticked instance ids — always re-validated against the owned instances */
    public array $selected = [];

    /** @var list<array<string, string>> */
    #[Locked]
    public array $bulkResults = [];

    #[Locked]
    public ?string $lastBulkAction = null;

    public ?string $rotationFormFor = null;

    public string $rotationReason = '';

    /**
     * Inline success notice. Some themes do not render Livewire notification
     * toasts, so the outcome of an action is also stated in the page itself.
     */
    #[Locked]
    public ?string $flash = null;

    public function mount(Service $service): void
    {
        if ($service->user_id !== auth()->id() || $service->product?->server?->extension !== 'ProxTree') {
            abort(404);
        }

        $this->serviceId = $service->id;
        $this->instances = ProxTreeProvisioner::instances($service);

        // Reconcile with the control plane on every mount so the page always
        // reflects reality. Without this, an admin-accepted IP rotation is only
        // picked up if this browser session happened to observe the request go
        // pending — a reload (or a different device) would show the old binding
        // indefinitely. Credentials are untouched by the sync: the rotation
        // keeps the same username/password and only moves ip:port.
        $this->reconcileWithControlPlane();

        $this->loadRemoteState();
    }

    /**
     * wire:poll.15s — refresh live status and the pending-rotation set.
     * Skips rendering when nothing changed.
     */
    public function poll(): void
    {
        // Pick up start/stop done elsewhere (admin, billing suspend).
        $this->reconcileWithControlPlane();

        $before = [$this->liveStatus, $this->pendingRotations, $this->instances];

        $this->loadRemoteState(detectResolved: true);

        if ($before === [$this->liveStatus, $this->pendingRotations, $this->instances]) {
            $this->skipRender();
        }
    }

    /**
     * Reset the credentials of one instance — reflects only the confirmed
     * control-plane response (the old pair dies the moment the call returns 200).
     *
     * @throws DisplayException
     */
    public function resetCredentials(string $instanceId): void
    {
        $this->flash = null;
        $service = $this->service();
        $this->guardInstance($instanceId);
        $this->throttle('proxtree-reset:' . $service->id, 5, 'credential resets');

        try {
            ProxTreeProvisioner::resetCredentials($service, $instanceId);
        } catch (ControlPlaneException $e) {
            throw new DisplayException('Could not reset credentials: ' . $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            throw new DisplayException('Could not reset credentials right now, please try again shortly.');
        }

        $this->instances = ProxTreeProvisioner::instances($service->refresh());
        $this->flash = 'Credentials updated — the new username and password are live now and the previous ones no longer work.';
        $this->notify('Credentials reset — the previous login stopped working immediately.');
    }

    /**
     * Test one of the customer's proxies: port reachable + a request through it.
     * Read-only; rate limited because it makes outbound connections.
     *
     * @throws DisplayException
     */
    public function testProxy(string $instanceId): void
    {
        $this->flash = null;
        $service = $this->service();
        $this->guardInstance($instanceId);
        $this->throttle('proxtree-test:' . $service->id, 12, 'proxy tests');

        $instance = collect($this->instances)->firstWhere('id', $instanceId) ?? [];
        $settings = Notifier::settingsFor($service->product->server);

        try {
            $result = ProxyTester::run(
                (string) ($instance['ip'] ?? ''),
                (int) ($instance['port'] ?? 0),
                array_values((array) ($instance['protocols'] ?? [])),
                (string) ($instance['username'] ?? ''),
                (string) ($instance['password'] ?? ''),
                (string) ($settings['proxy_test_url'] ?? ''),
            );
        } catch (Throwable $e) {
            report($e);

            throw new DisplayException('Could not run the test right now, please try again shortly.');
        }

        $this->testResults[$instanceId] = [
            'ok' => $result['ok'],
            'message' => $result['message'],
            'at' => now()->format('H:i:s'),
        ];
    }

    /**
     * Start, stop or restart one of the customer's proxies.
     *
     * Only while the service is active: a service suspended for billing or by an
     * admin must not be switched back on by the customer.
     *
     * @throws DisplayException
     */
    public function powerAction(string $instanceId, string $action): void
    {
        $this->flash = null;
        $service = $this->service();
        $this->guardInstance($instanceId);

        if (!in_array($action, ['start', 'stop', 'restart'], true)) {
            throw new DisplayException('Unknown action.');
        }
        if ($service->status !== Service::STATUS_ACTIVE) {
            throw new DisplayException('Proxy controls are only available while the service is active.');
        }
        if ($action !== 'stop' && ProxTreeProvisioner::isAdminSuspended($service, $instanceId)) {
            throw new DisplayException('This proxy was suspended by the administrator and cannot be started from here. Please contact support.');
        }
        $this->throttle('proxtree-power:' . $service->id, 20, 'start/stop requests');

        try {
            ProxTreeProvisioner::power(
                ProxTreeProvisioner::clientFor($service),
                $instanceId,
                $action,
                ProxTreeProvisioner::cpExpiryString($service),
            );
        } catch (ControlPlaneException $e) {
            // A failed restart may have left the proxy stopped — show the real state.
            $this->refreshAfterPower($service);

            throw new DisplayException('Could not ' . $action . ' the proxy: ' . $e->getMessage() . ($action === 'restart' ? ' It may now be stopped — use Start to bring it back.' : ''));
        } catch (Throwable $e) {
            report($e);
            $this->refreshAfterPower($service);

            throw new DisplayException('Could not ' . $action . ' the proxy right now, please try again shortly.');
        }

        $this->refreshAfterPower($service);

        $ip = collect($this->instances)->firstWhere('id', $instanceId)['ip'] ?? '';
        $this->flash = match ($action) {
            'start' => 'Proxy ' . $ip . ' started.',
            'stop' => 'Proxy ' . $ip . ' stopped — it will refuse connections until you start it again.',
            default => 'Proxy ' . $ip . ' restarted.',
        };
        $this->notify($this->flash);
    }

    private function refreshAfterPower(Service $service): void
    {
        foreach ($this->instances as $instance) {
            SafeCache::forget('proxtree_status_' . $instance['id']);
        }

        try {
            $this->instances = ProxTreeProvisioner::syncInstancesFromControlPlane($service->refresh());
        } catch (Throwable $e) {
            // keep stored values
        }

        $this->loadRemoteState();
    }

    /**
     * Download every instance as a proxy list (txt = ip:port:user:pass,
     * uri = proto://user:pass@ip:port, csv). Reads the stored instances fresh
     * from the database, never from client-supplied state.
     *
     * @throws DisplayException
     */
    public function export(string $format): StreamedResponse
    {
        $service = $this->service();

        if (!in_array($format, ['txt', 'uri', 'csv'], true)) {
            throw new DisplayException('Unknown export format.');
        }
        if ($service->status !== Service::STATUS_ACTIVE) {
            throw new DisplayException('Export is only available while the service is active.');
        }

        $instances = ProxTreeProvisioner::instances($service);
        if ($instances === []) {
            throw new DisplayException('There are no proxies to export yet.');
        }

        $content = ProxTreeProvisioner::exportInstances($instances, $format);
        $filename = 'proxies-service-' . $service->id . ($format === 'csv' ? '.csv' : '.txt');

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, $filename, [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'text/plain; charset=UTF-8',
        ]);
    }

    /**
     * File an IP-rotation request for one instance.
     *
     * @throws DisplayException
     */
    public function requestRotation(): void
    {
        $this->flash = null;
        $service = $this->service();
        $instanceId = $this->rotationFormFor;
        $this->guardInstance($instanceId);

        $this->validate([
            'rotationReason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($blocked = ProxTreeProvisioner::rotationAllowance($service, $instanceId)) {
            throw new DisplayException($blocked);
        }
        $this->throttle('proxtree-rotation:' . $service->id, 10, 'rotation requests');

        $created = [];
        try {
            $created = ProxTreeProvisioner::requestRotation($service, $instanceId, trim($this->rotationReason) !== '' ? trim($this->rotationReason) : null);
        } catch (ControlPlaneException $e) {
            if ($e->isRotationPending()) {
                throw new DisplayException('A rotation request is already pending for this proxy.');
            }
            throw new DisplayException('Could not request a rotation: ' . $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            throw new DisplayException('Could not request a rotation right now, please try again shortly.');
        }

        ProxTreeProvisioner::recordRotation($service, $instanceId);

        $this->rotationFormFor = null;
        $this->rotationReason = '';

        // Plans with rotation_policy = auto: accept right away. If that fails
        // the request simply stays pending (MonitorJob retries it / alerts an admin).
        if (ProxTreeProvisioner::planConfig($service->product)['rotation_policy'] === 'auto') {
            $old = collect($this->instances)->firstWhere('id', $instanceId);
            $idsBefore = array_column($this->instances, 'id');

            try {
                if ($mode = ProxTreeProvisioner::autoAcceptRotation($service, $instanceId, $created)) {
                    SafeCache::forget('proxtree_pending_rotations_srv_' . $service->product->server_id);
                    $this->instances = ProxTreeProvisioner::syncInstancesFromControlPlane($service->refresh());
                    $new = collect($this->instances)->firstWhere('id', $instanceId)
                        ?? collect($this->instances)->first(fn ($i) => !in_array($i['id'] ?? '', $idsBefore, true))
                        ?? (count($this->instances) === 1 ? array_values($this->instances)[0] : null);
                    $binding = ($new['ip'] ?? '') . ':' . ($new['port'] ?? '');

                    $this->flash = (($old['ip'] ?? null) !== ($new['ip'] ?? null) || ($old['port'] ?? null) !== ($new['port'] ?? null))
                        ? 'Your proxy was rotated to ' . $binding . '. ' . ($mode === 'pinned' ? 'Your username and password were regenerated — see them in the list below.' : 'The username and password did not change.')
                        : 'Rotation completed.';
                    $this->loadRemoteState();
                    $this->notify($this->flash);

                    return;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->flash = 'Rotation requested — an admin will review it shortly. You will see the new IP here once it is accepted.';
        $this->loadRemoteState();
        $this->notify('Rotation requested — an admin will review it shortly.');
    }

    public function setFilter(string $filter): void
    {
        $this->stateFilter = in_array($filter, ['all', 'running', 'stopped'], true) ? $filter : 'all';
        $this->page = 1;
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    public function gotoPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function selectAllFiltered(): void
    {
        $this->selected = array_slice(array_column($this->filteredInstances(), 'id'), 0, self::BULK_MAX);
    }

    /**
     * Start / stop / restart every ticked proxy of THIS service.
     *
     * Ownership: ids are intersected with the instances stored for the
     * authenticated user's own service; anything else is dropped silently.
     * One bulk run at a time per service; success is only reported after the
     * control plane's state was read back.
     *
     * @throws DisplayException
     */
    public function bulkPower(string $action): void
    {
        $this->flash = null;
        $this->bulkResults = [];
        $service = $this->service();

        if (!in_array($action, ['start', 'stop', 'restart'], true)) {
            throw new DisplayException('Unknown action.');
        }
        if ($service->status !== Service::STATUS_ACTIVE) {
            throw new DisplayException('Proxy controls are only available while the service is active.');
        }

        $ids = $this->ownedSelection(self::BULK_MAX);
        $this->throttle('proxtree-bulk:' . $service->id, 6, 'bulk actions');

        $lock = Cache::lock('proxtree-bulk-' . $service->id, 120);
        if (!$lock->get()) {
            throw new DisplayException('Another bulk action for this service is still running. Please wait a moment.');
        }

        $adminSuspended = ProxTreeProvisioner::adminSuspendedIds($service);
        $stoppedBefore = collect($this->instances)->mapWithKeys(fn ($i) => [$i['id'] => ProxTreeProvisioner::isStoppedInstance($i)])->all();
        $address = collect($this->instances)->mapWithKeys(fn ($i) => [$i['id'] => ($i['ip'] ?? '?') . ':' . ($i['port'] ?? '?')])->all();
        $started = microtime(true);
        $results = [];

        try {
            $client = ProxTreeProvisioner::clientFor($service);

            foreach ($ids as $id) {
                $stopped = $stoppedBefore[$id] ?? false;
                if ($action !== 'stop' && in_array($id, $adminSuspended, true)) {
                    $results[$id] = ['id' => $id, 'address' => $address[$id], 'status' => 'skipped', 'message' => 'Suspended by the administrator.'];

                    continue;
                }
                if (($action === 'stop' && $stopped) || ($action === 'start' && !$stopped)) {
                    $results[$id] = ['id' => $id, 'address' => $address[$id], 'status' => 'skipped', 'message' => 'Already ' . ($stopped ? 'stopped' : 'running') . '.'];

                    continue;
                }
                if (microtime(true) - $started > 40) {
                    $results[$id] = ['id' => $id, 'address' => $address[$id], 'status' => 'skipped', 'message' => 'Not attempted (time limit) — retry the remaining ones.'];

                    continue;
                }

                try {
                    ProxTreeProvisioner::power($client, $id, $action, ProxTreeProvisioner::cpExpiryString($service));
                    $results[$id] = ['id' => $id, 'address' => $address[$id], 'status' => 'ok', 'message' => ''];
                } catch (ControlPlaneException $e) {
                    $results[$id] = ['id' => $id, 'address' => $address[$id], 'status' => 'failed', 'message' => $e->getMessage()];
                } catch (Throwable $e) {
                    report($e);
                    $results[$id] = ['id' => $id, 'address' => $address[$id], 'status' => 'failed', 'message' => 'Unexpected error, please retry.'];
                }
            }
        } catch (Throwable $e) {
            report($e);
            foreach ($ids as $id) {
                $results[$id] ??= ['id' => $id, 'address' => $address[$id], 'status' => 'failed', 'message' => 'Control plane unavailable.'];
            }
        } finally {
            try {
                $lock->release();
            } catch (Throwable $e) {
            }
        }

        // Read the real state back before calling anything a success.
        foreach ($this->instances as $instance) {
            SafeCache::forget('proxtree_status_' . $instance['id']);
        }
        $confirmed = false;
        try {
            $this->instances = ProxTreeProvisioner::syncInstancesFromControlPlane($service->refresh());
            $confirmed = true;
        } catch (Throwable $e) {
            // keep stored values; nothing can be confirmed
        }
        $now = collect($this->instances)->keyBy('id');
        foreach ($results as $id => &$result) {
            if ($result['status'] !== 'ok') {
                continue;
            }
            $instance = $now->get($id);
            if (!$confirmed || !$instance || ($action === 'stop') !== ProxTreeProvisioner::isStoppedInstance($instance)) {
                $result['status'] = 'unconfirmed';
                $result['message'] = 'The command was accepted but the new state could not be confirmed yet.';
            }
        }
        unset($result);

        $this->finishBulk($results, $action, ['start' => 'started', 'stop' => 'stopped', 'restart' => 'restarted'][$action]);
        $this->loadRemoteState();
    }

    /**
     * Reset credentials for the ticked proxies (max 10 per run). Each proxy is
     * still subject to the normal 5-per-10-minutes reset limit of the service.
     *
     * @throws DisplayException
     */
    public function bulkResetCredentials(): void
    {
        $this->flash = null;
        $this->bulkResults = [];
        $service = $this->service();

        if ($service->status !== Service::STATUS_ACTIVE) {
            throw new DisplayException('Credential resets are only available while the service is active.');
        }

        $ids = $this->ownedSelection(self::BULK_RESET_MAX);

        $lock = Cache::lock('proxtree-bulk-' . $service->id, 120);
        if (!$lock->get()) {
            throw new DisplayException('Another bulk action for this service is still running. Please wait a moment.');
        }

        $address = collect($this->instances)->mapWithKeys(fn ($i) => [$i['id'] => ($i['ip'] ?? '?') . ':' . ($i['port'] ?? '?')])->all();
        $results = [];

        try {
            foreach ($ids as $id) {
                try {
                    $this->throttle('proxtree-reset:' . $service->id, 5, 'credential resets');
                    ProxTreeProvisioner::resetCredentials($service, $id);
                    $results[$id] = ['id' => $id, 'address' => $address[$id], 'status' => 'ok', 'message' => ''];
                } catch (DisplayException $e) {
                    $results[$id] = ['id' => $id, 'address' => $address[$id], 'status' => 'skipped', 'message' => $e->getMessage()];
                } catch (ControlPlaneException $e) {
                    $results[$id] = ['id' => $id, 'address' => $address[$id], 'status' => 'failed', 'message' => $e->getMessage()];
                } catch (Throwable $e) {
                    report($e);
                    $results[$id] = ['id' => $id, 'address' => $address[$id], 'status' => 'failed', 'message' => 'Unexpected error, please retry.'];
                }
            }
        } finally {
            try {
                $lock->release();
            } catch (Throwable $e) {
            }
        }

        // resetCredentials() only returns after the control plane answered 200 and
        // the new pair is stored; reload what is stored now.
        $this->instances = ProxTreeProvisioner::instances($service->refresh());
        $this->finishBulk($results, 'reset', 'had their credentials reset — download the proxy list again');
    }

    /**
     * Request (or, on "auto" plans, perform) an IP rotation for every ticked proxy.
     * Each proxy keeps its own cooldown / monthly limit; one that is blocked or already
     * pending is skipped and reported, the rest still go through.
     *
     * @throws DisplayException
     */
    public function bulkRequestRotation(): void
    {
        $this->flash = null;
        $this->bulkResults = [];
        $service = $this->service();

        if ($service->status !== Service::STATUS_ACTIVE) {
            throw new DisplayException('IP rotation is only available while the service is active.');
        }

        $policy = ProxTreeProvisioner::planConfig($service->product)['rotation_policy'];
        if ($policy === 'disabled') {
            throw new DisplayException('IP rotation is not available for this plan.');
        }

        $this->validate([
            'rotationReason' => ['nullable', 'string', 'max:500'],
        ]);

        $ids = $this->ownedSelection(self::BULK_ROTATE_MAX);
        $this->throttle('proxtree-rotation-bulk:' . $service->id, 6, 'bulk rotation requests');

        $lock = Cache::lock('proxtree-bulk-' . $service->id, 120);
        if (!$lock->get()) {
            throw new DisplayException('Another bulk action for this service is still running. Please wait a moment.');
        }

        $reason = trim($this->rotationReason) !== '' ? trim($this->rotationReason) : null;
        $address = collect($this->instances)->mapWithKeys(fn ($i) => [$i['id'] => ($i['ip'] ?? '?') . ':' . ($i['port'] ?? '?')])->all();
        $started = microtime(true);
        $results = [];

        try {
            foreach ($ids as $id) {
                $row = fn (string $status, string $message) => ['id' => $id, 'address' => $address[$id] ?? '?', 'status' => $status, 'message' => $message];

                if (microtime(true) - $started > 45) {
                    $results[$id] = $row('skipped', 'Not attempted (time limit) — retry the remaining ones.');

                    continue;
                }
                if (!empty($this->pendingRotations[$id])) {
                    $results[$id] = $row('skipped', 'Already pending — an admin will review it.');

                    continue;
                }
                if ($blocked = ProxTreeProvisioner::rotationAllowance($service, $id)) {
                    $results[$id] = $row('skipped', $blocked);

                    continue;
                }

                $created = [];
                try {
                    $created = ProxTreeProvisioner::requestRotation($service, $id, $reason);
                    ProxTreeProvisioner::recordRotation($service, $id);
                } catch (ControlPlaneException $e) {
                    $results[$id] = $e->isRotationPending()
                        ? $row('skipped', 'Already pending — an admin will review it.')
                        : $row('failed', $e->getMessage());

                    continue;
                } catch (Throwable $e) {
                    report($e);
                    $results[$id] = $row('failed', 'Unexpected error, please retry.');

                    continue;
                }

                // Plans with rotation_policy = auto: accept right away. If that fails the
                // request simply stays pending (MonitorJob retries it / alerts an admin).
                if ($policy === 'auto') {
                    try {
                        if ($mode = ProxTreeProvisioner::autoAcceptRotation($service, $id, $created)) {
                            $results[$id] = $row('ok', $mode === 'pinned'
                                ? 'Rotated — the new IP is in your proxy list. Username and password were regenerated, download the list again.'
                                : 'Rotated — the new IP is in your proxy list. Username and password did not change.');

                            continue;
                        }
                    } catch (Throwable $e) {
                        report($e);
                    }

                    $results[$id] = $row('ok', 'Requested — the automatic rotation did not finish, an admin will review it.');

                    continue;
                }

                $results[$id] = $row('ok', 'Requested — an admin will review it shortly.');
            }
        } finally {
            try {
                $lock->release();
            } catch (Throwable $e) {
            }
        }

        SafeCache::forget('proxtree_pending_rotations_srv_' . $service->product->server_id);
        try {
            $this->instances = ProxTreeProvisioner::syncInstancesFromControlPlane($service->refresh());
        } catch (Throwable $e) {
            report($e);
            $this->instances = ProxTreeProvisioner::instances($service->refresh());
        }
        $this->loadRemoteState();
        $this->rotationReason = '';
        $this->finishBulk($results, 'rotate', 'were rotated or sent for admin review');
    }

    /**
     * Re-run the last bulk action on the proxies that failed or were skipped.
     *
     * @throws DisplayException
     */
    public function retryBulk(): void
    {
        $retry = array_column(array_filter($this->bulkResults, fn ($r) => in_array($r['status'], ['failed', 'skipped', 'unconfirmed'], true) && !str_starts_with($r['message'], 'Already')), 'id');
        if ($retry === [] || !in_array($this->lastBulkAction, ['start', 'stop', 'restart', 'reset', 'rotate'], true)) {
            throw new DisplayException('Nothing to retry.');
        }

        $this->selected = array_values($retry);
        match ($this->lastBulkAction) {
            'reset' => $this->bulkResetCredentials(),
            'rotate' => $this->bulkRequestRotation(),
            default => $this->bulkPower($this->lastBulkAction),
        };
    }

    /**
     * @param  array<string, array<string, string>>  $results
     */
    private function finishBulk(array $results, string $action, string $verb): void
    {
        $this->bulkResults = array_values($results);
        $this->lastBulkAction = $action;
        $this->selected = [];

        $counts = array_count_values(array_column($this->bulkResults, 'status'));
        $this->flash = ($counts['ok'] ?? 0) . ' proxy(ies) ' . $verb . '. '
            . ($counts['failed'] ?? 0) . ' failed, ' . ($counts['unconfirmed'] ?? 0) . ' unconfirmed, ' . ($counts['skipped'] ?? 0) . ' skipped.';
        $this->notify($this->flash, ($counts['failed'] ?? 0) > 0 ? 'error' : 'success');
    }

    /**
     * Ticked ids that really belong to this service (browser input is never trusted).
     *
     * @return list<string>
     *
     * @throws DisplayException
     */
    private function ownedSelection(int $max): array
    {
        $owned = array_column(ProxTreeProvisioner::instances($this->service()), 'id');
        $ids = array_values(array_intersect(array_values(array_unique(array_map('strval', $this->selected))), $owned));

        if ($ids === []) {
            throw new DisplayException('Select at least one proxy first.');
        }
        if (count($ids) > $max) {
            throw new DisplayException('You can act on at most ' . $max . ' proxies at once for this action.');
        }

        return $ids;
    }

    /**
     * @return list<array<string, mixed>> instances after search + state filter, in display order
     */
    private function filteredInstances(): array
    {
        $needle = strtolower(trim($this->search));

        return array_values(array_filter(IpPools::sortInstances($this->instances), function ($instance) use ($needle) {
            $stopped = ProxTreeProvisioner::isStoppedInstance($instance);
            if (($this->stateFilter === 'running' && $stopped) || ($this->stateFilter === 'stopped' && !$stopped)) {
                return false;
            }

            return $needle === '' || str_contains(strtolower(($instance['ip'] ?? '') . ':' . ($instance['port'] ?? '') . ' ' . implode(' ', (array) ($instance['protocols'] ?? []))), $needle);
        }));
    }

    public function render()
    {
        $service = Service::with('product', 'properties')->find($this->serviceId);
        $rotationPolicy = ProxTreeProvisioner::planConfig($service->product)['rotation_policy'];

        $rotationBlocked = [];
        if ($rotationPolicy !== 'disabled') {
            foreach ($this->instances as $instance) {
                $id = $instance['id'] ?? null;
                if ($id && ($message = ProxTreeProvisioner::rotationAllowance($service, $id))) {
                    $rotationBlocked[$id] = $message;
                }
            }
        }

        $filtered = $this->filteredInstances();
        $pages = max(1, (int) ceil(count($filtered) / self::PAGE_SIZE));
        $page = min(max(1, $this->page), $pages);

        return view('proxtree::livewire.service.index', [
            'view' => [
                'rows' => array_slice($filtered, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
                'total' => count($filtered),
                'pages' => $pages,
                'page' => $page,
            ],
            'service' => $service,
            'rotationPolicy' => $rotationPolicy,
            'rotationBlocked' => $rotationBlocked,
            'adminSuspended' => ProxTreeProvisioner::adminSuspendedIds($service),
        ])->layoutData([
            'title' => 'Proxy Dashboard',
            'sidebar' => true,
        ]);
    }

    /**
     * Re-fetch the service and re-check ownership (route-model binding is not authorization).
     */
    private function service(): Service
    {
        $service = Service::with('product.server', 'properties')->findOrFail($this->serviceId);

        if ($service->user_id !== auth()->id()) {
            abort(404);
        }

        return $service;
    }

    /**
     * Allow $max actions per 10 minutes per key.
     *
     * @throws DisplayException when the limit is hit
     */
    private function throttle(string $key, int $max, string $what): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

            throw new DisplayException('Too many ' . $what . '. Please wait about ' . $minutes . ' minute(s) and try again.');
        }

        RateLimiter::hit($key, 600);
    }

    /**
     * @throws DisplayException when the instance does not belong to this service
     */
    private function guardInstance(?string $instanceId): void
    {
        if (!$instanceId || !in_array($instanceId, array_column($this->instances, 'id'), true)) {
            throw new DisplayException('Unknown proxy instance.');
        }
    }

    /**
     * Pull the authoritative binding for this service's instances. Best-effort:
     * a control-plane outage must never break the page.
     */
    private function reconcileWithControlPlane(): void
    {
        if ($this->instances === []) {
            return;
        }

        try {
            $this->instances = ProxTreeProvisioner::syncInstancesFromControlPlane($this->service());
        } catch (Throwable $e) {
            // keep the stored values; loadRemoteState reports live status
        }
    }

    private function loadRemoteState(bool $detectResolved = false): void
    {
        $service = Service::with('product.server')->find($this->serviceId);

        try {
            $client = ProxTreeProvisioner::clientFor($service);
        } catch (Throwable $e) {
            $this->liveStatus = collect($this->instances)->mapWithKeys(fn ($instance) => [$instance['id'] => ['available' => false]])->all();
            $this->pendingRotations = [];

            return;
        }

        $status = [];
        foreach ($this->instances as $instance) {
            $id = $instance['id'];
            $status[$id] = SafeCache::remember('proxtree_status_' . $id, 15, function () use ($client, $id) {
                try {
                    $response = $client->proxyStatus($id);
                    $live = $response['live'] ?? null;

                    if (is_array($live) && ($live['reachable'] ?? false) && is_array($live['instance'] ?? null)) {
                        return [
                            'available' => true,
                            'uptime' => $live['instance']['uptime_seconds'] ?? null,
                            'conns' => $live['instance']['active_conns'] ?? null,
                            'bytes_in' => $live['instance']['bytes_in'] ?? null,
                            'bytes_out' => $live['instance']['bytes_out'] ?? null,
                        ];
                    }

                    return ['available' => false];
                } catch (Throwable $e) {
                    return ['available' => false];
                }
            });
        }
        $this->liveStatus = $status;

        // Keyed per control-plane server, not per service: the pending list is global,
        // so every customer page reuses one cached call instead of making its own.
        $rotations = SafeCache::remember('proxtree_pending_rotations_srv_' . $service->product->server_id, 15, function () use ($client) {
            try {
                return $client->rotations('pending')['rotations'] ?? [];
            } catch (Throwable $e) {
                return [];
            }
        });

        $fresh = collect($rotations)
            ->whereIn('proxy_instance_id', array_column($this->instances, 'id'))
            ->keyBy('proxy_instance_id')
            ->all();

        if ($detectResolved) {
            $this->detectResolvedRotations($fresh);
        }

        $this->pendingRotations = $fresh;
    }

    /**
     * A pending rotation vanished: it was resolved. Sync the stored binding
     * from the control plane (backend-verified) and tell the user the outcome.
     */
    private function detectResolvedRotations(array $fresh): void
    {
        $resolved = array_diff_key($this->pendingRotations, $fresh);
        if ($resolved === []) {
            return;
        }

        $before = collect($this->instances)->keyBy('id');

        try {
            $synced = ProxTreeProvisioner::syncInstancesFromControlPlane($this->service());
        } catch (Throwable $e) {
            return;
        }

        $after = collect($synced)->keyBy('id');

        foreach (array_keys($resolved) as $instanceId) {
            $old = $before->get($instanceId);
            $new = $after->get($instanceId);

            if ($old && $new && (($old['ip'] ?? null) !== ($new['ip'] ?? null) || ($old['port'] ?? null) !== ($new['port'] ?? null))) {
                $this->notify('Your proxy was rotated to ' . ($new['ip'] ?? '') . ':' . ($new['port'] ?? '') . '.');
            } elseif ($old) {
                $this->notify('A rotation request for ' . ($old['ip'] ?? '') . ':' . ($old['port'] ?? '') . ' was closed without an IP change.', 'error');
            }
        }

        $this->instances = $synced;
    }
}
