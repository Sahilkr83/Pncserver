<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Models\Service;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Paymenter\Extensions\Servers\VirtPanel\Models\Task;
use Paymenter\Extensions\Servers\VirtPanel\Services\MetricsService;
use Paymenter\Extensions\Servers\VirtPanel\Services\ShareService;
use Paymenter\Extensions\Servers\VirtPanel\Services\VmService;

class Overview extends Component
{
    use Concerns\ThrottlesActions;

    public string $vmStatus = 'unknown';

    public float $cpuPercent = 0.0;

    public int $memUsed = 0;

    public int $memTotal = 0;

    public int $diskUsed = 0;

    public int $diskTotal = 0;

    /** True when the used space came from the guest agent (PVE reports 0 for QEMU). */
    public bool $diskKnown = false;

    public int $uptime = 0;

    public bool $agent = false;

    public bool $locked = false;

    public bool $statusError = false;

    public ?string $statusFetchedAt = null;

    public array $sparklineData = [];

    public function mount(Service $service): void
    {
        parent::mount($service);

        if ($this->server->status === 'active') {
            $this->refreshStatus();
            $this->loadSparkline();
        }
    }

    /**
     * Tiny 24h CPU/memory sparkline series for the overview cards.
     */
    public function loadSparkline(): void
    {
        try {
            $points = (new MetricsService($this->server))->rrddata('day');

            $this->sparklineData = [
                'cpu' => collect($points)->map(fn ($p) => [$p['time'] * 1000, $p['cpu']])->values()->all(),
                'mem' => collect($points)->map(fn ($p) => [$p['time'] * 1000, $p['mem'] !== null && !empty($p['maxmem']) ? round($p['mem'] / $p['maxmem'] * 100, 2) : null])->values()->all(),
            ];
        } catch (\Throwable $e) {
            report($e);
            $this->sparklineData = [];
        }
    }

    /**
     * Refresh the live status snapshot (VmService::status is cached 10s).
     * Called on mount and by wire:poll while the server is transitioning.
     */
    public function refreshStatus(): void
    {
        try {
            $status = (new VmService($this->server))->status();

            $this->vmStatus = $status['status'] ?? 'unknown';
            $this->cpuPercent = isset($status['cpu']) ? round((float) $status['cpu'] * 100, 1) : 0.0;
            $this->memUsed = (int) ($status['mem'] ?? 0);
            $this->memTotal = (int) ($status['maxmem'] ?? 0);
            $this->diskUsed = (int) ($status['disk'] ?? 0);
            $this->diskTotal = (int) ($status['maxdisk'] ?? 0);
            $this->diskKnown = $this->diskUsed > 0;

            // QEMU never reports used disk through status/current: ask the guest agent.
            if (($status['status'] ?? '') === 'running') {
                $disk = (new VmService($this->server))->diskUsage();
                if ($disk['known']) {
                    $this->diskUsed = $disk['used'];
                    $this->diskTotal = $disk['total'];
                    $this->diskKnown = true;
                }
            }
            $this->uptime = (int) ($status['uptime'] ?? 0);
            $this->agent = !empty($status['agent']);
            $this->locked = !empty($status['lock']);
            $this->statusError = false;
            $this->statusFetchedAt = now()->toDateTimeString();

            // Pick up flips (e.g. installing -> active) and finish any recorded tasks.
            $this->server->refresh();
            $this->syncRunningTasks();
        } catch (\Throwable $e) {
            report($e);
            $this->statusError = true;
        }
    }

