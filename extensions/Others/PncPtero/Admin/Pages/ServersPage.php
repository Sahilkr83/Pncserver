<?php

namespace Paymenter\Extensions\Others\PncPtero\Admin\Pages;

use App\Models\Service;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Others\PncPtero\Services\PterodactylClient;

class ServersPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-server-stack';

    protected static ?string $navigationLabel = 'Game Servers';

    protected static ?string $title = 'Game Servers (Pterodactyl)';

    protected static ?string $slug = 'pncptero-servers';

    protected string $view = 'pncptero::admin.servers';

    public string $search = '';

    public string $filter = 'all';

    /** @var array<string,string> identifier => state text */
    public array $states = [];

    public ?string $error = null;

    /** Fail closed: only users holding the permission (admins/roles) can open this page. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('admin.pncptero.view');
    }

    private function client(): PterodactylClient
    {
        return app(PterodactylClient::class);
    }

    public function reload(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->error = null;
        try {
            $this->client()->allServers(true);
        } catch (\Throwable $e) {
            $this->error = 'Could not reach the panel. Check URL and Application API key.';
        }
    }

    public function checkState(string $identifier): void
    {
        abort_unless(static::canAccess(), 403);

        // Only identifiers that really exist on the panel list are accepted.
        $known = collect($this->safeServers())->pluck('identifier')->all();
        if (!in_array($identifier, $known, true)) {
            return;
        }

        try {
            $r = $this->client()->resources($identifier);
            $this->states[$identifier] = $r['suspended'] ? 'suspended' : (string) ($r['state'] ?? 'unknown');
        } catch (\Throwable $e) {
            $this->states[$identifier] = 'unavailable';
        }
    }

    private function safeServers(): array
    {
        try {
            return $this->client()->allServers();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Everything the view needs. */
    public function data(): array
    {
        abort_unless(static::canAccess(), 403);

        $client = $this->client();
        if (!$client->configured()) {
            return ['configured' => false, 'rows' => [], 'summary' => [], 'more' => 0, 'error' => $this->error];
        }

        $error = $this->error;
        try {
            $servers = $client->allServers();
        } catch (\Throwable $e) {
            $servers = [];
            $error = 'Could not reach the panel. Check URL and Application API key.';
        }

        $ids = collect($servers)->pluck('external_id')->filter(fn ($v) => ctype_digit((string) $v))->map(fn ($v) => (int) $v)->all();
        $services = Service::whereIn('id', $ids)->with(['user', 'product'])->get()->keyBy('id');

        $rows = [];
        foreach ($servers as $s) {
            $svc = ctype_digit($s['external_id']) ? $services->get((int) $s['external_id']) : null;
            $rows[] = [
                'name' => $s['name'],
                'game' => $s['game'],
                'software' => $s['software'],
                'address' => $s['address'],
                'identifier' => $s['identifier'],
                'panel_suspended' => $s['suspended'],
                'memory_mb' => $s['memory_mb'],
                'disk_mb' => $s['disk_mb'],
                'linked' => $svc !== null,
                'service_id' => $svc?->id,
                'service_status' => $svc?->status,
                'expires_at' => $svc?->expires_at?->format('d M Y'),
                'customer' => $svc?->user?->name ?? $s['owner_name'],
                'email' => $svc?->user?->email ?? $s['owner_email'],
                'paymenter_url' => $svc && Route::has('filament.admin.services.resources.services.edit')
                    ? route('filament.admin.services.resources.services.edit', ['record' => $svc->id])
                    : null,
                'panel_url' => $client->host() . '/admin/servers/view/' . $s['panel_id'],
            ];
        }

        $summary = [
            'total' => count($rows),
            'linked' => count(array_filter($rows, fn ($r) => $r['linked'])),
            'unlinked' => count(array_filter($rows, fn ($r) => !$r['linked'])),
            'suspended' => count(array_filter($rows, fn ($r) => $r['panel_suspended'] || $r['service_status'] === 'suspended')),
        ];

        $q = mb_strtolower(trim($this->search));
        $rows = array_values(array_filter($rows, function ($r) use ($q) {
            if ($this->filter === 'linked' && !$r['linked']) return false;
            if ($this->filter === 'unlinked' && $r['linked']) return false;
            if ($this->filter === 'suspended' && !($r['panel_suspended'] || $r['service_status'] === 'suspended')) return false;
            if ($q === '') return true;
            $hay = mb_strtolower(implode(' ', [$r['name'], $r['address'], $r['customer'], $r['email'], $r['service_id'], $r['game'], $r['software']]));

            return str_contains($hay, $q);
        }));

        $more = max(0, count($rows) - 200);

        return [
            'configured' => true,
            'rows' => array_slice($rows, 0, 200),
            'summary' => $summary,
            'more' => $more,
            'error' => $error,
        ];
    }
}
