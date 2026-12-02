<?php

namespace Paymenter\Extensions\Servers\ProxTree\Livewire\Service;

use App\Exceptions\DisplayException;
use App\Livewire\Component;
use App\Models\Service;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeCache;
use Throwable;

class Index extends Component
{
    #[Locked]
    public int $serviceId;

    #[Locked]
    public array $instances = [];

    #[Locked]
    public array $liveStatus = [];

    public array $pendingRotations = [];

    public ?string $rotationFormFor = null;

    public string $rotationReason = '';

    /**
     * Inline success notice. Some themes do not render Livewire notification
     * toasts, so the outcome of an action is also stated in the page itself.
     */
    public ?string $flash = null;

    public function mount(Service $service): void
    {
        if ($service->user_id !== auth()->id() || $service->product?->server?->extension !== 'ProxTree') {
            abort(404);
        }

        $this->serviceId = $service->id;
        $this->instances = ProxTreeProvisioner::instances($service);

        // Reconcile with the control plane on every mount so the page always
        // reflects reality. Without this, an admin-accepted IP rotation is only
        // picked up if this browser session happened to observe the request go
        // pending — a reload (or a different device) would show the old binding
        // indefinitely. Credentials are untouched by the sync: the rotation
        // keeps the same username/password and only moves ip:port.
        $this->reconcileWithControlPlane();

        $this->loadRemoteState();
    }

    /**
     * wire:poll.15s — refresh live status and the pending-rotation set.
     * Skips rendering when nothing changed.
     */
    public function poll(): void
    {
        $before = [$this->liveStatus, $this->pendingRotations, $this->instances];

        $this->loadRemoteState(detectResolved: true);

        if ($before === [$this->liveStatus, $this->pendingRotations, $this->instances]) {
            $this->skipRender();
        }
    }

