<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use App\Helpers\ExtensionHelper;
use App\Models\Server;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ControlPlaneClient
{
    private string $baseUrl;

    private int $timeout = 10;

    private ?int $serverId = null;

    public function __construct(
        string $baseUrl,
        private string $token,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /**
     * Build a client from a Paymenter Server (extension) row's decrypted settings.
     *
     * @throws Exception when the row is not fully configured
     */
    public static function forServer(Server $server): self
    {
        $settings = ExtensionHelper::settingsToArray($server->settings);

        $url = $settings['url'] ?? null;
        $token = $settings['api_token'] ?? null;

        if (!$url || !$token) {
            throw new Exception('ProxTree server "' . $server->name . '" is missing its control plane URL or API token');
        }

        $client = new self($url, $token);
        $client->serverId = (int) $server->id;

        return $client;
    }

    /**
     * Same client with a different request timeout (storefront paths use a
     * short one so a down control plane never stalls add-to-cart / checkout).
     */
    public function withTimeout(int $seconds): static
    {
        $clone = clone $this;
        $clone->timeout = max(1, $seconds);

        return $clone;
    }

    /**
     * True for plain http:// to a public address: the admin token would travel
     * unencrypted. Private ranges, loopback and single-label / .local / .internal
     * hosts are treated as a trusted network.
     */
    public static function isInsecurePublicUrl(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'http') {
            return false;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '' || $host === 'localhost') {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return str_contains($host, '.') && !str_ends_with($host, '.local') && !str_ends_with($host, '.internal') && !str_ends_with($host, '.lan');
    }

    public function nodes(): array
    {
        return $this->request('get', '/v1/nodes');
    }

    public function node(string $id): array
    {
        return $this->request('get', '/v1/nodes/' . $id);
    }

    public function createNode(array $data): array
    {
        return $this->request('post', '/v1/nodes', $data, Str::random(32));
    }

    public function deleteNode(string $id, bool $force = false): array
    {
        // $data becomes the query string (send() appends it to the URL for DELETE).
        return $this->request('delete', '/v1/nodes/' . $id, $force ? ['force' => 'true'] : [], Str::random(32));
    }

    public function addIps(string $nodeId, array $data): array
    {
        return $this->request('post', '/v1/nodes/' . $nodeId . '/ips', $data, Str::random(32));
    }

    public function patchIp(string $id, array $data): array
    {
        return $this->request('patch', '/v1/ips/' . $id, $data, Str::random(32));
    }

    public function deleteIp(string $id): array
    {
        return $this->request('delete', '/v1/ips/' . $id, [], Str::random(32));
    }

    public function availability(?string $location, int $ipCount, ?string $protocol = null, int $instancesPerIP = 1, ?string $ipMode = null, ?string $ipPool = null): array
    {
        $data = ['ip_count' => $ipCount];
        if ($location) {
            $data['location'] = $location;
        }
        if ($protocol) {
            $data['protocol'] = $protocol;
        }
        if ($instancesPerIP > 1) {
            $data['instances_per_ip'] = $instancesPerIP;
        }
        if ($ipMode !== null && $ipMode !== '' && $ipMode !== 'any') {
            $data['ip_mode'] = $ipMode;
        }
        if ($ipPool) {
            // CIDR the sold IPs must come from. Requires control-plane support.
            $data['ip_pool'] = $ipPool;
        }

        return $this->request('post', '/v1/availability/check', $data);
    }

    public function createProxies(array $data, string $idempotencyKey): array
    {
        return $this->request('post', '/v1/proxies', $data, $idempotencyKey);
    }

    public function proxies(array $query = []): array
    {
        return $this->request('get', '/v1/proxies', $query);
    }

    /**
     * Does this proxy instance still hold its IP? Not when it is deleted / failed, nor when it has
     * expired: the control plane frees the IP at expires_at (status "expired" or about to be swept),
     * while its record can stay in the list for a while. Suspended and stopped proxies keep the IP.
     *
     * @param  array<string, mixed>  $instance
     */
    public static function occupiesIp(array $instance): bool
    {
        $status = strtolower((string) ($instance['status'] ?? ''));
        if (in_array($status, ['deleted', 'terminated', 'failed', 'removed', 'expired', 'deleting', 'cancelled', 'canceled'], true)) {
            return false;
        }

        $expires = $instance['expires_at'] ?? null;
        if (is_string($expires) && $expires !== '') {
            $at = strtotime($expires);
            if ($at !== false && $at <= time()) {
                return false;
            }
        }

        return true;
    }

    /** Notes about the last allProxies() call (shown on the Proxies page). */
    public array $listNotes = [];

    /**
     * Pagination hints in a list response, wherever the control plane puts them.
     *
     * @return array{total: ?int, cursor: ?string, cursor_params: array<string, string>, more: bool}
     */
    private static function pageInfo(array $response): array
    {
        $sources = [$response];
        foreach (['pagination', 'meta', 'paging', 'links', 'page_info'] as $key) {
            if (is_array($response[$key] ?? null)) {
                $sources[] = $response[$key];
            }
        }

        $total = null;
        $cursor = null;
        $params = [];
        $more = false;

        foreach ($sources as $source) {
            foreach (['total', 'total_count', 'total_items', 'totalItems'] as $key) {
                if ($total === null && isset($source[$key]) && is_numeric($source[$key])) {
                    $total = (int) $source[$key];
                }
            }
            foreach (['has_more', 'hasMore', 'more'] as $key) {
                if (!empty($source[$key])) {
                    $more = true;
                }
            }
            if ($cursor !== null) {
                continue;
            }
            foreach (['next_cursor' => 'cursor', 'nextCursor' => 'cursor', 'next_page_token' => 'page_token', 'nextPageToken' => 'page_token', 'cursor' => 'cursor', 'next' => 'cursor', 'after' => 'after'] as $key => $param) {
                $value = $source[$key] ?? null;
                if (!is_string($value) || $value === '') {
                    continue;
                }
                if (preg_match('#^https?://#i', $value)) {
                    // a full "next" URL: reuse its query string
                    parse_str((string) parse_url($value, PHP_URL_QUERY), $query);
                    $params = array_map('strval', array_filter($query, 'is_scalar'));
                    $cursor = $value;
                } else {
                    $params = [$param => $value];
                    $cursor = $value;
                }
                break;
            }
        }

        return ['total' => $total, 'cursor' => $cursor, 'cursor_params' => $params, 'more' => $more];
    }

    /**
     * Every proxy instance, following whatever pagination the control plane uses
     * (cursor, offset / skip / start or page) so long lists are not silently cut off.
     * The result has the shape of proxies(): 'instances' holds the merged, de-duplicated
     * list. If the control plane still returns only its first page, the list is rebuilt
     * service by service (external_ref filter), which every control plane supports.
     *
     * @return array<string, mixed>
     */
    public function allProxies(array $query = []): array
    {
        $this->listNotes = [];

        try {
            $first = $this->proxies($query + ['limit' => 1000]);
        } catch (ControlPlaneException $e) {
            $first = $this->proxies($query);
        }

        $instances = [];
        $seen = [];
        $merge = function (array $list) use (&$instances, &$seen): int {
            $new = 0;
            foreach ($list as $instance) {
                if (!is_array($instance)) {
                    continue;
                }
                $key = (string) ($instance['id'] ?? '') !== '' ? (string) $instance['id'] : md5((string) json_encode($instance));
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $instances[] = $instance;
                $new++;
            }

            return $new;
        };

        $firstList = is_array($first['instances'] ?? null) ? $first['instances'] : [];
        $merge($firstList);
        $limit = count($firstList);
        $info = self::pageInfo($first);
        $total = $info['total'];
        $cursor = $info['cursor'];
        $cursorParams = $info['cursor_params'];

        $this->listNotes[] = 'first page ' . $limit . ($total !== null ? ' of ' . $total : '');

        $roundSizes = [50, 100, 200, 250, 500, 1000];
        $moreHint = $cursor !== null || $info['more']
            || ($total !== null && count($instances) < $total)
            || in_array($limit, $roundSizes, true);

        if ($limit > 0 && $moreHint) {
            $schemes = [
                'offset' => fn (int $n, int $p) => ['offset' => $n],
                'skip' => fn (int $n, int $p) => ['skip' => $n],
                'start' => fn (int $n, int $p) => ['start' => $n],
                'page' => fn (int $n, int $p) => ['page' => $p],
                'page+per_page' => fn (int $n, int $p) => ['page' => $p, 'per_page' => $limit],
            ];
            $working = null;

            for ($round = 0; $round < 40; $round++) {
                if ($cursor !== null) {
                    try {
                        $response = $this->proxies($query + ['limit' => $limit] + $cursorParams);
                    } catch (ControlPlaneException $e) {
                        break;
                    }
                    $new = $merge(is_array($response['instances'] ?? null) ? $response['instances'] : []);
                    $next = self::pageInfo($response);
                    $cursor = $next['cursor'] !== $cursor ? $next['cursor'] : null;
                    $cursorParams = $next['cursor_params'];
                    if ($new === 0 || $cursor === null) {
                        $this->listNotes[] = 'cursor pagination';
                        break;
                    }

                    continue;
                }

                $n = count($instances);
                $page = intdiv($n, $limit) + 1;
                $new = 0;
                foreach ($working !== null ? [$working] : array_keys($schemes) as $name) {
                    try {
                        $response = $this->proxies($query + ['limit' => $limit] + $schemes[$name]($n, $page));
                    } catch (ControlPlaneException $e) {
                        continue;
                    }
                    $new = $merge(is_array($response['instances'] ?? null) ? $response['instances'] : []);
                    if ($new > 0) {
                        if ($working === null) {
                            $this->listNotes[] = 'pagination by ' . $name;
                        }
                        $working = $name;
                        $next = self::pageInfo($response);
                        if ($next['cursor'] !== null) {
                            $cursor = $next['cursor'];
                            $cursorParams = $next['cursor_params'];
                        }

                        break;
                    }
                }

                if ($new === 0 || ($total !== null && count($instances) >= $total)) {
                    break;
                }
            }
        }

        // Still only the first page (or short of the reported total)? Rebuild from the services.
        $count = count($instances);
        $truncated = $limit > 0 && $query === [] && (
            ($total !== null && $count < $total)
            || ($total === null && $count === $limit && in_array($limit, $roundSizes, true))
        );
        if ($truncated) {
            $this->listNotes[] = 'list cut off at ' . $count . ' — rebuilt per service';
            try {
                $extra = SafeCache::remember('proxtree_list_by_service_' . (int) $this->serverId, 45, fn () => $this->listByService());
                $added = $merge($extra);
                $this->listNotes[] = '+' . $added . ' from services';
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return ['instances' => $instances] + $first;
    }

    /**
     * Proxy instances of every active Paymenter service of this server, fetched with the
     * external_ref filter (20 requests at a time).
     *
     * @return list<array<string, mixed>>
     */
    private function listByService(): array
    {
        $ids = \App\Models\Service::query()
            ->whereNotIn('status', ['cancelled', 'canceled', 'terminated'])
            ->when($this->serverId, fn ($q) => $q->whereHas('product', fn ($p) => $p->where('server_id', $this->serverId)))
            ->pluck('id')
            ->all();

        $out = [];
        foreach (array_chunk($ids, 20) as $chunk) {
            $responses = Http::pool(fn (\Illuminate\Http\Client\Pool $pool) => array_map(
                fn ($id) => $pool->as('s' . $id)
                    ->withToken($this->token)
                    ->acceptJson()
                    ->connectTimeout(3)
                    ->timeout($this->timeout)
                    ->get($this->baseUrl . '/v1/proxies', ['external_ref' => 'paymenter-service-' . $id, 'limit' => 100]),
                $chunk,
            ));

            foreach ($responses as $response) {
                if ($response instanceof Response && $response->successful()) {
                    foreach ($response->json('instances') ?? [] as $instance) {
                        if (is_array($instance)) {
                            $out[] = $instance;
                        }
                    }
                }
            }
        }

        return $out;
    }

    public function proxyStatus(string $id): array
    {
        return $this->request('get', '/v1/proxies/' . $id . '/status');
    }

    public function suspend(string $id): array
    {
        return $this->request('post', '/v1/proxies/' . $id . '/suspend', [], 'proxy-' . $id . '-suspend-' . Str::random(16));
    }

    public function resume(string $id): array
    {
        return $this->request('post', '/v1/proxies/' . $id . '/resume', [], 'proxy-' . $id . '-resume-' . Str::random(16));
    }

    public function extend(string $id, string $expiresAt): array
    {
        return $this->request('post', '/v1/proxies/' . $id . '/extend', ['expires_at' => $expiresAt], 'proxy-' . $id . '-extend-' . $expiresAt);
    }

    public function deleteProxy(string $id, bool $force = false): array
    {
        // Query params go through $data (see deleteNode).
        return $this->request('delete', '/v1/proxies/' . $id, $force ? ['force' => 'true'] : [], 'proxy-' . $id . '-delete-' . Str::random(16));
    }

    public function resetCredentials(string $id, array $data = []): array
    {
        return $this->request('post', '/v1/proxies/' . $id . '/credentials/reset', $data, Str::random(32));
    }

    public function requestRotation(string $id, ?string $reason = null): array
    {
        return $this->request('post', '/v1/proxies/' . $id . '/rotation', ['reason' => $reason ?? ''], 'proxy-' . $id . '-rotation-' . Str::random(16));
    }

    public function rotations(?string $status = null): array
    {
        // Query params go through $data (see deleteNode).
        return $this->request('get', '/v1/rotations', $status ? ['status' => $status] : []);
    }

    public function resolveRotation(string $id, string $action): array
    {
        return $this->request('post', '/v1/rotations/' . $id . '/resolve', ['action' => $action], 'rotation-' . $id . '-resolve-' . $action);
    }

    /**
     * @throws ControlPlaneException on any non-2xx response or transport failure
     */
    private function request(string $method, string $path, array $data = [], ?string $idempotencyKey = null): array
    {
        $request = Http::withToken($this->token)
            ->acceptJson()
            ->connectTimeout(min(3, $this->timeout))
            ->timeout($this->timeout);

        if ($idempotencyKey) {
            $request = $request->withHeaders(['Idempotency-Key' => $idempotencyKey]);
        }

        $response = $this->send($request, $method, $this->baseUrl . $path, $data);

        if (!$response->successful()) {
            $error = $response->json('error');
            $code = is_array($error) ? (string) ($error['code'] ?? '') : '';
            $message = is_array($error) ? (string) ($error['message'] ?? '') : '';

            $failure = new ControlPlaneException(
                'ProxTree control plane error (' . $response->status() . ($code !== '' ? ' ' . $code : '') . ')' . ($message !== '' ? ': ' . Str::limit($message, 200) : ''),
                $response->status(),
                $code,
            );

            // 404 / 409 / 422 are normal control flow (already suspended, out of capacity…);
            // only server errors and auth problems belong on the API error dashboard.
            if ($response->status() >= 500 || in_array($response->status(), [401, 403], true)) {
                ApiErrors::record($this->serverId, strtoupper($method) . ' ' . $path, $failure);
            }

            throw $failure;
        }

        return $response->json() ?? [];
    }

    /**
     * @throws ControlPlaneException on transport failure
     */
    private function send(PendingRequest $request, string $method, string $url, array $data): Response
    {
        // Reads are safe to repeat: one quick retry rides out a dropped connection.
        $attempts = $method === 'get' ? 2 : 1;

        for ($attempt = 1; ; $attempt++) {
            try {
                return match ($method) {
                    'get' => $request->get($url, $data),
                    // Laravel sends DELETE $data as a request BODY, not as a query string, so the
                    // control plane never saw ?force=true. Put it in the URL instead.
                    'delete' => $request->delete($data === [] ? $url : $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($data)),
                    default => $request->$method($url, $data ?: new \stdClass),
                };
            } catch (ControlPlaneException $e) {
                throw $e;
            } catch (\Throwable $e) {
                if ($attempt < $attempts) {
                    usleep(200_000);

                    continue;
                }

                // Connection/timeout errors: never leak the URL's credentials or the token.
                $failure = new ControlPlaneException('ProxTree control plane unreachable: ' . Str::limit($e->getMessage(), 200));
                ApiErrors::record($this->serverId, strtoupper($method) . ' ' . (string) parse_url($url, PHP_URL_PATH), $failure);

                throw $failure;
            }
        }
    }
}
