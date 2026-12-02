<?php

namespace Paymenter\Extensions\Servers\ProxTree\Admin\Pages;

use App\Models\Server;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Paymenter\Extensions\Servers\ProxTree\Services\ApiErrors;
use Paymenter\Extensions\Servers\ProxTree\Services\AuditLog;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\IpImport;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Bulk IP import: upload / paste -> preview -> submit to the control plane.
 * Registers inventory only; the address must still exist on the node host.
 */
class ProxTreeIpImport extends Page
{
    use WithFileUploads;

    protected static string|\UnitEnum|null $navigationGroup = 'ProxTree';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-upload-2-line';

    protected static ?string $navigationLabel = 'IP Import';

    protected static ?int $navigationSort = 6;

    protected static ?string $title = 'ProxTree IP Import';

    protected string $view = 'proxtree::admin.ip-import';

    public ?int $serverId = null;

    public ?string $nodeId = null;

    public $file = null;

    public string $pasted = '';

    public string $defaultMode = 'oversell';

    public ?int $defaultMax = null;

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $rows = [];

    #[Locked]
    public bool $previewed = false;

    #[Locked]
    public bool $done = false;

    #[Locked]
    public ?string $notice = null;

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.proxtree.manage');
    }

    public function mount(): void
    {
        $this->serverId = Server::where('extension', 'ProxTree')->orderBy('name')->value('id');
    }

    #[Computed]
    public function servers(): array
    {
        return Server::where('extension', 'ProxTree')->orderBy('name')->pluck('name', 'id')->all();
    }

    #[Computed]
    public function nodes(): array
    {
        try {
            $client = $this->client();

            return collect($client->nodes()['nodes'] ?? [])
                ->mapWithKeys(fn ($n) => [(string) $n['id'] => ($n['name'] ?? $n['id']) . ' (' . ($n['location'] ?? '?') . ')'])
                ->all();
        } catch (Throwable $e) {
            return [];
        }
    }

    public function updatedServerId(): void
    {
        $this->reset('nodeId', 'rows', 'previewed', 'done', 'notice');
    }

    public function preview(): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        $this->validate([
            'serverId' => ['required', 'integer'],
            'nodeId' => ['required', 'string', 'max:80'],
            'defaultMode' => ['required', 'in:oversell,dedicated'],
            'defaultMax' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'pasted' => ['nullable', 'string', 'max:' . IpImport::MAX_BYTES],
            'file' => ['nullable', 'file', 'mimes:csv,txt', 'extensions:csv,txt', 'max:1024'],
        ]);

        abort_unless(array_key_exists((string) $this->nodeId, $this->nodes), 404);

        // The upload is read once into memory and never stored or executed.
        $text = $this->file ? (string) file_get_contents($this->file->getRealPath()) : $this->pasted;
        if (strlen($text) > IpImport::MAX_BYTES || !mb_check_encoding($text, 'UTF-8')) {
            Notification::make()->danger()->title('File too large or not UTF-8 text.')->send();

            return;
        }
        if (trim($text) === '') {
            Notification::make()->danger()->title('Upload a CSV/TXT file or paste addresses.')->send();

            return;
        }

        try {
            $client = $this->client();
            $existing = [];
            foreach ($client->nodes()['nodes'] ?? [] as $node) {
                foreach ($client->node((string) $node['id'])['ips'] ?? [] as $ip) {
                    $existing[] = (string) ($ip['address'] ?? '');
                }
            }
        } catch (Throwable $e) {
            ApiErrors::record($this->serverId, 'ip-import preview', $e);
            Notification::make()->danger()->title('Could not read existing IPs from the control plane')->body($e->getMessage())->send();

            return;
        }

        $parsed = IpImport::parse($text, $this->defaultMode, $this->defaultMax);
        $this->rows = IpImport::validate($parsed['rows'], $existing);
        $this->previewed = true;
        $this->done = false;
        $this->notice = $parsed['truncated'] ? 'Only the first ' . IpImport::MAX_ROWS . ' rows were read; split larger files.' : null;
        $this->file = null;
    }

    public function submit(): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');
        abort_unless($this->previewed && !$this->done && array_key_exists((string) $this->nodeId, $this->nodes), 404);

        try {
            $this->rows = IpImport::execute($this->client(), (string) $this->nodeId, $this->rows);
        } catch (Throwable $e) {
            AuditLog::record('ip.import', 'node', $this->nodeId, 'failed', ['error' => $e->getMessage()]);
            Notification::make()->danger()->title('Import not started')->body($e->getMessage())->send();

            return;
        }

        $this->done = true;
        $counts = array_count_values(array_column($this->rows, 'status'));
        AuditLog::record('ip.import', 'node', $this->nodeId, ($counts['failed'] ?? 0) > 0 ? 'failed' : 'success', ['counts' => $counts, 'server_id' => $this->serverId]);

        Notification::make()->success()->title('Import finished: ' . ($counts['imported'] ?? 0) . ' registered with the control plane.')->send();
    }

    public function downloadReport(): StreamedResponse
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');
        $csv = IpImport::failureReport($this->rows);

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, 'proxtree-ip-import-report.csv', ['Content-Type' => 'text/csv']);
    }

    #[Computed]
    public function summary(): array
    {
        return array_count_values(array_column($this->rows, 'status'));
    }

    private function client(): ControlPlaneClient
    {
        abort_unless($this->serverId && Server::where('id', $this->serverId)->where('extension', 'ProxTree')->exists(), 404);

        return ControlPlaneClient::forServer(Server::findOrFail($this->serverId));
    }
}
