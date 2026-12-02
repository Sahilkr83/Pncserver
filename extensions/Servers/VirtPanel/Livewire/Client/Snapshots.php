<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Models\Service;
use Exception;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\VirtPanel\Services\SnapshotService;

class Snapshots extends Component
{
    protected const PERMISSION = 'snapshots';

    use Concerns\ThrottlesActions;

    public bool $loaded = false;

    public ?string $loadError = null;

    public array $snapshots = [];

    // Set in mount from the product config — locked so crafted $wire.set()
    // calls cannot raise the quota passed to SnapshotService::create().
    #[Locked]
    public int $quota = 0;

    public bool $busy = false;

    // Create form
    public string $name = '';

    public string $description = '';

    public bool $vmstate = false;

    // Rollback confirmation (type the snapshot name)
    public ?string $rollbackName = null;

    public string $rollbackConfirm = '';

    public bool $startAfter = true;

    public function mount(Service $service): void
    {
        parent::mount($service);

        $this->quota = (int) ($this->productSettings()['snapshots'] ?? 0);

        if (!$this->server->cluster->feature('snapshots') || $this->quota <= 0) {
            abort(404);
        }
    }

    /**
     * wire:init loader — keeps PVE calls out of the render path.
     */
    public function load(): void
    {
        $this->refreshSnapshots();
        $this->loaded = true;
    }

    public function createSnapshot(): void
    {
        $this->throttle('snapshot-create', 3, 300);

        $this->validate([
            'name' => ['required', 'regex:/^[a-zA-Z][a-zA-Z0-9_-]{0,39}$/'],
            'description' => 'nullable|string|max:191',
            'vmstate' => 'boolean',
        ], [
            'name.regex' => __('virtpanel::manage.snapshots_name_error'),
        ]);

        $this->busy = true;

        try {
            (new SnapshotService($this->server))->create($this->name, $this->quota, $this->description !== '' ? $this->description : null, $this->vmstate);
        } catch (Exception $e) {
            $this->busy = false;
            $this->fail($e, 'create the snapshot');

            return;
        }

        $this->busy = false;
        $this->reset(['name', 'description', 'vmstate']);
        $this->refreshSnapshots();
        $this->notify(__('virtpanel::manage.snapshots_created'));
    }

    public function confirmRollback(string $name): void
    {
        $this->resetValidation();
        $this->rollbackName = $name;
        $this->rollbackConfirm = '';
        $this->startAfter = true;
    }

    public function cancelRollback(): void
    {
        $this->rollbackName = null;
        $this->rollbackConfirm = '';
        $this->resetValidation();
    }

    public function rollbackSnapshot(): void
    {
        $this->throttle('snapshot-rollback', 3, 300);

        if (!$this->rollbackName) {
            return;
        }

        if ($this->rollbackConfirm !== $this->rollbackName) {
            $this->addError('rollbackConfirm', __('virtpanel::manage.snapshots_rollback_confirm_error'));

            return;
        }

        $name = $this->rollbackName;
        $this->busy = true;
        $this->cancelRollback();

        try {
            (new SnapshotService($this->server))->rollback($name, $this->startAfter);
        } catch (Exception $e) {
            $this->busy = false;
            $this->fail($e, 'roll back to the snapshot');

            return;
        }

        $this->busy = false;
        $this->refreshSnapshots();
        $this->notify(__('virtpanel::manage.snapshots_rolled_back'));
    }

    public function deleteSnapshot(string $name): void
    {
        $this->throttle('snapshot-delete', 6, 60);

        $this->busy = true;

        try {
            (new SnapshotService($this->server))->delete($name);
        } catch (Exception $e) {
            $this->busy = false;
            $this->fail($e, 'delete the snapshot');

            return;
        }

        $this->busy = false;
        $this->refreshSnapshots();
        $this->notify(__('virtpanel::manage.snapshots_deleted'));
    }

    private function refreshSnapshots(): void
    {
        try {
            // list() is oldest-first; show newest on top
            $this->snapshots = array_reverse((new SnapshotService($this->server))->list());
            $this->loadError = null;
        } catch (\Throwable $e) {
            report($e);
            $this->snapshots = [];
            $this->loadError = __('virtpanel::manage.load_error');
        }
    }

    public function render()
    {
        return $this->page('snapshots', __('virtpanel::virtpanel.snapshots'));
    }
}