    /**
     * Reset the credentials of one instance — reflects only the confirmed
     * control-plane response (the old pair dies the moment the call returns 200).
     *
     * @throws DisplayException
     */
    public function resetCredentials(string $instanceId): void
    {
        $this->flash = null;
        $service = $this->service();
        $this->guardInstance($instanceId);

        try {
            ProxTreeProvisioner::resetCredentials($service, $instanceId);
        } catch (ControlPlaneException $e) {
            throw new DisplayException('Could not reset credentials: ' . $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            throw new DisplayException('Could not reset credentials right now, please try again shortly.');
        }

        $this->instances = ProxTreeProvisioner::instances($service->refresh());
        $this->flash = 'Credentials updated — the new username and password are live now and the previous ones no longer work.';
        $this->notify('Credentials reset — the previous login stopped working immediately.');
    }

    /**
     * File an IP-rotation request for one instance.
     *
     * @throws DisplayException
     */
    public function requestRotation(): void
    {
        $this->flash = null;
        $service = $this->service();
        $instanceId = $this->rotationFormFor;
        $this->guardInstance($instanceId);

        $this->validate([
            'rotationReason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            ProxTreeProvisioner::requestRotation($service, $instanceId, trim($this->rotationReason) !== '' ? trim($this->rotationReason) : null);
        } catch (ControlPlaneException $e) {
            if ($e->isRotationPending()) {
                throw new DisplayException('A rotation request is already pending for this proxy.');
            }
            throw new DisplayException('Could not request a rotation: ' . $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            throw new DisplayException('Could not request a rotation right now, please try again shortly.');
        }

        $this->rotationFormFor = null;
        $this->rotationReason = '';
        $this->flash = 'Rotation requested — an admin will review it shortly. You will see the new IP here once it is accepted.';
        $this->loadRemoteState();
        $this->notify('Rotation requested — an admin will review it shortly.');
    }

    public function render()
    {
        return view('proxtree::livewire.service.index', [
            'service' => Service::with('product')->find($this->serviceId),
        ])->layoutData([
            'title' => 'Proxy Dashboard',
            'sidebar' => true,
        ]);
    }

    /**
     * Re-fetch the service and re-check ownership (route-model binding is not authorization).
     */
    private function service(): Service
    {
        $service = Service::with('product.server', 'properties')->findOrFail($this->serviceId);

        if ($service->user_id !== auth()->id()) {
            abort(404);
        }

        return $service;
    }

    /**
     * @throws DisplayException when the instance does not belong to this service
     */
    private function guardInstance(?string $instanceId): void
    {
        if (!$instanceId || !in_array($instanceId, array_column($this->instances, 'id'), true)) {
            throw new DisplayException('Unknown proxy instance.');
        }
    }

    /**
     * Pull the authoritative binding for this service's instances. Best-effort:
     * a control-plane outage must never break the page.
     */
    private function reconcileWithControlPlane(): void
    {
        if ($this->instances === []) {
            return;
        }

        try {
            $this->instances = ProxTreeProvisioner::syncInstancesFromControlPlane($this->service());
        } catch (Throwable $e) {
            // keep the stored values; loadRemoteState reports live status
        }
    }

    private function loadRemoteState(bool $detectResolved = false): void
    {
        $service = Service::with('product.server')->find($this->serviceId);

        try {
            $client = ProxTreeProvisioner::clientFor($service);
        } catch (Throwable $e) {
            $this->liveStatus = collect($this->instances)->mapWithKeys(fn ($instance) => [$instance['id'] => ['available' => false]])->all();
            $this->pendingRotations = [];

            return;
        }

        $status = [];
        foreach ($this->instances as $instance) {
            $id = $instance['id'];
            $status[$id] = SafeCache::remember('proxtree_status_' . $id, 15, function () use ($client, $id) {
                try {
                    $response = $client->proxyStatus($id);
                    $live = $response['live'] ?? null;

                    if (is_array($live) && ($live['reachable'] ?? false) && is_array($live['instance'] ?? null)) {
                        return [
                            'available' => true,
                            'uptime' => $live['instance']['uptime_seconds'] ?? null,
                            'conns' => $live['instance']['active_conns'] ?? null,
                            'bytes_in' => $live['instance']['bytes_in'] ?? null,
                            'bytes_out' => $live['instance']['bytes_out'] ?? null,
                        ];
                    }

                    return ['available' => false];
                } catch (Throwable $e) {
                    return ['available' => false];
                }
            });
        }
        $this->liveStatus = $status;

        $rotations = SafeCache::remember('proxtree_pending_rotations_' . $this->serviceId, 15, function () use ($client) {
            try {
                return $client->rotations('pending')['rotations'] ?? [];
            } catch (Throwable $e) {
                return [];
            }
        });

        $fresh = collect($rotations)
            ->whereIn('proxy_instance_id', array_column($this->instances, 'id'))
            ->keyBy('proxy_instance_id')
            ->all();

        if ($detectResolved) {
            $this->detectResolvedRotations($fresh);
        }

        $this->pendingRotations = $fresh;
    }

    /**
     * A pending rotation vanished: it was resolved. Sync the stored binding
     * from the control plane (backend-verified) and tell the user the outcome.
     */
    private function detectResolvedRotations(array $fresh): void
    {
        $resolved = array_diff_key($this->pendingRotations, $fresh);
        if ($resolved === []) {
            return;
        }

        $before = collect($this->instances)->keyBy('id');

        try {
            $synced = ProxTreeProvisioner::syncInstancesFromControlPlane($this->service());
        } catch (Throwable $e) {
            return;
        }

        $after = collect($synced)->keyBy('id');

        foreach (array_keys($resolved) as $instanceId) {
            $old = $before->get($instanceId);
            $new = $after->get($instanceId);

            if ($old && $new && (($old['ip'] ?? null) !== ($new['ip'] ?? null) || ($old['port'] ?? null) !== ($new['port'] ?? null))) {
                $this->notify('Your proxy was rotated to ' . ($new['ip'] ?? '') . ':' . ($new['port'] ?? '') . '.');
            } elseif ($old) {
                $this->notify('A rotation request for ' . ($old['ip'] ?? '') . ':' . ($old['port'] ?? '') . ' was closed without an IP change.', 'error');
            }
        }

        $this->instances = $synced;
    }
}
