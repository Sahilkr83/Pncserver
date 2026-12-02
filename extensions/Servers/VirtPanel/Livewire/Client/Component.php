<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client;

use App\Exceptions\DisplayException;
use App\Livewire\Component as BaseComponent;
use App\Models\Service;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Services\ShareService;

/**
 * Base for every VirtPanel client page: implicit-bound Service, strict
 * ownership re-check, managed-server resolution and a shared tabbed layout.
 */
abstract class Component extends BaseComponent
{
    /**
     * Permission a shared user needs to open this page (see ShareService::PERMISSIONS).
     * null = every user with access may open it; the owner / staff always may.
     */
    protected const PERMISSION = null;

    /** Pages only the owner (or staff) may open, never a shared user. */
    protected const OWNER_ONLY = false;

    #[Locked]
    public Service $service;

    #[Locked]
    public Server $server;

    /** Owner or staff (false for a shared user). Locked: views and actions trust it. */
    #[Locked]
    public bool $isOwner = true;

    public function mount(Service $service): void
    {
        $server = Server::where('service_id', $service->id)->first();

        if (!$server) {
            abort(404);
        }

        $this->service = $service;
        $this->server = $server;

        $this->guardAccess();
    }

    /**
     * Livewire re-hydrates the component on every update request without going
     * through the route middleware again, so access is re-checked each time —
     * a revoked share stops working on the next click, not on the next reload.
     */
    public function hydrate(): void
    {
        ShareService::forget();

        $this->guardAccess();
    }

    private function guardAccess(): void
    {
        $access = ShareService::access($this->service, auth()->user());

        if ($access['level'] === 'none') {
            abort(404);
        }

        $this->isOwner = in_array($access['level'], ['owner', 'staff'], true);

        if ($this->isOwner) {
            return;
        }

        if (static::OWNER_ONLY || (static::PERMISSION !== null && !in_array(static::PERMISSION, $access['permissions'], true))) {
            abort(403, __('virtpanel::manage.share_no_permission'));
        }
    }

    /**
     * Guard a single action inside a page (e.g. the power buttons on the overview).
     */
    protected function requirePermission(string $permission): void
    {
        if (!ShareService::can($this->service, auth()->user(), $permission)) {
            throw new DisplayException(__('virtpanel::manage.share_no_permission'));
        }
    }

    /**
     * Guard an action that only the owner (or staff) may take.
     */
    protected function requireOwner(): void
    {
        if (!ShareService::isOwnerOrStaff($this->service, auth()->user())) {
            throw new DisplayException(__('virtpanel::manage.share_owner_only'));
        }
    }

    /**
     * E-mail the owner when a shared user did something sensitive.
     */
    protected function notifyOwnerOfAction(string $what): void
    {
        if (!$this->isOwner && auth()->user()) {
            (new ShareService)->notifyOwnerOfAction($this->server, auth()->user(), $what);
        }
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
        return view('virtpanel::client.' . $view, [
            'service' => $this->service,
            'server' => $this->server,
            // Public properties are exposed to the view; the Console component
            // also publishes whether a relay is configured.
            'consoleEnabled' => $this->consoleEnabled ?? null,
            'consoleRelayConfigured' => $this->consoleRelayConfigured ?? null,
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

        // Surface the reason the backend reported (Proxmox API errors carry
        // endpoint + status) so a customer screenshot is actionable instead of
        // a bare "please try again".
        $detail = trim(preg_replace('/\s+/', ' ', $e->getMessage()));
        $suffix = $detail !== '' && strlen($detail) <= 160 ? ' (' . $detail . ')' : '';

        throw new DisplayException('Could not ' . $action . ' — please try again or contact support.' . $suffix);
    }
}
