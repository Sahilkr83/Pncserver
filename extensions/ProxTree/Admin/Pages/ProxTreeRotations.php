<?php

namespace Paymenter\Extensions\Servers\ProxTree\Admin\Pages;

use App\Models\Property;
use App\Models\Server;
use App\Models\Service;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Throwable;

class ProxTreeRotations extends Page implements HasActions
{
    use InteractsWithActions;

    protected static string|\UnitEnum|null $navigationGroup = 'Extensions';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-swap-line';

    protected static ?string $navigationLabel = 'ProxTree Rotations';

    protected static ?string $title = 'ProxTree Rotations';

    protected string $view = 'proxtree::admin.rotations';

    public ?int $serverId = null;

    public array $pending = [];

    public array $resolved = [];

    public ?string $loadError = null;

    public ?string $outcome = null;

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
    }

    /**
     * Resolve the owning Paymenter service via the stored instance ids (for display only).
     */
    public function serviceFor(string $instanceId): ?int
    {
        static $map = [];

        if (!array_key_exists($instanceId, $map)) {
            $map[$instanceId] = Property::where('key', ProxTreeProvisioner::INSTANCES_KEY)
                ->where('model_type', Service::class)
                ->where('value', 'like', '%"' . $instanceId . '"%')
                ->value('model_id');
        }

        return $map[$instanceId] ? (int) $map[$instanceId] : null;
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
                    $response = $this->clientOrFail()->resolveRotation($arguments['id'], $action);
                } catch (ControlPlaneException $e) {
                    Notification::make()->danger()->title('Could not resolve rotation')->body($e->getMessage())->send();

                    return;
                }

                $status = $response['rotation']['status'] ?? $action . 'ed';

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
