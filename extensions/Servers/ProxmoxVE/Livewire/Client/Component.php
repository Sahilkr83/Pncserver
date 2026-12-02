<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Livewire\Component as BaseComponent;
use App\Models\Service;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Server;

/**
 * Base for every ProxmoxVE client page: implicit-bound Service, strict
 * ownership re-check, managed-server resolution and a shared tabbed layout.
 */
abstract class Component extends BaseComponent
{
    #[Locked]
    public Service $service;

    #[Locked]
    public Server $server;

    public function mount(Service $service): void
    {
        $user = auth()->user();

        if ($service->user_id !== $user?->id && !$user?->can('view', $service)) {
            abort(404);
        }

        $server = Server::where('service_id', $service->id)->first();

        if (!$server) {
            abort(404);
        }

        $this->service = $service;
        $this->server = $server;
    }

    /**
     * Product settings of the service as key => value (strings).
     */
    protected function productSettings(): array
    {
        return $this->service->product->settings->pluck('value', 'key')->all();
    }

    protected function toBool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Render the page view inside the shared layout data contract.
     */
    protected function page(string $view, string $title)
    {
        return view('proxmoxve::client.' . $view, [
            'service' => $this->service,
            'server' => $this->server,
        ])->layoutData([
            'sidebar' => true,
            'title' => $title . ' - ' . $this->server->hostname,
        ]);
    }

    /**
     * Surface a backend failure as a toast instead of a 500.
     */
    protected function fail(\Throwable $e, string $action): void
    {
        report($e);

        throw new DisplayException('Could not ' . $action . ' — please try again or contact support.');
    }
}
