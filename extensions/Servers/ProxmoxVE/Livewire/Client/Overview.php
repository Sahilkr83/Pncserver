<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Models\Service;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Task;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\MetricsService;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\VmService;

class Overview extends Component
{
    public string $vmStatus = 'unknown';

    public float $cpuPercent = 0.0;

    public int $memUsed = 0;

    public int $memTotal = 0;

    public int $diskUsed = 0;

    public int $diskTotal = 0;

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
     * Fire-and-record a power action; completion is tracked on the tasks list.
     */
    public function power(string $action): void
    {
        if (!in_array($action, VmService::POWER_ACTIONS, true)) {
            throw new DisplayException('Unknown power action.');
        }

        if (!$this->server->cluster->feature(self::powerFeatureKey($action))) {
            throw new DisplayException('This power action is disabled for this server.');
        }

        $key = 'proxmoxve-power:' . auth()->id() . ':' . $this->server->id;

        if (RateLimiter::tooManyAttempts($key, 1)) {
            throw new DisplayException('Please wait ' . RateLimiter::availableIn($key) . ' seconds before sending another power command.');
        }

        RateLimiter::hit($key, 10);

        try {
            (new VmService($this->server))->powerAsync($action);
        } catch (\Throwable $e) {
            $this->fail($e, __('proxmoxve::proxmoxve.action_' . $action) . ' the server');
        }

        $this->notify(__('proxmoxve::proxmoxve.power_sent', ['action' => __('proxmoxve::proxmoxve.action_' . $action)]));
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

        return collect(VmService::POWER_ACTIONS)
            ->mapWithKeys(fn (string $action) => [$action => $cluster->feature(self::powerFeatureKey($action))])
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
        return $this->page('overview', __('proxmoxve::proxmoxve.overview'));
    }
}
