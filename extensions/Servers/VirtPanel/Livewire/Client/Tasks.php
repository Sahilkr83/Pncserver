<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Models\Service;
use Livewire\Attributes\Computed;
use Livewire\WithPagination;
use Paymenter\Extensions\Servers\VirtPanel\Models\Task;
use Paymenter\Extensions\Servers\VirtPanel\Services\VmService;

class Tasks extends Component
{
    protected const PERMISSION = 'tasks';

    use WithPagination;

    public bool $taskLogEnabled = false;

    public function mount(Service $service): void
    {
        parent::mount($service);

        $this->taskLogEnabled = $this->server->cluster->feature('task_log');

        if ($this->taskLogEnabled && $this->server->status === 'active') {
            $this->syncRunning();
        }
    }

    /**
     * One-shot status sync of every still-running recorded task.
     * Called on mount and by wire:poll while any task is running.
     */
    public function syncRunning(): void
    {
        $vm = new VmService($this->server);

        $this->server->tasks()->where('status', 'running')->latest('id')->limit(10)->get()
            ->each(fn (Task $task) => $vm->syncTask($task));
    }

    #[Computed]
    public function hasRunning(): bool
    {
        return $this->server->tasks()->where('status', 'running')->exists();
    }

    public function render()
    {
        return view('virtpanel::client.tasks', [
            'service' => $this->service,
            'server' => $this->server,
            'tasks' => $this->taskLogEnabled
                ? $this->server->tasks()->with('actor')->latest('id')->paginate(15)
                : null,
        ])->layoutData([
            'sidebar' => true,
            'title' => __('virtpanel::virtpanel.tasks') . ' - ' . $this->server->hostname,
        ]);
    }
}
