<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Models\Service;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\ConsoleService;

class Console extends Component
{
    // Locked — connect() trusts this as the console feature gate, so the
    // client must not be able to flip it via $wire.set().
    #[Locked]
    public bool $consoleEnabled = false;

    public function mount(Service $service): void
    {
        parent::mount($service);

        $cluster = $this->server->cluster;
        $this->consoleEnabled = $cluster->console_enabled && $cluster->feature('console');
    }

    /**
     * Mint a fresh single-use noVNC session and hand it to the browser.
     * The ticket never touches public component state — it travels once via
     * the `proxmoxve:console-session` browser event.
     */
    public function connect(): void
    {
        if (!$this->consoleEnabled) {
            throw new DisplayException('The console is disabled for this server.');
        }

        $key = 'proxmoxve-console:' . auth()->id() . ':' . $this->server->id;

        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw new DisplayException('Too many console attempts — please wait ' . RateLimiter::availableIn($key) . ' seconds and try again.');
        }

        RateLimiter::hit($key, 60);

        try {
            $session = (new ConsoleService($this->server))->ticket();
        } catch (\Throwable $e) {
            $this->dispatch('proxmoxve:console-session-failed');
            $this->fail($e, 'open the console');

            return;
        }

        $this->dispatch('proxmoxve:console-session', wsUrl: $session['wsUrl'], password: $session['password']);
    }

    public function render()
    {
        if (request()->routeIs('proxmoxve.console-popup')) {
            return view('proxmoxve::client.console-popup');
        }

        return $this->page('console', __('proxmoxve::proxmoxve.console'));
    }
}