    /**
     * Refresh the connection card from the live guest (QEMU agent network
     * interfaces, falling back to the local assignment snapshot). A VM that
     * names its own interfaces or picks up DHCP after a reboot reports the
     * truth here instead of the panel showing stale "disconnected" data.
     */
    #[Computed]
    public function guestIps(): array
    {
        try {
            $interfaces = (new VmService($this->server))->guestIps();

            $addresses = collect($interfaces)->flatMap(fn ($iface) => collect($iface['addresses'] ?? [])
                ->filter(fn ($ip) => in_array($ip['type'], ['ipv4', 'ipv6'], true) && $ip['address'] !== ''))
                // Drop loopback and link-local addresses (127.0.0.0/8, ::1,
                // 169.254.0.0/16, fe80::/10) — the QEMU agent reports the guest's
                // own loopback first, which is useless as a connection address.
                ->reject(fn ($ip) => self::isUnusableGuestIp($ip['address']))
                ->unique('address')
                ->values()
                ->all();

            if ($addresses !== []) {
                return $addresses;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return collect($this->server->ips ?? [])
            ->map(fn ($ip) => ['address' => $ip['address'], 'type' => $ip['type'] ?? 'ipv4', 'prefix' => null])
            ->all();
    }

    /**
     * Loopback / link-local addresses are never a usable connection endpoint.
     */
    protected static function isUnusableGuestIp(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return str_starts_with($address, '127.')
                || str_starts_with($address, '169.254.')
                || $address === '0.0.0.0';
        }

        $lower = strtolower($address);

        return $lower === '::1' || str_starts_with($lower, 'fe80:');
    }

    /**
     * Fire-and-record a power action; completion is tracked on the tasks list.
     */
    public function power(string $action): void
    {
        $this->requirePermission('power');

        if (!in_array($action, VmService::POWER_ACTIONS, true)) {
            throw new DisplayException('Unknown power action.');
        }

        if (!$this->server->cluster->feature(self::powerFeatureKey($action))) {
            throw new DisplayException('This power action is disabled for this server.');
        }

        // DDoS auto-protect keeps the VM offline until the hold ends — the customer
        // must not be able to boot or reset it past the hold.
        if ($this->server->isUnderDdosHold() && in_array($action, ['start', 'reboot', 'reset'], true) && $this->server->meta('ddos_action') === 'stop') {
            throw new DisplayException(__('virtpanel::virtpanel.ddos_power_blocked'));
        }

        $key = 'virtpanel-power:' . auth()->id() . ':' . $this->server->id;

        [$max, $decay] = $this->rateLimitBudget('general', 1, 10);

        if ($max > 0) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new DisplayException('Please wait ' . RateLimiter::availableIn($key) . ' seconds before sending another power command.');
            }

            RateLimiter::hit($key, $decay);
        }

        try {
            (new VmService($this->server))->powerAsync($action);
        } catch (\Throwable $e) {
            $this->fail($e, __('virtpanel::virtpanel.action_' . $action) . ' the server');
        }

        $this->notify(__('virtpanel::virtpanel.power_sent', ['action' => __('virtpanel::virtpanel.action_' . $action)]));
        $this->refreshStatus();
    }

    /**
     * True while the VM is mid-transition (locked by PVE or a recorded task
     * still running) — the view enables polling only in this state.
     */
    #[Computed]
    public function transitioning(): bool
    {
        return $this->locked || $this->server->tasks()->where('status', 'running')->exists();
    }

    #[Computed]
    public function recentTasks(): Collection
    {
        return $this->server->tasks()->latest('id')->limit(5)->get();
    }

    /**
     * Per-action feature toggles resolved from the cluster.
     */
    #[Computed]
    public function powerFeatures(): array
    {
        $cluster = $this->server->cluster;

        // A shared user without the "power" tick sees no power buttons at all.
        $allowed = ShareService::can($this->service, auth()->user(), 'power');

        return collect(VmService::POWER_ACTIONS)
            ->mapWithKeys(fn (string $action) => [$action => $allowed && $cluster->feature(self::powerFeatureKey($action))])
            ->all();
    }

    /**
     * Canonical Cluster::FEATURES key for a power action. There is no separate
     * `power_shutdown` toggle — `power_stop` ("Stop / shutdown") gates both the
     * graceful shutdown and the force stop.
     */
    private static function powerFeatureKey(string $action): string
    {
        return $action === 'shutdown' ? 'power_stop' : 'power_' . $action;
    }

    protected function syncRunningTasks(): void
    {
        $vm = new VmService($this->server);

        $this->server->tasks()->where('status', 'running')->latest('id')->limit(10)->get()
            ->each(fn (Task $task) => $vm->syncTask($task));
    }

    public function render()
    {
        return $this->page('overview', __('virtpanel::virtpanel.overview'));
    }
}
