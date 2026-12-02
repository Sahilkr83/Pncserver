<?php

namespace Paymenter\Extensions\Servers\ProxTree\Admin\Pages;

use App\Models\Server;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Throwable;

class ProxTreeNodes extends Page implements HasActions
{
    use InteractsWithActions;

    protected static string|\UnitEnum|null $navigationGroup = 'Extensions';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-server-line';

    protected static ?string $navigationLabel = 'ProxTree Nodes';

    protected static ?string $title = 'ProxTree Nodes';

    protected string $view = 'proxtree::admin.nodes';

    public ?int $serverId = null;

    public array $nodes = [];

    public ?string $loadError = null;

    public ?string $newNodeToken = null;

    public ?string $newNodeHeartbeatHint = null;

    public array $expandedNodes = [];

    public string $nodeName = '';

    public string $nodeUrl = '';

    public string $nodeLocation = '';

    public ?int $portStart = 10000;

    public ?int $portEnd = 60000;

    public array $ipForm = [];

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.proxtree.view');
    }

    public function mount(): void
    {
        $this->serverId = Server::where('extension', 'ProxTree')->orderBy('name')->value('id');
        $this->loadNodes();
    }

    #[Computed]
    public function servers(): array
    {
        return Server::where('extension', 'ProxTree')->orderBy('name')->pluck('name', 'id')->all();
    }

    public function updatedServerId(): void
    {
        $this->nodes = [];
        $this->expandedNodes = [];
        $this->newNodeToken = null;
        $this->loadNodes();
    }

    public function loadNodes(): void
    {
        $this->loadError = null;

        $client = $this->client();
        if (!$client) {
            return;
        }

        try {
            $this->nodes = $client->nodes()['nodes'] ?? [];
        } catch (Throwable $e) {
            $this->nodes = [];
            $this->loadError = $e->getMessage();
        }
    }

    public function toggleNode(string $nodeId): void
    {
        if (isset($this->expandedNodes[$nodeId])) {
            unset($this->expandedNodes[$nodeId]);

            return;
        }

        $this->refreshNode($nodeId);
    }

    public function refreshNode(string $nodeId): void
    {
        $client = $this->client();
        if (!$client) {
            return;
        }

        try {
            $this->expandedNodes[$nodeId] = $client->node($nodeId);
        } catch (Throwable $e) {
            Notification::make()->danger()->title('Could not load node')->body($e->getMessage())->send();
        }
    }

    public function createNode(): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        $this->validate([
            'nodeName' => ['required', 'string', 'max:255'],
            'nodeUrl' => ['required', 'url'],
            'nodeLocation' => ['required', 'string', 'max:255'],
            'portStart' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'portEnd' => ['nullable', 'integer', 'min:1', 'max:65535'],
        ]);

        $client = $this->clientOrFail();

        try {
            $response = $client->createNode(array_filter([
                'name' => $this->nodeName,
                'url' => $this->nodeUrl,
                'location' => $this->nodeLocation,
                'port_range_start' => $this->portStart,
                'port_range_end' => $this->portEnd,
            ], fn ($value) => $value !== null && $value !== ''));
        } catch (ControlPlaneException $e) {
            Notification::make()->danger()->title('Node creation failed')->body($e->getMessage())->send();

            return;
        }

        $this->newNodeToken = $response['token'] ?? null;
        $this->newNodeHeartbeatHint = 'Set PROXTREE_NODE_TOKEN on the node agent and point it at this control plane; the node turns online on its first heartbeat.';
        $this->reset('nodeName', 'nodeUrl', 'nodeLocation', 'portStart', 'portEnd');
        $this->loadNodes();

        Notification::make()->success()->title('Node registered — copy its token now, it is shown only once.')->send();
    }

    public function addIps(string $nodeId): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        $form = $this->ipForm[$nodeId] ?? [];
        $address = trim((string) ($form['address'] ?? ''));
        $mode = in_array($form['mode'] ?? null, ['dedicated', 'oversell'], true) ? $form['mode'] : 'oversell';
        $maxInstances = $form['max_instances'] ?? null;
        $maxInstances = is_numeric($maxInstances) && (int) $maxInstances > 0 ? (int) $maxInstances : null;

        if ($address === '') {
            Notification::make()->danger()->title('Enter an IP address or CIDR block.')->send();

            return;
        }

        $payload = [
            Str::contains($address, '/') ? 'cidr' : 'address' => $address,
            'label' => trim((string) ($form['label'] ?? '')),
            'mode' => $mode,
        ];
        if ($mode === 'oversell' && $maxInstances !== null) {
            $payload['max_instances'] = $maxInstances;
        }

        $client = $this->clientOrFail();

        try {
            $client->addIps($nodeId, $payload);
        } catch (ControlPlaneException $e) {
            Notification::make()->danger()->title('Could not add IPs')->body($e->getMessage())->send();

            return;
        }

        unset($this->ipForm[$nodeId]);
        $this->refreshNode($nodeId);
        Notification::make()->success()->title('IP(s) added.')->send();
    }

    public function updateIp(string $ipId, string $nodeId, string $mode, $maxInstances): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        $mode = in_array($mode, ['dedicated', 'oversell'], true) ? $mode : 'oversell';
        $payload = ['mode' => $mode];
        if ($mode === 'oversell') {
            $payload['max_instances'] = is_numeric($maxInstances) && (int) $maxInstances > 0 ? (int) $maxInstances : null;
        }

        $client = $this->clientOrFail();

        try {
            $client->patchIp($ipId, $payload);
        } catch (ControlPlaneException $e) {
            Notification::make()->danger()->title('Could not update IP')->body($e->getMessage())->send();

            return;
        }

        $this->refreshNode($nodeId);
        Notification::make()->success()->title('IP updated.')->send();
    }

    public function deleteNodeAction(): Action
    {
        return Action::make('deleteNode')
            ->requiresConfirmation()
            ->modalHeading('Delete node')
            ->modalDescription('Deletes the node and all of its IPs. Refused while instances are running on it.')
            ->color('danger')
            ->action(function (array $arguments): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');

                try {
                    $this->clientOrFail()->deleteNode($arguments['id']);
                } catch (ControlPlaneException $e) {
                    Notification::make()->danger()->title('Could not delete node')->body($e->getMessage())->send();

                    return;
                }

                unset($this->expandedNodes[$arguments['id']]);
                $this->loadNodes();
                Notification::make()->success()->title('Node deleted.')->send();
            });
    }

    public function deleteIpAction(): Action
    {
        return Action::make('deleteIp')
            ->requiresConfirmation()
            ->modalHeading('Delete IP')
            ->modalDescription('Removes the IP from the node. Refused while instances are bound to it.')
            ->color('danger')
            ->action(function (array $arguments): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');

                try {
                    $this->clientOrFail()->deleteIp($arguments['id']);
                } catch (ControlPlaneException $e) {
                    Notification::make()->danger()->title('Could not delete IP')->body($e->getMessage())->send();

                    return;
                }

                $this->refreshNode($arguments['nodeId']);
                Notification::make()->success()->title('IP deleted.')->send();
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

    /**
     * @throws AuthorizationException
     */
    private function clientOrFail(): ControlPlaneClient
    {
        $client = $this->client();
        abort_unless($client !== null, 404);

        return $client;
    }
}
