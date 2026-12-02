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
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\ProxTree\Services\AuditLog;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Throwable;

/**
 * Discrepancies between the control plane and Paymenter. Detection is read-only.
 * The only write is the per-row "Delete from control plane", which is manual,
 * confirmed, re-validated server-side against fresh data and audited.
 *
 *  unlinked       proxy exists on the control plane, no Paymenter service references it
 *                 (it may also have been created by something other than Paymenter)
 *  missing_service  referenced service no longer exists
 *  ended_service    referenced service is cancelled / terminated but the proxy is still there
 *  missing_on_cp    active service stores an instance the control plane does not list (read-only)
 */
class ProxTreeOrphans extends Page implements HasActions
{
    use InteractsWithActions;

    private const LIMIT = 1000;

    private const DELETABLE = ['unlinked', 'missing_service', 'ended_service'];

    protected static string|\UnitEnum|null $navigationGroup = 'ProxTree';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-links-line';

    protected static ?string $navigationLabel = 'Orphans';

    protected static ?int $navigationSort = 7;

    protected static ?string $title = 'ProxTree Orphans';

    protected string $view = 'proxtree::admin.orphans';

    public ?int $serverId = null;

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $rows = [];

    #[Locked]
    public ?string $loadError = null;

    #[Locked]
    public bool $truncated = false;

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.proxtree.view');
    }

    public function mount(): void
    {
        $this->serverId = Server::where('extension', 'ProxTree')->orderBy('name')->value('id');
        $this->scan();
    }

    public function servers(): array
    {
        return Server::where('extension', 'ProxTree')->orderBy('name')->pluck('name', 'id')->all();
    }

    public function updatedServerId(): void
    {
        $this->scan();
    }

    public function scan(): void
    {
        $this->rows = [];
        $this->loadError = null;
        $this->truncated = false;

        try {
            [$this->rows, $this->truncated] = $this->detect($this->client());
        } catch (Throwable $e) {
            $this->loadError = $e->getMessage();
        }
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    private function detect(ControlPlaneClient $client): array
    {
        $list = $client->allProxies()['instances'] ?? [];
        $truncated = count($list) >= self::LIMIT;
        $rows = [];
        $remoteIds = [];

        foreach ($list as $instance) {
            if (in_array(strtolower((string) ($instance['status'] ?? '')), ['deleted', 'terminated', 'removed'], true)) {
                continue;
            }
            $id = (string) ($instance['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $remoteIds[$id] = true;

            $kind = $this->classify($id);
            if ($kind !== null) {
                $rows[] = [
                    'id' => $id,
                    'kind' => $kind['kind'],
                    'service_id' => $kind['service_id'],
                    'address' => ($instance['ip'] ?? '?') . ':' . ($instance['port'] ?? '?'),
                    'state' => (string) ($instance['status'] ?? ''),
                    'external_ref' => (string) ($instance['external_ref'] ?? ''),
                ];
            }
        }

        // Reverse direction, only trustworthy when the proxy list was not cut off.
        if (!$truncated) {
            $serverId = $this->serverId;
            Service::where('status', Service::STATUS_ACTIVE)
                ->whereIn('product_id', \App\Models\Product::where('server_id', $serverId)->select('id'))
                ->with('properties')
                ->chunkById(200, function ($services) use (&$rows, $remoteIds) {
                    foreach ($services as $service) {
                        foreach (ProxTreeProvisioner::instances($service) as $stored) {
                            $id = (string) ($stored['id'] ?? '');
                            if ($id !== '' && !isset($remoteIds[$id])) {
                                $rows[] = [
                                    'id' => $id, 'kind' => 'missing_on_cp', 'service_id' => $service->id,
                                    'address' => ($stored['ip'] ?? '?') . ':' . ($stored['port'] ?? '?'), 'state' => '', 'external_ref' => '',
                                ];
                            }
                        }
                    }
                });
        }

        return [$rows, $truncated];
    }

    /**
     * @return array{kind: string, service_id: ?int}|null null = healthy link
     */
    private function classify(string $instanceId): ?array
    {
        $serviceId = ProxTreeProvisioner::serviceIdForInstance($instanceId);
        if ($serviceId === null) {
            return ['kind' => 'unlinked', 'service_id' => null];
        }

        $service = Service::find($serviceId);
        if (!$service) {
            return ['kind' => 'missing_service', 'service_id' => $serviceId];
        }
        if (in_array(strtolower((string) $service->status), ['cancelled', 'canceled', 'terminated'], true)) {
            return ['kind' => 'ended_service', 'service_id' => $serviceId];
        }

        return null;
    }

    public function deleteOrphanAction(): Action
    {
        return Action::make('deleteOrphan')
            ->requiresConfirmation()
            ->modalHeading('Delete proxy from the control plane')
            ->modalDescription('Permanently deletes this proxy instance on the control plane (its IP is released). This cannot be undone. It is only allowed for proxies that are still unlinked or belong to a cancelled / missing service.')
            ->modalSubmitActionLabel('Delete proxy')
            ->color('danger')
            ->action(function (array $arguments): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');

                $instanceId = (string) ($arguments['id'] ?? '');
                if ($instanceId === '') {
                    return;
                }

                // Never trust the table state in the browser: classify again right now.
                $kind = $this->classify($instanceId);
                if ($kind === null || !in_array($kind['kind'], self::DELETABLE, true)) {
                    AuditLog::record('orphan.delete', 'proxy', $instanceId, 'denied', ['reason' => 'no longer an orphan']);
                    Notification::make()->warning()->title('Not deleted: this proxy is linked to an active service.')->send();
                    $this->scan();

                    return;
                }

                try {
                    $this->client()->deleteProxy($instanceId);
                } catch (ControlPlaneException $e) {
                    if (!$e->isNotFound()) {
                        AuditLog::record('orphan.delete', 'proxy', $instanceId, 'failed', ['kind' => $kind['kind'], 'error' => $e->getMessage()]);
                        Notification::make()->danger()->title('Could not delete proxy')->body($e->getMessage())->send();

                        return;
                    }
                }

                AuditLog::record('orphan.delete', 'proxy', $instanceId, 'success', ['kind' => $kind['kind'], 'service_id' => $kind['service_id']]);
                Notification::make()->success()->title('Proxy deleted from the control plane.')->send();
                $this->scan();
            });
    }

    private function client(): ControlPlaneClient
    {
        abort_unless($this->serverId && Server::where('id', $this->serverId)->where('extension', 'ProxTree')->exists(), 404);

        return ControlPlaneClient::forServer(Server::findOrFail($this->serverId));
    }
}
