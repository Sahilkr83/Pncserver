<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Models\Service;
use Exception;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\VirtPanel\Jobs\ReinstallServerJob;
use Paymenter\Extensions\Servers\VirtPanel\Models\Template;
use Paymenter\Extensions\Servers\VirtPanel\Services\VmService;

class Reinstall extends Component
{
    protected const PERMISSION = 'reinstall';

    use Concerns\ThrottlesActions;

    /** Wizard step shown while a reinstall marker exists in cache.
     * Locked — startReinstall() uses it as the re-entry guard. */
    #[Locked]
    public bool $reinstalling = false;

    public string $progressStep = 'queued';

    public ?string $progressError = null;

    /** One-time password reveal (flash-only, never persisted). */
    public ?string $newPassword = null;

    // Locked — startReinstall() derives the allowed template ids from this
    // list, so the client must not be able to inject foreign template ids.
    #[Locked]
    public array $templates = [];

    public ?int $templateId = null;

    #[Locked]
    public int $currentDiskGb = 0;

    public string $hostname = '';

    public string $hostnameConfirm = '';

    /** Ordered progress stages rendered as steps. */
    public const STEPS = ['stopping', 'destroying', 'cloning', 'configuring', 'starting'];

    public function mount(Service $service): void
    {
        parent::mount($service);

        if (!$this->server->cluster->feature('reinstall')) {
            abort(404);
        }

        $this->hostname = $this->server->hostname;
        $this->currentDiskGb = $this->detectDiskGb();

        $this->templates = Template::where('cluster_id', $this->server->cluster_id)
            ->where('enabled', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Template $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'description' => $template->description,
                'icon' => $template->icon,
                'min_disk_gb' => $template->min_disk_gb,
                'current' => $template->id === $this->server->template_id,
                'fits' => $this->currentDiskGb <= 0 || $template->min_disk_gb <= $this->currentDiskGb,
            ])->all();

        // Nothing is pre-selected: a template only turns green once the customer clicks it.
        $this->templateId = null;

        // Reattach to an in-flight reinstall after navigation
        $state = Cache::get(ReinstallServerJob::cacheKey($this->server->id));
        if (is_array($state) && !in_array($state['step'] ?? '', ['done', 'failed'], true)) {
            $this->reinstalling = true;
            $this->progressStep = $state['step'] ?? 'queued';
        } elseif (is_array($state) && ($state['step'] ?? '') === 'done') {
            $this->newPassword = $state['password'] ?? null;
            Cache::forget(ReinstallServerJob::cacheKey($this->server->id));
        }
    }

    public function startReinstall(): void
    {
        $this->throttle('reinstall', 2, 600);

        if ($this->reinstalling) {
            throw new DisplayException(__('virtpanel::manage.reinstall_already_running'));
        }

        $allowedIds = collect($this->templates)->where('fits', true)->pluck('id')->all();

        $this->validate([
            'templateId' => ['required', 'integer', 'in:' . implode(',', $allowedIds)],
            'hostname' => ['required', 'string', 'max:63', 'regex:/^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$/'],
            'hostnameConfirm' => ['required', 'in:' . $this->server->hostname],
        ], [
            'templateId.required' => __('virtpanel::manage.reinstall_template_required'),
            'templateId.in' => __('virtpanel::manage.reinstall_template_invalid'),
            'hostnameConfirm.in' => __('virtpanel::manage.reinstall_confirm_error'),
        ]);

        if ($this->hostname !== $this->server->hostname) {
            $this->server->update(['hostname' => $this->hostname]);
        }

        Cache::put(ReinstallServerJob::cacheKey($this->server->id), ['step' => 'queued'], 1800);

        ReinstallServerJob::dispatch(
            $this->server->id,
            (int) $this->templateId,
            $this->productSettings(),
            auth()->id(),
        );

        $this->reinstalling = true;
        $this->progressStep = 'queued';
        $this->progressError = null;
        $this->hostnameConfirm = '';

        $this->notifyOwnerOfAction('started a reinstall — all data on the server will be erased');

        $this->notify(__('virtpanel::manage.reinstall_started'));
    }

    /**
     * Polled (3s) only while the progress screen is visible.
     */
    public function pollReinstall(): void
    {
        $state = Cache::get(ReinstallServerJob::cacheKey($this->server->id));

        if (!is_array($state)) {
            // Marker lost (cache flush): fall back to the managed-server status
            $this->server->refresh();
            if ($this->server->status === 'active') {
                $this->reinstalling = false;
            }

            return;
        }

        $step = $state['step'] ?? 'queued';
        $this->progressStep = $step;

        if ($step === 'done') {
            $this->newPassword = $state['password'] ?? null;
            $this->reinstalling = false;
            Cache::forget(ReinstallServerJob::cacheKey($this->server->id));
            $this->server->refresh();
            $this->hostname = $this->server->hostname;
            $this->notify(__('virtpanel::manage.reinstall_done'));
        } elseif ($step === 'failed') {
            $this->progressError = $state['error'] ?? __('virtpanel::manage.reinstall_failed_body');
            $this->reinstalling = false;
            Cache::forget(ReinstallServerJob::cacheKey($this->server->id));
            $this->server->refresh();
            $this->notify($this->progressError, 'error');
        }
    }

    public function dismissPassword(): void
    {
        $this->newPassword = null;
    }

    /**
     * Current disk size from the live config, falling back to the product size.
     */
    private function detectDiskGb(): int
    {
        try {
            $vm = new VmService($this->server);
            $config = $vm->getConfig();
            $bootDisk = $vm->bootDisk($config);
            $size = $vm->diskSizeGb($bootDisk ? ($config[$bootDisk] ?? null) : null);

            if ($size) {
                return $size;
            }
        } catch (Exception $e) {
            report($e);
        }

        return (int) ($this->productSettings()['disk'] ?? 0);
    }

    public function render()
    {
        return $this->page('reinstall', __('virtpanel::virtpanel.reinstall'));
    }
}
