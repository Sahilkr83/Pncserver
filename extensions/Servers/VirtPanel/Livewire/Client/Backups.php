<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Models\Service;
use Exception;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\VirtPanel\Services\BackupService;
use Paymenter\Extensions\Servers\VirtPanel\Services\VmService;

class Backups extends Component
{
    protected const PERMISSION = 'backups';

    use Concerns\ThrottlesActions;

    public bool $loaded = false;

    public ?string $loadError = null;

    public array $backups = [];

    // Set in mount from the product config — locked so crafted $wire.set()
    // calls cannot raise the quota passed to BackupService::create().
    #[Locked]
    public int $quota = 0;

    /** Running vzdump/qmrestore task id while the banner polls. */
    public ?int $activeTaskId = null;

    public string $activeTaskType = '';

    // Create form
    public string $mode = 'snapshot';

    public string $compress = 'zstd';

    public string $notes = '';

    // Restore confirmation (type RESTORE)
    public ?string $restoreVolid = null;

    public string $restoreConfirm = '';

    public function mount(Service $service): void
    {
        parent::mount($service);

        $this->quota = (int) ($this->productSettings()['backups'] ?? 0);

        if (!$this->server->cluster->feature('backups') || $this->quota <= 0) {
            abort(404);
        }

        // Resume the progress banner when navigating back mid-task
        $task = $this->server->tasks()
            ->where('status', 'running')
            ->whereIn('type', ['vzdump', 'qmrestore'])
            ->latest('id')
            ->first();

        if ($task) {
            $this->activeTaskId = $task->id;
            $this->activeTaskType = $task->type;
        }
    }

    /**
     * wire:init loader — keeps PVE calls out of the render path.
     */
    public function load(): void
    {
        $this->refreshBackups();
        $this->loaded = true;
    }

    public function createBackup(): void
    {
        $this->throttle('backup-create', 3, 300);

        $this->validate([
            'mode' => 'required|in:' . implode(',', BackupService::MODES),
            'compress' => 'required|in:' . implode(',', BackupService::COMPRESSION),
            'notes' => 'nullable|string|max:255',
        ]);

        try {
            $task = (new BackupService($this->server))->create($this->quota, $this->mode, $this->compress, $this->notes !== '' ? $this->notes : null);
        } catch (Exception $e) {
            $this->fail($e, 'start the backup');

            return;
        }

        $this->activeTaskId = $task->id;
        $this->activeTaskType = 'vzdump';
        $this->reset('notes');

        $this->notify(__('virtpanel::manage.backups_create_started'));
    }

    public function confirmRestore(string $volid): void
    {
        $this->resetValidation();
        $this->restoreVolid = $volid;
        $this->restoreConfirm = '';
    }

    public function cancelRestore(): void
    {
        $this->restoreVolid = null;
        $this->restoreConfirm = '';
        $this->resetValidation();
    }

    public function restoreBackup(): void
    {
        $this->throttle('backup-restore', 3, 300);

        if (!$this->restoreVolid) {
            return;
        }

        if ($this->restoreConfirm !== 'RESTORE') {
            $this->addError('restoreConfirm', __('virtpanel::manage.backups_restore_confirm_error'));

            return;
        }

        try {
            $task = (new BackupService($this->server))->restore($this->restoreVolid);
        } catch (Exception $e) {
            $this->fail($e, 'restore the backup');

            return;
        }

        $this->activeTaskId = $task->id;
        $this->activeTaskType = 'qmrestore';
        $this->cancelRestore();

        $this->notify(__('virtpanel::manage.backups_restore_started'));
    }

    public function deleteBackup(string $volid): void
    {
        $this->throttle('backup-delete', 6, 60);

        try {
            (new BackupService($this->server))->delete($volid);
        } catch (Exception $e) {
            $this->fail($e, 'delete the backup');

            return;
        }

        $this->refreshBackups();
        $this->notify(__('virtpanel::manage.backups_deleted'));
    }

    /**
     * Polled (2s) only while the task banner is visible.
     */
    public function pollTask(): void
    {
        if (!$this->activeTaskId) {
            $this->skipRender();

            return;
        }

        $task = $this->server->tasks()->find($this->activeTaskId);

        if (!$task) {
            $this->activeTaskId = null;
            $this->activeTaskType = '';

            return;
        }

        (new VmService($this->server))->syncTask($task);

        if ($task->status === 'running') {
            return;
        }

        $type = $this->activeTaskType;
        $this->activeTaskId = null;
        $this->activeTaskType = '';

        if ($task->status === 'success') {
            // A restored VM is left stopped by qmrestore — boot it back up
            if ($type === 'qmrestore') {
                try {
                    (new VmService($this->server))->start();
                } catch (Exception $e) {
                    report($e);
                }
            }

            $this->notify(__($type === 'qmrestore'
                ? 'virtpanel::manage.backups_restore_done'
                : 'virtpanel::manage.backups_create_done'));
        } else {
            $this->notify(__('virtpanel::manage.backups_task_failed', ['error' => $task->error ?? '']), 'error');
        }

        $this->refreshBackups();
    }

    private function refreshBackups(): void
    {
        try {
            $this->backups = (new BackupService($this->server))->list();
            $this->loadError = null;
        } catch (\Throwable $e) {
            report($e);
            $this->backups = [];
            $this->loadError = __('virtpanel::manage.load_error');
        }
    }

    public function render()
    {
        return $this->page('backups', __('virtpanel::virtpanel.backups'));
    }
}
