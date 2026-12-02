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
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Servers\ProxTree\Services\AuditLog;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneException;
use Paymenter\Extensions\Servers\ProxTree\Services\IpImport;
use Paymenter\Extensions\Servers\ProxTree\Services\IpPools;
use Paymenter\Extensions\Servers\ProxTree\Services\IpRange;
use Paymenter\Extensions\Servers\ProxTree\Services\NodeNames;
use Paymenter\Extensions\Servers\ProxTree\Services\Notifier;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Throwable;

class ProxTreeNodes extends Page implements HasActions
{
    use InteractsWithActions;

    protected static string|\UnitEnum|null $navigationGroup = 'ProxTree';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-server-line';

    protected static ?string $navigationLabel = 'Nodes';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'ProxTree Nodes';

    protected string $view = 'proxtree::admin.nodes';

    public ?int $serverId = null;

    public array $nodes = [];

    /** @var array<string, string> node id => display name set in Paymenter */
    public array $nodeAliases = [];

    public ?string $renameNodeId = null;

    public string $renameValue = '';

    public ?string $loadError = null;

    #[Locked]
    public ?string $newNodeToken = null;

    #[Locked]
    public ?string $newNodeTokenId = null;

    #[Locked]
    public ?string $newNodeHeartbeatHint = null;

    public array $expandedNodes = [];

    public string $nodeName = '';

    public string $nodeUrl = '';

    public string $nodeLocation = '';

    public ?int $portStart = 10000;

    public ?int $portEnd = 60000;

    public array $ipForm = [];

    /** Filter text for the IP table of the expanded node. */
    public string $ipSearch = '';

    /** Manage IPs list filter: all | active | free */
    public string $ipFilter = 'all';

    /** @var list<string> ids of the IPs ticked for a bulk action */
    public array $selectedIps = [];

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

    #[Computed]
    public function insecureUrl(): bool
    {
        $server = $this->serverId ? Server::find($this->serverId) : null;

        return $server && ControlPlaneClient::isInsecurePublicUrl((string) (Notifier::settingsFor($server)['url'] ?? ''));
    }

    /**
     * Pool prefix lengths [v4, v6] from the selected server's settings.
     *
     * @return array{0: int, 1: int}
     */
    #[Computed]
    public function poolPrefixes(): array
    {
        $server = $this->serverId ? Server::find($this->serverId) : null;

        return IpPools::prefixes(Notifier::settingsFor($server));
    }

    public function dismissNodeToken(): void
    {
        $this->newNodeToken = null;
        $this->newNodeTokenId = null;
        $this->newNodeHeartbeatHint = null;
    }

    public function updatedServerId(): void
    {
        $this->nodes = [];
        $this->expandedNodes = [];
        $this->newNodeToken = null;
        $this->newNodeTokenId = null;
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

        $this->nodeAliases = NodeNames::all($this->serverId);
    }

