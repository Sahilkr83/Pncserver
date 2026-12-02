<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Models\Service;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\VirtPanel\Services\ConsoleService;

class Console extends Component
{
    protected const PERMISSION = 'console';

    use Concerns\ThrottlesActions;

    // Locked — connect() trusts this as the console feature gate, so the
    // client must not be able to flip it via $wire.set().
    #[Locked]
    public bool $consoleEnabled = false;

    /**
     * Locked — false when the cluster has no console relay configured. PVE
     * authenticates the VNC websocket handshake itself and a browser cannot
     * send the API token, so without a relay the console can never connect;
     * the view says so instead of failing at the handshake.
     */
    #[Locked]
    public bool $consoleRelayConfigured = true;

    public function mount(Service $service): void
    {
        parent::mount($service);

        $cluster = $this->server->cluster;
        $this->consoleEnabled = $cluster->console_enabled && $cluster->feature('console');
        $this->consoleRelayConfigured = $cluster->consoleReachableFromBrowser();
    }

    /**
     * Mint a fresh single-use noVNC session and hand it to the browser.
     * The ticket never touches public component state — it travels once via
     * the `virtpanel:console-session` browser event.
     */
    public function connect(): void
    {
        if (!$this->consoleEnabled) {
            throw new DisplayException('The console is disabled for this server.');
        }

        $key = 'virtpanel-console:' . auth()->id() . ':' . $this->server->id;

        [$max, $decay] = $this->rateLimitBudget('console', 6, 60);

        if ($max > 0) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new DisplayException('Too many console attempts — please wait ' . RateLimiter::availableIn($key) . ' seconds and try again.');
            }

            RateLimiter::hit($key, $decay);
        }

        try {
            $session = (new ConsoleService($this->server))->ticket();
        } catch (\Throwable $e) {
            $this->dispatch('virtpanel:console-session-failed');
            $this->fail($e, 'open the console');

            return;
        }

        $this->dispatch('virtpanel:console-session', wsUrl: $session['wsUrl'], password: $session['password']);
    }

    public function render()
    {
        if (request()->routeIs('virtpanel.console-popup')) {
            return view('virtpanel::client.console-popup');
        }

        return $this->page('console', __('virtpanel::virtpanel.console'));
    }
}
