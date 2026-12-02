<?php

namespace Paymenter\Extensions\Servers\ProxTree\Admin\Pages;

use App\Models\Server;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Paymenter\Extensions\Servers\ProxTree\Services\AuditLog;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\RotationReassign;
use Throwable;

class ProxTreeRotations extends Page implements HasActions
{
    use InteractsWithActions;

    protected static string|\UnitEnum|null $navigationGroup = 'ProxTree';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-swap-line';

    protected static ?string $navigationLabel = 'Rotations';

    protected static ?int $navigationSort = 5;

    protected static ?string $title = 'ProxTree Rotations';

    protected string $view = 'proxtree::admin.rotations';

    public ?int $serverId = null;

    public array $pending = [];

    /** Ticked pending rotation ids (bulk Accept / Deny / Ignore). */
    public array $selectedRotations = [];

    public array $resolved = [];

    public ?string $loadError = null;

    public ?string $outcome = null;

    /** Pending rotation the admin is choosing a target IP for. */
    public ?string $assignFor = null;

    public ?string $assignAddress = null;

    /** @var list<array{address: string, label: string, node: string, mode: string}> */
    public array $candidates = [];

    public ?string $assignError = null;

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.proxtree.view');
    }

    public function mount(): void
    {
        $this->serverId = Server::where('extension', 'ProxTree')->orderBy('name')->value('id');
        $this->loadRotations();
    }

    #[Computed]
    public function servers(): array
    {
        return Server::where('extension', 'ProxTree')->orderBy('name')->pluck('name', 'id')->all();
    }

    public function updatedServerId(): void
    {
        $this->outcome = null;
        $this->loadRotations();
    }

    public function loadRotations(): void
    {
        $this->loadError = null;

        $client = $this->client();
        if (!$client) {
            return;
        }

        try {
            $all = $client->rotations()['rotations'] ?? [];
        } catch (Throwable $e) {
            $this->pending = [];
            $this->resolved = [];
            $this->loadError = $e->getMessage();

            return;
        }

        $this->pending = array_values(array_filter($all, fn ($rotation) => ($rotation['status'] ?? null) === 'pending'));
        $this->resolved = array_slice(
            array_values(array_filter($all, fn ($rotation) => ($rotation['status'] ?? null) !== 'pending')),
            0,
            50,
        );

        // Drop ticks of requests that are no longer pending.
        $pendingIds = array_map(fn ($r) => (string) ($r['id'] ?? ''), $this->pending);
        $this->selectedRotations = array_values(array_intersect(array_map('strval', $this->selectedRotations), $pendingIds));
    }

    /**
     * Resolve the owning Paymenter service via the stored instance ids (for display only).
     */
    public function serviceFor(string $instanceId): ?int
    {
        static $map = [];

        if (!array_key_exists($instanceId, $map)) {
            $map[$instanceId] = ProxTreeProvisioner::serviceIdForInstance($instanceId);
        }

        return $map[$instanceId];
    }

    public function startAssign(string $id): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        $this->assignError = null;
        $this->assignAddress = null;
        $this->candidates = [];
        $this->assignFor = null;

        $rotation = collect($this->pending)->firstWhere('id', $id);
        if (!$rotation) {
            return;
        }

        try {
            $this->candidates = RotationReassign::candidates($this->clientOrFail(), $rotation['instance_ip'] ?? null, $this->serverId);
        } catch (Throwable $e) {
            $this->assignError = $e->getMessage();
        }

        $this->assignFor = $id;
    }

    public function cancelAssign(): void
    {
        $this->assignFor = null;
        $this->assignAddress = null;
        $this->candidates = [];
        $this->assignError = null;
    }

    public function confirmAssign(): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        $rotation = collect($this->pending)->firstWhere('id', $this->assignFor);
        $address = $this->assignAddress;

        if (!$rotation || !$address || !collect($this->candidates)->contains('address', $address)) {
            $this->assignError = 'Pick an IP from the list.';

            return;
        }

        try {
            $result = RotationReassign::run($this->clientOrFail(), $rotation, $address);
        } catch (Throwable $e) {
            AuditLog::record('rotation.assign', 'rotation', $rotation['id'] ?? null, 'failed', ['target' => $address, 'error' => $e->getMessage()]);
            $this->assignError = $e->getMessage();

            return;
        }

        AuditLog::record('rotation.assign', 'rotation', $rotation['id'] ?? null, 'success', [
            'from' => ($rotation['instance_ip'] ?? '') . ':' . ($rotation['instance_port'] ?? ''),
            'to' => $result['ip'] . ':' . $result['port'],
            'old_removed' => $result['old_removed'],
        ]);

        $this->outcome = ($result['old_removed'] ? 'success' : 'warning') . ':Moved to ' . $result['ip'] . ':' . $result['port']
            . ' (credentials were regenerated).'
            . ($result['old_removed'] ? '' : ' The old instance could not be deleted on the control plane — remove it manually (see Orphans).');

        $this->cancelAssign();
        $this->loadRotations();
    }

    public function selectAllRotations(): void
    {
        $this->selectedRotations = array_values(array_map(fn ($r) => (string) ($r['id'] ?? ''), $this->pending));
    }

    public function clearRotationSelection(): void
    {
        $this->selectedRotations = [];
    }

    /**
     * Resolve every ticked pending rotation with the same action (accept / deny / ignore).
     * One failing request never stops the others; the outcome lists what happened.
     */
    public function bulkResolve(string $action): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        if (!in_array($action, ['accept', 'deny', 'ignore'], true)) {
            return;
        }

        $pending = collect($this->pending)->keyBy(fn ($r) => (string) ($r['id'] ?? ''));
        $ids = array_values(array_unique(array_filter(
            array_map('strval', $this->selectedRotations),
            fn ($id) => $pending->has($id),
        )));

        if ($ids === []) {
            Notification::make()->warning()->title('Select at least one pending request first.')->send();

            return;
        }
        if (count($ids) > 100) {
            Notification::make()->warning()->title('Select at most 100 requests at once.')->send();

            return;
        }

        $client = $this->clientOrFail();
        $started = microtime(true);
        $done = [];
        $failed = [];
        $notAttempted = 0;

        foreach ($ids as $id) {
            if (microtime(true) - $started > 50) {
                $notAttempted++;

                continue;
            }

            $rotation = $pending->get($id);
            $label = ($rotation['instance_ip'] ?? '?') . ':' . ($rotation['instance_port'] ?? '?');

            try {
                if ($action === 'accept') {
                    $accepted = ProxTreeProvisioner::acceptRotation($client, $rotation + ['id' => $id], $this->serverId);

                    if ($accepted['mode'] === 'pinned') {
                        AuditLog::record('rotation.accept', 'rotation', $id, 'success', ['result' => 'moved', 'to' => $accepted['ip'] . ':' . $accepted['port'], 'bulk' => true]);
                        $done['moved'] = ($done['moved'] ?? 0) + 1;

                        continue;
                    }

                    $response = $accepted['response'];
                } else {
                    $response = $client->resolveRotation($id, $action);
                }
            } catch (ControlPlaneException $e) {
                AuditLog::record('rotation.' . $action, 'rotation', $id, 'failed', ['error' => $e->getMessage(), 'bulk' => true]);
                $failed[] = $label . ' — ' . $e->getMessage();

                continue;
            } catch (Throwable $e) {
                report($e);
                $failed[] = $label . ' — unexpected error';

                continue;
            }

            $status = (string) ($response['rotation']['status'] ?? $action . 'ed');
            if ($status === 'accepted' && !empty($rotation['proxy_instance_id'])) {
                // Release the old IP in Paymenter right away (see syncAfterRotation).
                ProxTreeProvisioner::syncAfterRotation((string) $rotation['proxy_instance_id']);
            }
            AuditLog::record('rotation.' . $action, 'rotation', $id, 'success', ['result' => $status, 'bulk' => true]);
            $done[$status] = ($done[$status] ?? 0) + 1;
        }

        $parts = [];
        foreach ($done as $status => $count) {
            $parts[] = $count . ' ' . str_replace('_', ' ', $status);
        }
        $message = ($parts === [] ? 'Nothing was resolved' : implode(', ', $parts)) . '.';
        if ($failed !== []) {
            $message .= ' ' . count($failed) . ' failed: ' . implode('; ', array_slice($failed, 0, 5)) . (count($failed) > 5 ? '; …' : '') . '.';
        }
        if ($notAttempted > 0) {
            $message .= ' ' . $notAttempted . ' not attempted (time limit) — select them again and repeat.';
        }

        $hasProblem = $failed !== [] || $notAttempted > 0 || isset($done['no_slots']);
        $this->outcome = ($hasProblem ? 'warning' : 'success') . ':Bulk ' . $action . ' — ' . $message;
        $this->selectedRotations = [];
        $this->loadRotations();
    }

    public function resolveRotationAction(): Action
    {
        return Action::make('resolveRotation')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => ucfirst($arguments['action'] ?? 'resolve') . ' rotation')
            ->modalDescription(fn (array $arguments): string => match ($arguments['action'] ?? '') {
                'accept' => 'Moves the instance to a new IP/port on the same node. Fails safely when the node is offline; resolves to "no slots" when no replacement IP exists.',
                'deny' => 'Marks the request denied. The instance keeps its current IP.',
                default => 'Marks the request ignored. The instance keeps its current IP.',
            })
            ->color(fn (array $arguments): string => ($arguments['action'] ?? '') === 'accept' ? 'success' : 'gray')
            ->action(function (array $arguments): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');

                $action = in_array($arguments['action'] ?? '', ['accept', 'deny', 'ignore'], true) ? $arguments['action'] : null;
                if (!$action) {
                    return;
                }

                try {
                    $client = $this->clientOrFail();
                    if ($action === 'accept') {
                        $row = collect($this->pending)->firstWhere('id', $arguments['id']) ?? ['id' => $arguments['id']];
                        $accepted = ProxTreeProvisioner::acceptRotation($client, $row, $this->serverId);

                        if ($accepted['mode'] === 'pinned') {
                            AuditLog::record('rotation.accept', 'rotation', $arguments['id'] ?? null, 'success', ['result' => 'moved', 'to' => $accepted['ip'] . ':' . $accepted['port']]);
                            $this->outcome = ($accepted['old_removed'] ? 'success' : 'warning') . ':Moved to ' . $accepted['ip'] . ':' . $accepted['port']
                                . ' on the same node (recently released IPs were skipped; username and password were regenerated).'
                                . ($accepted['old_removed'] ? '' : ' The old instance could not be deleted on the control plane — remove it manually (see Orphans).');
                            $this->loadRotations();

                            return;
                        }

                        $response = $accepted['response'];
                    } else {
                        $response = $client->resolveRotation($arguments['id'], $action);
                    }
                } catch (ControlPlaneException $e) {
                    AuditLog::record('rotation.' . $action, 'rotation', $arguments['id'] ?? null, 'failed', ['error' => $e->getMessage()]);
                    Notification::make()->danger()->title('Could not resolve rotation')->body($e->getMessage())->send();

                    return;
                }

                $status = $response['rotation']['status'] ?? $action . 'ed';

                if ($status === 'accepted') {
                    // Release the old IP in Paymenter right away (see syncAfterRotation).
                    $rotated = collect($this->pending)->firstWhere('id', $arguments['id']);
                    $rotatedInstance = (string) ($rotated['proxy_instance_id'] ?? $response['rotation']['proxy_instance_id'] ?? $response['instance']['id'] ?? '');
                    if ($rotatedInstance !== '') {
                        ProxTreeProvisioner::syncAfterRotation($rotatedInstance);
                    }
                }
                AuditLog::record('rotation.' . $action, 'rotation', $arguments['id'] ?? null, 'success', ['result' => $status]);

                if ($status === 'no_slots') {
                    $this->outcome = 'warning:No replacement IP available on the node — the request was resolved as "no slots".';
                } elseif ($status === 'accepted' && isset($response['instance'])) {
                    $instance = $response['instance'];
                    $this->outcome = 'success:Rotation accepted — new binding ' . ($instance['ip'] ?? '') . ':' . ($instance['port'] ?? '') . '.';
                } else {
                    $this->outcome = 'success:Rotation ' . $status . '.';
                }

                $this->loadRotations();
            });
    }

    private function client(): ?ControlPlaneClient
    {
        if (!$this->serverId) {
            $this->loadError = 'No ProxTree server is configured yet. Add one under Servers first.';

            return null;
        }

        try {
            return ControlPlaneClient::forServer(Server::findOrFail($this->serverId));
        } catch (Throwable $e) {
            $this->loadError = $e->getMessage();

            return null;
        }
    }

    private function clientOrFail(): ControlPlaneClient
    {
        $client = $this->client();
        abort_unless($client !== null, 404);

        return $client;
    }
}