    public function startRename(string $nodeId): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        $node = collect($this->nodes)->firstWhere('id', $nodeId);
        $this->renameNodeId = $nodeId;
        $this->renameValue = (string) ($this->nodeAliases[$nodeId] ?? ($node['name'] ?? ''));
    }

    public function cancelRename(): void
    {
        $this->renameNodeId = null;
        $this->renameValue = '';
    }

    /**
     * Save the display name (Paymenter only; the control plane keeps its own name).
     * Empty, or the same as the control-plane name, removes the custom name.
     */
    public function saveRename(): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        $nodeId = (string) $this->renameNodeId;
        abort_unless($nodeId !== '' && $this->serverId && strlen($nodeId) <= 80, 404);

        $this->validate(['renameValue' => 'nullable|string|max:120']);

        $name = trim($this->renameValue);
        $original = (string) (collect($this->nodes)->firstWhere('id', $nodeId)['name'] ?? '');
        if ($name === $original) {
            $name = '';
        }

        try {
            NodeNames::set((int) $this->serverId, $nodeId, $name);
        } catch (Throwable $e) {
            AuditLog::record('node.rename', 'node', $nodeId, 'failed', ['error' => $e->getMessage()]);
            Notification::make()->danger()->title('Could not save the node name')->body($e->getMessage())->send();

            return;
        }

        AuditLog::record('node.rename', 'node', $nodeId, 'success', ['name' => $name]);

        $this->nodeAliases = NodeNames::all($this->serverId);
        $this->cancelRename();

        Notification::make()->success()->title($name === '' ? 'Node name reset.' : 'Node name saved.')->send();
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
            $node = $client->node($nodeId);
        } catch (Throwable $e) {
            Notification::make()->danger()->title('Could not load node')->body($e->getMessage())->send();

            return;
        }

        // address => number of live proxy instances on it; null when it could not be determined.
        $usageError = null;
        $diag = [];
        $node['_usage'] = $this->ipUsage($client, $node, $usageError, $diag);
        $node['_usage_error'] = $usageError;
        $diag['avail_probe'] = $this->probeAvailability($client, (string) ($node['location'] ?? ''));
        $node['_diag'] = $diag;
        $this->expandedNodes[$nodeId] = $node;
    }

    /**
     * Ask the control plane's own stock check how many dedicated IPs it thinks are free in this
     * location (read-only; same call the checkout makes). Shown in Status details.
     *
     * @return list<string>
     */
    private function probeAvailability(ControlPlaneClient $client, string $location): array
    {
        $lines = [];
        foreach ([1, 2, 5, 10, 20] as $count) {
            try {
                $r = $client->withTimeout(4)->availability($location !== '' ? $location : null, $count, null, 1, 'dedicated', null);
                $lines[] = $count . ' IP(s): ' . (($r['available'] ?? false) ? 'available' : 'NOT available');
            } catch (Throwable $e) {
                $lines[] = $count . ' IP(s): check failed (' . Str::limit($e->getMessage(), 80) . ')';
                break;
            }
        }

        return $lines;
    }

    /**
     * Which IPs are sold (active) and which are free.
     *
     * An IP is active when at least one live proxy instance is bound to it. The
     * count comes from the IP record itself when the control plane reports one,
     * otherwise from the control plane's proxy list.
     *
     * @return array<string, int>|null
     */
    private function ipUsage(ControlPlaneClient $client, array $node, ?string &$error = null, array &$diag = []): ?array
    {
        $ips = $node['ips'] ?? [];
        $usage = [];
        $recordCount = [];
        $idOf = [];
        $needList = false;

        // Read the proxy list first and correct stale stored IPs (e.g. after a rotation),
        // otherwise the OLD IP keeps counting as sold/active.
        $prefetched = null;
        try {
            $prefetched = $client->allProxies();
            ProxTreeProvisioner::healStoredIps($prefetched['instances'] ?? []);
        } catch (Throwable $e) {
            $prefetched = null;
        }

        // Sold proxies from the Paymenter database (services that are not cancelled).
        $sold = [];
        try {
            $sold = ProxTreeProvisioner::soldCountsByIp($prefetched['instances'] ?? null);
        } catch (Throwable $e) {
            report($e);
        }
        $stale = ProxTreeProvisioner::$lastStale;
        $mergeSold = function (array $counts) use ($sold): array {
            foreach ($counts as $address => $count) {
                $counts[$address] = max((int) ($count ?? 0), (int) ($sold[$address] ?? 0));
            }

            return $counts;
        };

        foreach ($ips as $ip) {
            $address = $this->normalizeIp((string) ($ip['address'] ?? ''));
            $idOf[$address] = (string) ($ip['id'] ?? '');
            $count = null;
            foreach (['active_instances', 'instance_count', 'instances_count', 'used_slots', 'in_use'] as $field) {
                if (isset($ip[$field]) && is_numeric($ip[$field])) {
                    $count = (int) $ip[$field];
                    break;
                }
                if (isset($ip[$field]) && is_bool($ip[$field])) {
                    $count = $ip[$field] ? 1 : 0;
                    break;
                }
            }
            if ($count === null || $prefetched !== null) {
                $needList = true; // the proxy list is the truth when we have it; record counters can be stale
            }
            $recordCount[$address] = $count;
            $usage[$address] = $count;
        }

        $diag = [
            'sold_total' => array_sum($sold),
            'sold_here' => array_sum(array_intersect_key($sold, $usage)),
            'source' => $needList ? 'sold services + proxy list' : 'sold services + IP records',
            'stale' => array_slice(array_map(fn ($ip, $ids) => $ip . ' (service #' . implode(', #', array_slice(array_unique($ids), 0, 5)) . ')', array_keys($stale), $stale), 0, 40),
            'ip_keys' => array_slice(array_keys((array) ($ips[0] ?? [])), 0, 30),
            'listed' => null,
            'live' => null,
            'on_node' => null,
        ];

        if (!$needList) {
            return $mergeSold($usage);
        }

        try {
            $response = $prefetched ?? $client->allProxies();
        } catch (Throwable $e) {
            $error = $e->getMessage();
            $diag['source'] = 'sold services only (proxy list unavailable)';

            return $mergeSold($usage);
        }

        $live = [];
        $liveById = [];
        $listed = $response['instances'] ?? [];
        $diag['listed'] = count($listed);
        $diag['proxy_keys'] = array_slice(array_keys((array) ($listed[0] ?? [])), 0, 30);
        $liveCount = 0;
        $onNode = 0;
        $unlocatable = 0;
        $nodeProxies = [];
        $thisNode = (string) ($node['id'] ?? '');
        foreach ($listed as $instance) {
            if (!ControlPlaneClient::occupiesIp((array) $instance)) {
                continue;
            }
            $liveCount++;
            $isHere = $thisNode !== '' && (string) ($instance['node_id'] ?? ($instance['node']['id'] ?? '')) === $thisNode;
            if ($isHere) {
                $onNode++;
            }

            // the proxy's IP can come under different keys depending on the control-plane version
            $address = '';
            foreach (['ip', 'ip_address', 'public_ip', 'address', 'bind_ip'] as $key) {
                if (!empty($instance[$key]) && is_string($instance[$key])) {
                    $address = $this->normalizeIp($instance[$key]);
                    break;
                }
            }

            if ($address !== '') {
                $live[$address] = ($live[$address] ?? 0) + 1;
                if ($isHere) {
                    $nodeProxies[] = ['ip' => $address, 'id' => ''];
                }
            } else {
                $found = false;
                foreach (['ip_id', 'ip_record_id'] as $key) {
                    if (!empty($instance[$key])) {
                        $liveById[(string) $instance[$key]] = ($liveById[(string) $instance[$key]] ?? 0) + 1;
                        if ($isHere) {
                            $nodeProxies[] = ['ip' => '', 'id' => (string) $instance[$key]];
                        }
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $unlocatable++;
                }
            }
        }

        // The control plane's own IP counter can be stale (an IP it still hands out shows as used).
        // When the proxy list could be matched to IPs, its live proxies decide; the counter is only
        // used when the list cannot be matched (no ip / ip_id on the proxies, or an empty list).
        $matchable = ($live !== [] || $liveById !== []);
        $mismatch = [];
        foreach ($usage as $address => $count) {
            $fromList = ($live[$address] ?? 0) + ($liveById[$idOf[$address] ?? ''] ?? 0);
            if ($matchable) {
                $recorded = $recordCount[$address] ?? null;
                if ($recorded !== null && (int) $recorded !== $fromList) {
                    $mismatch[] = $address . ' (IP record ' . (int) $recorded . ' · live proxies ' . $fromList . ')';
                }
                $usage[$address] = $fromList;
            } else {
                $usage[$address] = $count ?? $fromList;
            }
        }
        $diag['mismatch'] = array_slice($mismatch, 0, 40);

        $diag['live'] = $liveCount;
        $diag['on_node'] = $onNode;

        // Proxies the list puts on THIS node but that match none of its IPs (real gap), plus
        // proxies with no ip / ip_id at all. The node's own counter is not used for this: it
        // can be stale (it also keeps counting proxies that are expired but not yet deleted).
        $idToAddress = array_flip(array_filter($idOf, fn ($v) => $v !== ''));
        $unmatchedHere = 0;
        foreach ($nodeProxies as $np) {
            $known = ($np['ip'] !== '' && array_key_exists($np['ip'], $usage))
                || ($np['id'] !== '' && isset($idToAddress[$np['id']]));
            if (!$known) {
                $unmatchedHere++;
            }
        }
        $diag['unmatched_here'] = $unmatchedHere;
        $diag['unlocatable'] = $unlocatable;

        return $mergeSold($usage);
    }

    private function normalizeIp(string $address): string
    {
        $address = trim($address);
        $binary = @inet_pton($address);

        return $binary === false ? $address : (string) inet_ntop($binary);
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
            AuditLog::record('node.create', 'node', null, 'failed', ['name' => $this->nodeName, 'error' => $e->getMessage()]);
            Notification::make()->danger()->title('Node creation failed')->body($e->getMessage())->send();

            return;
        }

        // The control plane may name the one-time secret differently or nest it
        // under "node"/"data"; look in the usual places instead of one fixed key.
        $token = $this->pluck($response, ['token', 'node_token', 'agent_token', 'secret', 'api_token']);
        $tokenId = $this->pluck($response, ['token_id', 'node_token_id', 'agent_token_id', 'tokenId']);

        AuditLog::record('node.create', 'node', $this->pluck($response, ['id', 'node_id']), 'success', ['name' => $this->nodeName, 'location' => $this->nodeLocation]);
        $this->newNodeToken = $token;
        $this->newNodeTokenId = $tokenId;
        $this->newNodeHeartbeatHint = 'Set PROXTREE_NODE_TOKEN on the node agent and point it at this control plane; the node turns online on its first heartbeat.';
        $this->reset('nodeName', 'nodeUrl', 'nodeLocation', 'portStart', 'portEnd');
        $this->loadNodes();

        if ($token === null) {
            // Never print values (one of them is a secret) — only the key names, to debug the mismatch.
            $keys = implode(', ', array_map('strval', array_keys($response)));
            Notification::make()->warning()
                ->title('Node registered, but the control plane response had no token')
                ->body('Response keys: ' . ($keys !== '' ? $keys : '(empty)') . '. Check the control plane version, or reissue the node token there.')
                ->persistent()
                ->send();

            return;
        }

        Notification::make()->success()->title('Node registered — copy its token now, it is shown only once.')->send();
    }

    /**
     * First non-empty scalar found under any of $keys, at the top level or one
     * level down inside "node" / "data" / "agent".
     */
    private function pluck(array $response, array $keys): ?string
    {
        foreach ([$response, $response['node'] ?? [], $response['data'] ?? [], $response['agent'] ?? []] as $scope) {
            if (!is_array($scope)) {
                continue;
            }
            foreach ($keys as $key) {
                $value = $scope[$key] ?? null;
                if (is_scalar($value) && (string) $value !== '') {
                    return (string) $value;
                }
            }
        }

        return null;
    }

    /** Max addresses accepted in the "Single IPs" box at once. */
    public const SINGLE_MAX = 200;

    public function setIpTab(string $nodeId, string $tab): void
    {
        if (in_array($tab, ['single', 'range', 'cidr'], true)) {
            $this->ipForm[$nodeId]['tab'] = $tab;
        }
    }

    public function setIpMode(string $nodeId, string $mode): void
    {
        if (in_array($mode, ['oversell', 'dedicated'], true)) {
            $this->ipForm[$nodeId]['mode'] = $mode;
        }
    }

    /**
     * One entry point for the three "Add IPs" tabs:
     *   single - one or more single addresses (one per line)
     *   range  - first and last IP; every address in between is added
     *   cidr   - a CIDR block, expanded by the control plane
     */
    public function addIps(string $nodeId): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        $form = $this->ipForm[$nodeId] ?? [];
        $tab = in_array($form['tab'] ?? 'single', ['single', 'range', 'cidr'], true) ? ($form['tab'] ?? 'single') : 'single';
        $label = Str::limit(strip_tags(trim((string) ($form['label'] ?? ''))), 100, '');
        $mode = in_array($form['mode'] ?? null, ['dedicated', 'oversell'], true) ? $form['mode'] : 'oversell';
        $maxInstances = $form['max_instances'] ?? null;
        $maxInstances = is_numeric($maxInstances) && (int) $maxInstances > 0 ? (int) $maxInstances : null;

        if ($tab === 'cidr') {
            $this->addCidr($nodeId, trim((string) ($form['cidr'] ?? '')), $label, $mode, $maxInstances);

            return;
        }

        if ($tab === 'range') {
            $first = trim((string) ($form['range_first'] ?? ''));
            $last = trim((string) ($form['range_last'] ?? ''));
            if ($first === '' || $last === '') {
                Notification::make()->danger()->title('Enter the first and the last IP of the range.')->send();

                return;
            }

            $range = IpRange::expand($first . '-' . $last);
            if (!$range['ok']) {
                Notification::make()->danger()->title('Invalid IP range')->body($range['error'])->send();

                return;
            }

            $this->runIpAdd($nodeId, $range['addresses'], $label, $mode, $maxInstances, 'ip.add_range', $first . '-' . $last);

            return;
        }

        // Single IPs: one per line (comma / space / semicolon also work).
        $addresses = [];
        $bad = [];
        foreach (preg_split('/[\s,;]+/', (string) ($form['singles'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            if (filter_var($token, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) === false) {
                $bad[] = $token;

                continue;
            }
            $addresses[IpImport::normalize($token)] = $token;
        }

        if ($bad !== []) {
            Notification::make()->danger()
                ->title('Some entries are not single IP addresses')
                ->body(implode(', ', array_slice($bad, 0, 5)) . (count($bad) > 5 ? ' …' : '') . ' — use the Range or CIDR tab for ranges and blocks. Nothing was added.')
                ->send();

            return;
        }

        if ($addresses === []) {
            Notification::make()->danger()->title('Enter at least one IP address.')->send();

            return;
        }

        if (count($addresses) > self::SINGLE_MAX) {
            Notification::make()->danger()->title('Too many addresses')->body('Add at most ' . self::SINGLE_MAX . ' single IPs at once, or use the Range tab.')->send();

            return;
        }

        $this->runIpAdd($nodeId, array_values($addresses), $label, $mode, $maxInstances, 'ip.add', count($addresses) . ' single IP(s)');
    }

    /** CIDR block: one control-plane call, the control plane expands the block. */
    private function addCidr(string $nodeId, string $cidr, string $label, string $mode, ?int $maxInstances): void
    {
        if ($cidr === '' || !IpPools::isCidr($cidr)) {
            Notification::make()->danger()->title('Enter a valid CIDR block, e.g. 203.0.113.0/29.')->send();

            return;
        }

        $payload = ['cidr' => $cidr, 'label' => $label, 'mode' => $mode];
        if ($mode === 'oversell' && $maxInstances !== null) {
            $payload['max_instances'] = $maxInstances;
        }

        $client = $this->clientOrFail();

        try {
            $client->addIps($nodeId, $payload);
        } catch (ControlPlaneException $e) {
            AuditLog::record('ip.add', 'node', $nodeId, 'failed', ['address' => $cidr, 'error' => $e->getMessage()]);
            Notification::make()->danger()->title('Could not add the CIDR block')->body($e->getMessage())->send();

            return;
        }

        AuditLog::record('ip.add', 'node', $nodeId, 'success', ['address' => $cidr, 'mode' => $mode]);
        $this->clearIpInputs($nodeId);
        $this->refreshNode($nodeId);
        Notification::make()->success()->title('CIDR block added.')->send();
    }

    /**
     * Register a list of single addresses, one control-plane call per address.
     * Addresses the control plane already has are counted as "already registered";
     * a connection failure stops the run.
     *
     * @param  list<string>  $addresses
     */
    private function runIpAdd(string $nodeId, array $addresses, string $label, string $mode, ?int $maxInstances, string $auditAction, string $input): void
    {
        $rows = [];
        foreach ($addresses as $i => $address) {
            $rows[] = [
                'line' => $i + 1,
                'address' => $address,
                'label' => $label,
                'mode' => $mode,
                'max_instances' => $maxInstances,
                'status' => 'ok',
                'message' => '',
            ];
        }

        $client = $this->clientOrFail();

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        try {
            $rows = IpImport::execute($client, $nodeId, $rows);
        } catch (Throwable $e) {
            AuditLog::record($auditAction, 'node', $nodeId, 'failed', ['input' => $input, 'error' => $e->getMessage()]);
            Notification::make()->danger()->title('Could not add IPs')->body($e->getMessage())->send();

            return;
        }

        $counts = array_count_values(array_column($rows, 'status'));
        $added = $counts['imported'] ?? 0;
        $already = $counts['conflict'] ?? 0;
        $failed = ($counts['failed'] ?? 0) + ($counts['skipped'] ?? 0);

        AuditLog::record($auditAction, 'node', $nodeId, $failed > 0 ? 'failed' : 'success', [
            'input' => $input, 'mode' => $mode, 'total' => count($rows), 'counts' => $counts,
        ]);

        if ($added > 0 || $already > 0) {
            $this->clearIpInputs($nodeId);
            $this->refreshNode($nodeId);
        }

        $summary = $added . ' of ' . count($rows) . ' IP(s) added'
            . ($already > 0 ? ', ' . $already . ' already registered' : '')
            . ($failed > 0 ? ', ' . $failed . ' failed' : '') . '.';

        if ($failed > 0) {
            $firstError = collect($rows)->first(fn ($r) => in_array($r['status'] ?? '', ['failed', 'skipped'], true))['message'] ?? '';
            Notification::make()->warning()->title('IPs partly added')->body(trim($summary . ' ' . $firstError))->send();
        } else {
            Notification::make()->success()->title('IPs added')->body($summary)->send();
        }
    }

    /** Clear the address boxes but keep the chosen tab, label, mode and max instances. */
    private function clearIpInputs(string $nodeId): void
    {
        foreach (['singles', 'range_first', 'range_last', 'cidr'] as $key) {
            unset($this->ipForm[$nodeId][$key]);
        }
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
            AuditLog::record('ip.update', 'ip', $ipId, 'failed', ['error' => $e->getMessage()]);
            Notification::make()->danger()->title('Could not update IP')->body($e->getMessage())->send();

            return;
        }

        AuditLog::record('ip.update', 'ip', $ipId, 'success', ['mode' => $mode]);
        $this->refreshNode($nodeId);
        Notification::make()->success()->title('IP updated.')->send();
    }

    public function setIpFilter(string $filter): void
    {
        $this->ipFilter = in_array($filter, ['all', 'active', 'free'], true) ? $filter : 'all';
    }

    /** @param  list<string>  $ids */
    public function selectIps(array $ids): void
    {
        $this->selectedIps = array_values(array_unique(array_map('strval', $ids)));
    }

    public function clearIps(): void
    {
        $this->selectedIps = [];
    }

    private const BULK_LIMIT = 50;

    /**
     * Apply one action to every ticked IP of a node: dedicated | oversell | delete.
     * IPs the action does not fit (already in that mode) are skipped and counted, never forced. At most BULK_LIMIT IPs per run; the rest stay ticked.
     */
    public function bulkIps(string $nodeId, string $action): void
    {
        Gate::authorize('has-permission', 'admin.proxtree.manage');

        if (!in_array($action, ['dedicated', 'oversell', 'delete'], true)) {
            return;
        }

        $node = $this->expandedNodes[$nodeId] ?? null;
        $client = $this->client();
        if (!$node || !$client || !$this->serverId) {
            return;
        }

        $byId = [];
        foreach ($node['ips'] ?? [] as $ip) {
            $byId[(string) ($ip['id'] ?? '')] = $ip;
        }
        $ids = array_values(array_filter($this->selectedIps, fn ($id) => isset($byId[(string) $id])));
        if ($ids === []) {
            Notification::make()->warning()->title('No IPs selected')->send();

            return;
        }

        $batch = array_slice($ids, 0, self::BULK_LIMIT);
        $max = (int) ($this->ipForm[$nodeId]['max_instances'] ?? 10);
        $max = $max > 0 ? $max : 10;
        $done = [];
        $ok = 0;
        $skipped = 0;
        $failed = 0;
        $firstError = '';

        foreach ($batch as $id) {
            $ip = $byId[$id];
            $address = (string) ($ip['address'] ?? '');
            $done[] = $id;

            try {
                switch ($action) {
                    case 'dedicated':
                    case 'oversell':
                        if (($ip['mode'] ?? 'oversell') === $action) {
                            $skipped++;
                            continue 2;
                        }
                        $client->patchIp($id, $action === 'dedicated' ? ['mode' => 'dedicated'] : ['mode' => 'oversell', 'max_instances' => $max]);
                        break;
                    case 'delete':
                        $client->deleteIp($id);
                        break;
                }
                $ok++;
            } catch (Throwable $e) {
                $failed++;
                $firstError = $firstError !== '' ? $firstError : $address . ': ' . $e->getMessage();
            }
        }

        AuditLog::record('ip.bulk.' . $action, 'node', $nodeId, $failed === 0 ? 'success' : 'failed', [
            'selected' => count($ids), 'ok' => $ok, 'skipped' => $skipped, 'failed' => $failed, 'error' => $firstError,
        ]);

        $this->selectedIps = array_values(array_diff($this->selectedIps, $done));
        $this->refreshNode($nodeId);

        $left = count($ids) - count($batch);
        $body = $ok . ' done · ' . $skipped . ' skipped · ' . $failed . ' failed'
            . ($left > 0 ? ' · ' . $left . ' more still selected (max ' . self::BULK_LIMIT . ' per run)' : '')
            . ($firstError !== '' ? '. First error: ' . $firstError : '');
        $note = Notification::make()->title('Bulk ' . $action . ' finished')->body($body);
        ($failed > 0 ? ($ok > 0 ? $note->warning() : $note->danger()) : $note->success())->send();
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
                    AuditLog::record('node.delete', 'node', $arguments['id'] ?? null, 'failed', ['error' => $e->getMessage()]);
                    Notification::make()->danger()->title('Could not delete node')->body($e->getMessage())->send();

                    return;
                }

                AuditLog::record('node.delete', 'node', $arguments['id'] ?? null, 'success');
                unset($this->expandedNodes[$arguments['id']]);
                $this->loadNodes();
                Notification::make()->success()->title('Node deleted.')->send();
            });
    }

    /**
     * Force delete: removes the node even while proxies are running on it. The
     * control plane drops the node, its IPs and every proxy instance on it; the
     * customers' services are cleaned up here afterwards.
     */
    public function forceDeleteNodeAction(): Action
    {
        return Action::make('forceDeleteNode')
            ->requiresConfirmation()
            ->modalHeading('Force delete node')
            ->modalDescription('DANGER: deletes the node, all of its IPs AND every proxy running on it, even if customers are using them. This cannot be undone. Use the normal Delete if the node has no running proxies.')
            ->modalSubmitActionLabel('Force delete')
            ->color('danger')
            ->action(function (array $arguments): void {
                Gate::authorize('has-permission', 'admin.proxtree.manage');

                $nodeId = (string) ($arguments['id'] ?? '');
                if ($nodeId === '') {
                    return;
                }

                $client = $this->clientOrFail();

                // Remember which proxies live on this node, to clean the services afterwards.
                $before = [];
                try {
                    foreach ($client->allProxies()['instances'] ?? [] as $instance) {
                        $onNode = (string) ($instance['node_id'] ?? ($instance['node']['id'] ?? ''));
                        if ($onNode === $nodeId && !empty($instance['id'])) {
                            $before[] = (string) $instance['id'];
                        }
                    }
                } catch (Throwable) {
                    // the node is deleted anyway; leftovers show up under Orphans
                }

                try {
                    $client->deleteNode($nodeId, true);
                } catch (ControlPlaneException $e) {
                    if (!$e->isNotFound()) {
                        AuditLog::record('node.force_delete', 'node', $nodeId, 'failed', ['error' => $e->getMessage()]);
                        Notification::make()->danger()->title('Could not force delete node')->body($e->getMessage())->send();

                        return;
                    }
                }

                // Only forget proxies the control plane really no longer has.
                $forgotten = 0;
                if ($before !== []) {
                    try {
                        $alive = array_column($client->allProxies()['instances'] ?? [], 'id');
                        foreach (array_diff($before, $alive) as $instanceId) {
                            if (ProxTreeProvisioner::forgetInstance($instanceId) !== null) {
                                $forgotten++;
                            }
                        }
                    } catch (Throwable) {
                    }
                }

                AuditLog::record('node.force_delete', 'node', $nodeId, 'success', ['proxies_on_node' => count($before), 'services_cleaned' => $forgotten]);
                unset($this->expandedNodes[$nodeId]);
                $this->loadNodes();
                Notification::make()->success()->title('Node force deleted.')
                    ->body($before !== [] ? count($before) . ' proxy(ies) were on it; ' . $forgotten . ' removed from customer services.' : null)
                    ->send();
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
                    AuditLog::record('ip.delete', 'ip', $arguments['id'] ?? null, 'failed', ['error' => $e->getMessage()]);
                    Notification::make()->danger()->title('Could not delete IP')->body($e->getMessage())->send();

                    return;
                }

                AuditLog::record('ip.delete', 'ip', $arguments['id'] ?? null, 'success', ['node_id' => $arguments['nodeId'] ?? null]);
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
