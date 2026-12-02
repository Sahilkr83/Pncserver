<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Property;
use App\Models\Server;
use App\Models\Service;
use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeLog;

class ProxTreeProvisioner
{
    public const INSTANCES_KEY = 'proxtree_instances';

    public const CREATE_NONCE_KEY = 'proxtree_create_nonce';

    public const PROPERTY_PREFIX = 'proxtree_';

    /** Checkout field / service property holding the IP the customer picked ('auto' = none). */
    public const CHOSEN_IP_KEY = 'proxtree_ip';

    /** Checkout field / service property holding the node id the customer picked ('auto' = none). */
    public const CHOSEN_NODE_KEY = 'proxtree_node';

    public const ROTATION_LOG_KEY = 'proxtree_rotation_log';

    /** JSON list of instance ids an admin suspended; the customer cannot start these. */
    public const ADMIN_SUSPENDED_KEY = 'proxtree_admin_suspended';

    /** One property per instance id -> owning service id (indexed lookup; the instance JSON is encrypted). */
    public const REF_PREFIX = 'proxtree_ref_';

    private const SEALED = 'enc:';

    /**
     * Build a control-plane client for the server row the service's product points at.
     *
     * @throws Exception when the product has no (configured) server
     */
    public static function clientFor(Service $service): ControlPlaneClient
    {
        $server = $service->product?->server;

        if (!$server) {
            throw new Exception('No server assigned to this product');
        }

        return ControlPlaneClient::forServer($server);
    }

    /**
     * Decoded instance array stored on the service ([] when unprovisioned).
     */
    public static function instances(Service $service): array
    {
        return self::decodeInstances($service->properties->firstWhere('key', self::INSTANCES_KEY)?->value);
    }

    /**
     * Instances read straight from the database (bypasses the loaded
     * relation). Used inside the per-service lock so a read-modify-write
     * never starts from a stale copy.
     */
    private static function freshInstances(Service $service): array
    {
        return self::decodeInstances($service->properties()->where('key', self::INSTANCES_KEY)->value('value'));
    }

    /**
     * Credentials are stored encrypted (prefix "enc:"); older plaintext JSON
     * is still readable until migrateStoredCredentials() has run.
     */
    private static function decodeInstances(?string $raw): array
    {
        if (!$raw) {
            return [];
        }

        if (str_starts_with($raw, self::SEALED)) {
            try {
                $raw = Crypt::decryptString(substr($raw, strlen(self::SEALED)));
            } catch (Throwable $e) {
                report($e);

                return [];
            }
        }

        $instances = json_decode($raw, true);

        return is_array($instances) ? $instances : [];
    }

    /**
     * Self-heal: copy the CURRENT ip/port of every instance in $remote (control-plane proxy
     * list) into the stored copies on Paymenter services. A rotation that was accepted
     * anywhere (admin button, control-plane UI, API, an older add-on version) leaves the
     * stored copy on the OLD address; soldCountsByIp() then keeps that old IP "sold"/active
     * forever. Cheap: only services whose stored ip/port really differ are rewritten.
     *
     * @param  array<int, array<string, mixed>>  $remote  instances from allProxies()['instances']
     * @return int number of stored instances corrected
     */
    public static function healStoredIps(array $remote): int
    {
        $fresh = [];
        $remoteIds = [];
        $byRef = [];
        foreach ($remote as $instance) {
            $id = (string) ($instance['id'] ?? '');
            if ($id !== '') {
                $remoteIds[$id] = true;
            }
            if (!empty($instance['external_ref']) && is_string($instance['external_ref'])) {
                $byRef[$instance['external_ref']][] = $instance;
            }
            $ip = '';
            foreach (['ip', 'ip_address', 'public_ip', 'address', 'bind_ip'] as $key) {
                if (!empty($instance[$key]) && is_string($instance[$key])) {
                    $ip = $instance[$key];
                    break;
                }
            }
            if ($id !== '' && $ip !== '') {
                $fresh[$id] = ['ip' => $ip, 'port' => $instance['port'] ?? null];
            }
        }
        if ($fresh === [] && $byRef === []) {
            return 0;
        }

        $norm = fn ($address) => (string) (@inet_ntop((string) @inet_pton(trim((string) $address))) ?: trim((string) $address));
        $healed = 0;

        try {
            $serviceIds = [];
            Service::query()
                ->whereNotIn('status', ['cancelled', 'canceled', 'terminated'])
                ->select('id')
                ->chunkById(500, function ($services) use (&$serviceIds, $fresh, $norm, $remoteIds, $byRef): void {
                    $rows = Property::where('model_type', Service::class)
                        ->where('key', self::INSTANCES_KEY)
                        ->whereIn('model_id', $services->pluck('id')->all())
                        ->get(['model_id', 'value']);

                    foreach ($rows as $row) {
                        foreach (self::decodeInstances((string) $row->value) as $instance) {
                            // stored id gone from the control plane but the service has another live instance
                            if (($instance['id'] ?? '') !== '' && !isset($remoteIds[(string) $instance['id']])
                                && isset($byRef['paymenter-service-' . $row->model_id])) {
                                $serviceIds[(int) $row->model_id] = true;
                            }

                            $remoteInstance = $fresh[$instance['id'] ?? ''] ?? null;
                            if ($remoteInstance && ($norm($instance['ip'] ?? '') !== $norm($remoteInstance['ip'])
                                || ($remoteInstance['port'] !== null && (string) ($instance['port'] ?? '') !== (string) $remoteInstance['port']))) {
                                $serviceIds[(int) $row->model_id] = true;
                            }
                        }
                    }
                });

            foreach (array_keys($serviceIds) as $serviceId) {
                $service = Service::with('properties')->find($serviceId);
                if (!$service) {
                    continue;
                }

                self::withLock($service, function () use ($service, $fresh, $norm, $byRef, &$healed): void {
                    $stored = self::freshInstances($service);
                    $changed = false;
                    foreach ($stored as &$instance) {
                        $remoteInstance = $fresh[$instance['id'] ?? ''] ?? null;
                        if (!$remoteInstance) {
                            continue;
                        }
                        if ($norm($instance['ip'] ?? '') !== $norm($remoteInstance['ip'])) {
                            self::noteReleased($service, $instance['ip'] ?? null, $remoteInstance['ip']);
                            $instance['ip'] = $remoteInstance['ip'];
                            $changed = true;
                            $healed++;
                        }
                        if ($remoteInstance['port'] !== null && (string) ($instance['port'] ?? '') !== (string) $remoteInstance['port']) {
                            $instance['port'] = $remoteInstance['port'];
                            $changed = true;
                        }
                    }
                    unset($instance);

                    [$stored, $replaced, $left] = self::reconcileReplaced($stored, $byRef[self::externalRef($service)] ?? []);
                    if ($replaced !== []) {
                        $changed = true;
                        $healed++;
                    }
                    foreach ($left as $leftIp) {
                        self::noteReleased($service, $leftIp);
                    }

                    if ($changed) {
                        self::storeInstances($service, $stored);
                        foreach ($replaced as $oldId) {
                            $service->properties()->where('key', self::REF_PREFIX . $oldId)->delete();
                        }
                        $service->unsetRelation('properties');
                    }
                });
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $healed;
    }

    /**
     * The expiry the CONTROL PLANE gets for a service: the service's expiry date plus the grace
     * days (Settings → "Keep proxy after expiry"), so the proxy is not deleted on the due date:
     * Paymenter suspends the service then and cancels / terminates it after its own grace period.
     */
    public static function cpExpiry(?Service $service): ?\Illuminate\Support\Carbon
    {
        if (!$service || !$service->expires_at) {
            return null;
        }

        $serverId = $service->product?->server?->id;
        $days = (int) AddonSettings::get($serverId ? (int) $serverId : null, 'proxy_grace_days', 2);

        return \Illuminate\Support\Carbon::parse($service->expires_at)->addDays(max(0, $days));
    }

    public static function cpExpiryString(?Service $service): ?string
    {
        return self::cpExpiry($service)?->toRfc3339String();
    }

    /** @var array<string, list<int>> IP => service ids whose stored proxy is gone on the control plane (last soldCountsByIp call) */
    public static array $lastStale = [];

    /**
     * Sold proxies per IP, straight from the Paymenter database: every instance stored
     * on a service that is not cancelled counts as one sold proxy on its IP. Does not
     * depend on the control plane, so it is complete even when the proxy list is cut off.
     *
     * @return array<string, int> normalized IP => number of sold proxies
     */
    public static function soldCountsByIp(?array $remote = null): array
    {
        $counts = [];
        self::$lastStale = [];

        // With the control plane's proxy list, a stored instance whose id is no longer live there
        // (deleted / expired / failed on the control plane) does not occupy its IP any more, so
        // it must not keep the IP marked Active. An empty list is not trusted (control plane
        // unreachable or cut off): then every stored instance counts, as before.
        $liveIds = null;
        if ($remote !== null && $remote !== []) {
            $liveIds = [];
            foreach ($remote as $remoteInstance) {
                $remoteId = (string) ($remoteInstance['id'] ?? '');
                if ($remoteId === '' || !ControlPlaneClient::occupiesIp((array) $remoteInstance)) {
                    continue;
                }
                $liveIds[$remoteId] = true;
            }
        }

        Service::query()
            ->whereNotIn('status', ['cancelled', 'canceled', 'terminated'])
            ->select('id')
            ->chunkById(500, function ($services) use (&$counts, $liveIds): void {
                $rows = Property::where('model_type', Service::class)
                    ->where('key', self::INSTANCES_KEY)
                    ->whereIn('model_id', $services->pluck('id')->all())
                    ->get(['model_id', 'value']);

                foreach ($rows as $row) {
                    foreach (self::decodeInstances((string) $row->value) as $instance) {
                        $ip = trim((string) ($instance['ip'] ?? ''));
                        if ($ip === '') {
                            continue;
                        }
                        $norm = (string) (@inet_ntop((string) @inet_pton($ip)) ?: $ip);
                        if ($liveIds !== null && (string) ($instance['id'] ?? '') !== '' && !isset($liveIds[(string) $instance['id']])) {
                            self::$lastStale[$norm][] = (int) $row->model_id; // gone on the control plane: not sold
                            continue;
                        }
                        $counts[$norm] = ($counts[$norm] ?? 0) + 1;
                    }
                }
            });

        return $counts;
    }

    private static function seal(string $plain): string
    {
        return self::SEALED . Crypt::encryptString($plain);
    }

    /**
     * Run $callback holding a per-service lock so concurrent read-modify-write
     * cycles (credential reset vs. dashboard sync) cannot overwrite each other.
     * Degrades to running unlocked when the cache store has no lock support.
     */
    private static function withLock(Service $service, callable $callback): mixed
    {
        try {
            $lock = Cache::lock('proxtree-service-' . $service->id, 30);
            $lock->block(10);
        } catch (LockTimeoutException $e) {
            throw new Exception('Another update of this proxy is in progress, please try again in a moment.');
        } catch (Throwable $e) {
            report($e);

            return $callback();
        }

        try {
            return $callback();
        } finally {
            try {
                $lock->release();
            } catch (Throwable $e) {
                // lock expired on its own
            }
        }
    }

    /**
     * Encrypt credentials stored by releases before 1.4.1 and index instance ids.
     * Idempotent; run from upgraded() and (once) from MonitorJob.
     *
     * @return int rows converted
     */
    public static function migrateStoredCredentials(): int
    {
        $converted = 0;

        Property::where('model_type', Service::class)
            ->whereIn('key', [self::INSTANCES_KEY, 'proxtree_password'])
            ->orderBy('id')
            ->chunkById(100, function ($rows) use (&$converted) {
                foreach ($rows as $row) {
                    $value = (string) $row->value;
                    if ($value === '' || str_starts_with($value, self::SEALED)) {
                        continue;
                    }

                    if ($row->key === self::INSTANCES_KEY) {
                        $service = Service::find($row->model_id);
                        foreach (self::decodeInstances($value) as $instance) {
                            if ($service && !empty($instance['id'])) {
                                $service->properties()->updateOrCreate(
                                    ['key' => self::REF_PREFIX . $instance['id']],
                                    ['name' => 'ProxTree Instance Ref', 'value' => (string) $service->id],
                                );
                            }
                        }
                    }

                    $row->value = self::seal($value);
                    $row->save();
                    $converted++;
                }
            });

        return $converted;
    }


    /**
     * Optional credential-length hints from the server settings
     * (`username_length`, `password_length`; 0 / empty = control-plane default).
     * The control plane generates the credentials; these are only sent when set.
     *
     * @return array<string, int>
     */
    public static function credentialHints(?Server $server): array
    {
        $settings = Notifier::settingsFor($server);
        $hints = [];
        foreach (['username_length', 'password_length'] as $key) {
            $value = (int) ($settings[$key] ?? 0);
            if ($value >= 4 && $value <= 64) {
                $hints[$key] = $value;
            }
        }

        return $hints;
    }

    /**
     * POST /v1/proxies with the credential-length hints. A control plane that
     * rejects the unknown fields (HTTP 400/422 other than capacity) gets the
     * same request again without them, so an order never fails because of this.
     */
    public static function createWithHints(ControlPlaneClient $client, array $payload, string $idempotencyKey, array $hints): array
    {
        if ($hints === []) {
            return $client->createProxies($payload, $idempotencyKey);
        }

        try {
            return $client->createProxies($payload + $hints, $idempotencyKey . '-len');
        } catch (ControlPlaneException $e) {
            if (!in_array($e->status, [400, 422], true) || $e->isInsufficientCapacity()) {
                throw $e;
            }
            SafeLog::warning('ProxTree: control plane rejected the credential length fields, creating with its default length.');

            return $client->createProxies($payload, $idempotencyKey);
        }
    }

    /**
     * Credential reset with the length hints; retried without them if the
     * control plane rejects the unknown fields.
     */
    public static function resetWithHints(ControlPlaneClient $client, string $instanceId, ?Server $server): array
    {
        $hints = self::credentialHints($server);
        if ($hints === []) {
            return $client->resetCredentials($instanceId);
        }

        try {
            return $client->resetCredentials($instanceId, $hints);
        } catch (ControlPlaneException $e) {
            if (!in_array($e->status, [400, 422], true)) {
                throw $e;
            }

            return $client->resetCredentials($instanceId);
        }
    }

    /**
     * @return list<string> instance ids the admin has suspended on this service
     */
    public static function adminSuspendedIds(Service $service): array
    {
        $raw = Property::where('model_type', Service::class)
            ->where('model_id', $service->id)
            ->where('key', self::ADMIN_SUSPENDED_KEY)
            ->value('value');
        $list = $raw ? json_decode((string) $raw, true) : [];

        return is_array($list) ? array_values(array_filter(array_map('strval', $list))) : [];
    }

    public static function isAdminSuspended(Service $service, string $instanceId): bool
    {
        return in_array($instanceId, self::adminSuspendedIds($service), true);
    }

    public static function setAdminSuspended(Service $service, string $instanceId, bool $suspended): void
    {
        $ids = array_values(array_diff(self::adminSuspendedIds($service), [$instanceId]));
        if ($suspended) {
            $ids[] = $instanceId;
        }

        if ($ids === []) {
            Property::where('model_type', Service::class)
                ->where('model_id', $service->id)
                ->where('key', self::ADMIN_SUSPENDED_KEY)
                ->delete();
        } else {
            $service->properties()->updateOrCreate(
                ['key' => self::ADMIN_SUSPENDED_KEY],
                ['name' => 'ProxTree Admin Suspended', 'value' => json_encode(array_values(array_unique($ids)))],
            );
        }
        $service->unsetRelation('properties');
    }

    /**
     * Normalized plan config from a product's ProxTree settings.
     */
    public static function planConfig(Product $product): array
    {
        $settings = ExtensionHelper::settingsToArray($product->settings);

        return [
            'location' => ($location = trim((string) ($settings['location'] ?? ''))) !== '' ? $location : null,
            'ip_count' => max(1, (int) ($settings['ip_count'] ?? 1)),
            'instances_per_ip' => max(1, min(100, (int) ($settings['instances_per_ip'] ?? 1))),
            'ip_mode' => in_array(($settings['ip_mode'] ?? 'any'), ['any', 'dedicated', 'oversell'], true)
                ? ($settings['ip_mode'] ?? 'any')
                : 'any',
            'protocols' => self::protocolsFromSettings($settings),
            'max_conns' => max(0, (int) ($settings['max_conns'] ?? 0)),
            'new_conn_rate' => max(0, (int) ($settings['new_conn_rate'] ?? 0)),
            'ip_pool' => IpPools::isCidr((string) ($settings['ip_pool'] ?? '')) ? trim((string) $settings['ip_pool']) : null,
            'rotation_policy' => in_array(($settings['rotation_policy'] ?? 'manual'), ['manual', 'auto', 'disabled'], true)
                ? ($settings['rotation_policy'] ?? 'manual')
                : 'manual',
            'rotation_cooldown_hours' => max(0, (int) ($settings['rotation_cooldown_hours'] ?? 0)),
            'rotation_monthly_limit' => max(0, (int) ($settings['rotation_monthly_limit'] ?? 0)),
        ];
    }

    /**
     * Resolve the enabled protocols from a product's settings.
     *
     * v1.0.4+ stores one checkbox per protocol (`protocol_socks5`, …). Older
     * products stored a JSON array under `protocols`; that is still honoured as
     * a fallback so upgrading never silently changes a live plan.
     *
     * @param  array<string, mixed>  $settings
     * @return list<string>
     */
    private static function protocolsFromSettings(array $settings): array
    {
        $allowed = ['socks5', 'socks4', 'http'];

        $protocols = [];
        foreach ($allowed as $protocol) {
            if (self::truthy($settings['protocol_' . $protocol] ?? null)) {
                $protocols[] = $protocol;
            }
        }
        if ($protocols !== []) {
            return $protocols;
        }

        $legacy = $settings['protocols'] ?? null;
        if (is_string($legacy) && $legacy !== '') {
            $decoded = json_decode($legacy, true);
            $legacy = is_array($decoded) ? $decoded : preg_split('/[\s,]+/', $legacy);
        }
        if (is_array($legacy)) {
            $legacy = array_values(array_intersect(array_map('strval', $legacy), $allowed));
            if ($legacy !== []) {
                return $legacy;
            }
        }

        return ['socks5', 'http'];
    }

    /**
     * Checkbox settings arrive as '1'/''/null/'0'/true/false depending on how
     * the product was saved; treat the usual truthy spellings as enabled.
     */
    private static function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === null) {
            return false;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * Cached availability snapshot for a product (30 s).
     *
     * @throws ControlPlaneException on control-plane failure
     */
    public static function availabilityFor(Product $product): array
    {
        $plan = self::planConfig($product);
        $server = $product->server;

        if (!$server) {
            throw new Exception('No server assigned to this product');
        }

        $key = 'proxtree_avail_' . md5($server->id . '|' . json_encode($plan));

        // Circuit breaker: after a transport failure, fail fast for 20 s instead of
        // making every storefront request wait for a timeout.
        $breaker = 'proxtree_cp_down_' . $server->id;
        if (SafeCache::get($breaker)) {
            throw new ControlPlaneException('ProxTree control plane unreachable (recent failure)');
        }

        try {
            return SafeCache::remember($key, 30, function () use ($server, $plan) {
                return ControlPlaneClient::forServer($server)->withTimeout(4)->availability(
                    $plan['location'],
                    $plan['ip_count'],
                    $plan['protocols'][0] ?? null,
                    $plan['instances_per_ip'],
                    $plan['ip_mode'],
                    $plan['ip_pool'],
                );
            });
        } catch (ControlPlaneException $e) {
            if ($e->status === 0) {
                SafeCache::put($breaker, 1, 20);
            }

            throw $e;
        }
    }

    /**
     * Provision all instances for a service and persist credentials on its properties.
     * Returns the data array merged into the `new_server_created` email template.
     *
     * @throws Exception on any failure (lands as a failed job = failed fulfillment)
     */
    public static function create(Service $service): array
    {
        if (self::instances($service) !== []) {
            throw new Exception('Server already exists');
        }

        $client = self::clientFor($service);
        $plan = self::planConfig($service->product);

        // Recovery path: a previous attempt may have provisioned without
        // persisting properties (job killed after the CP committed). Adopt
        // the orphans instead of double-provisioning or deadlocking on the
        // idempotency key.
        $orphans = array_values($client->proxies(['external_ref' => self::externalRef($service)])['instances'] ?? []);
        if ($orphans !== []) {
            SafeLog::warning('ProxTree: adopting ' . count($orphans) . ' orphaned instance(s) for service ' . $service->id);

            foreach ($orphans as &$orphan) {
                // List responses never carry credentials — reset to obtain a working pair.
                $credentials = $client->resetCredentials($orphan['id']);
                $orphan['username'] = $credentials['username'] ?? '';
                $orphan['password'] = $credentials['password'] ?? '';
            }
            unset($orphan);

            self::storeInstances($service, $orphans);

            return self::emailData($service, $orphans);
        }

        // IP or node the customer picked at checkout (single-IP plans only). Either way the proxy is
        // requested on an exact /32 (/128) pool: the chosen IP, or a free IP on the chosen node. When
        // nothing can be reserved the order falls back to the plan's normal selection (and the
        // operator is alerted) instead of failing after payment.
        $ipPool = $plan['ip_pool'];
        $location = $plan['location'];
        $chosenIp = self::chosenIp($service, $plan);
        $chosenNode = $chosenIp === null ? self::chosenNode($service, $plan) : null;

        // Control plane without the ip_pool filter: the node is requested through its location
        // when it is alone there; when several nodes share the location the request also carries
        // `node_id` (best effort: a control plane that ignores it assigns any node in that
        // location, and the operator is alerted). The order is never failed because of this.
        $hintNode = null;
        $hintAddresses = [];
        // Multi-IP plans always take this route: an exact /32 pool cannot hold several IPs.
        if ($chosenNode !== null && ($plan['ip_count'] > 1 || !CheckoutChoices::honoursIpPool($client, 'server-' . (int) $service->product?->server?->id))) {
            $info = self::nodeInfo($client, (int) $service->product?->server?->id, $chosenNode, $plan);

            if ($info['location'] !== '') {
                $location = $info['location'];
            }
            if (!$info['unique']) {
                $hintNode = $chosenNode;
                $hintAddresses = $info['addresses'];
            }
            $chosenNode = null;
        }

        $wanted = [];
        if ($chosenIp !== null) {
            $wanted = [$chosenIp];
        } elseif ($chosenNode !== null) {
            $wanted = self::addressesOnNode($client, (int) $service->product?->server?->id, $chosenNode, $plan);
        }

        if ($chosenIp !== null || $chosenNode !== null) {
            $reserved = null;

            foreach ($wanted as $address) {
                $exactPool = $address . '/' . (str_contains($address, ':') ? 128 : 32);
                $probe = $client->availability(
                    $plan['location'], 1, $plan['protocols'][0] ?? null,
                    $plan['instances_per_ip'], $plan['ip_mode'], $exactPool,
                );

                if ($probe['available'] ?? false) {
                    $reserved = [$address, $exactPool];
                    break;
                }
            }

            if ($reserved !== null) {
                [$chosenIp, $ipPool] = $reserved;
            } else {
                $what = $chosenIp !== null ? 'IP ' . $chosenIp : 'node ' . $chosenNode;
                SafeLog::warning('ProxTree: ' . $what . ' chosen at checkout for service ' . $service->id . ' has no free IP any more; using automatic selection.');
                Notifier::admin(
                    $service->product?->server,
                    'Chosen ' . ($chosenIp !== null ? 'IP' : 'node') . ' no longer available (service #' . $service->id . ')',
                    'The customer chose ' . $what . ' at checkout for service #' . $service->id . ' but nothing was free there any more, so another IP was assigned automatically.',
                    'chosen-gone-' . $service->id,
                    3600,
                );
                $chosenIp = null;
                $chosenNode = null;
            }
        }

        // Pre-check stock so a sold-out plan fails with a clear message.
        $availability = $client->availability(
            $location, $plan['ip_count'], $plan['protocols'][0] ?? null,
            $plan['instances_per_ip'], $plan['ip_mode'], $ipPool,
        );
        if (!($availability['available'] ?? false)) {
            // Prefer the control plane's own explanation: it names the cause
            // (e.g. registered IPs that are not present on the server) instead
            // of a generic "insufficient capacity".
            $hint = (string) ($availability['detail']['hint'] ?? '');
            throw new Exception('Insufficient proxy capacity'
                . ($location ? ' in location ' . $location : '')
                . ' for this plan' . ($hint !== '' ? ': ' . $hint : ''));
        }

        $payload = [
            'ip_count' => $plan['ip_count'],
            'protocols' => $plan['protocols'],
            'external_ref' => self::externalRef($service),
        ];
        if ($plan['instances_per_ip'] > 1) {
            // Several proxies (ports) share each IP; the control plane requires
            // enough free slots on every IP it picks.
            $payload['instances_per_ip'] = $plan['instances_per_ip'];
        }
        if ($plan['ip_mode'] !== 'any') {
            // Dedicated = the customer gets an exclusive IP; oversell = shared.
            $payload['ip_mode'] = $plan['ip_mode'];
        }
        if ($service->expires_at) {
            // Absolute timestamp, not a duration: retries of this attempt send
            // a byte-identical body, which the CP's idempotency layer requires.
            $payload['expires_at'] = self::cpExpiry($service)->toIso8601String();
        } else {
            $payload['duration_seconds'] = 30 * 24 * 3600;
        }
        if ($location) {
            $payload['location'] = $location;
        }
        if ($hintNode !== null) {
            $payload['node_id'] = $hintNode;
        }
        if ($ipPool) {
            $payload['ip_pool'] = $ipPool;
        }
        if ($plan['max_conns'] > 0 || $plan['new_conn_rate'] > 0) {
            $payload['limits'] = array_filter([
                'max_conns' => $plan['max_conns'] ?: null,
                'new_conn_rate' => $plan['new_conn_rate'] ?: null,
            ], fn ($value) => $value !== null);
        }

        // Per-attempt idempotency nonce. Retries of THIS attempt (queue retry,
        // admin "Trigger Extension Action") reuse the stored nonce and the CP
        // dedupes them; after terminate wipes the properties the next attempt
        // gets a fresh nonce, so it can never collide with the CP's stored key
        // from the previous attempt (whose body necessarily differs).
        $nonce = $service->properties()->where('key', self::CREATE_NONCE_KEY)->first()?->value;
        if (!$nonce) {
            $nonce = (string) Str::ulid();
            $service->properties()->updateOrCreate(
                ['key' => self::CREATE_NONCE_KEY],
                ['name' => 'ProxTree Create Nonce', 'value' => $nonce],
            );
        }

        $response = self::createWithHints($client, $payload, 'service-' . $service->id . '-create-' . $nonce, self::credentialHints($service->product?->server));

        $instances = array_values($response['instances'] ?? []);
        if ($instances === []) {
            throw new Exception('ProxTree control plane returned no instances');
        }

        if ($hintNode !== null && $hintAddresses !== []) {
            $landed = array_filter($instances, fn ($instance) => in_array(self::normAddress((string) ($instance['ip'] ?? '')), $hintAddresses, true));

            if (count($landed) !== count($instances)) {
                Notifier::admin(
                    $service->product?->server,
                    'Chosen node was not used (service #' . $service->id . ')',
                    'The customer chose node ' . $hintNode . ' at checkout for service #' . $service->id . ', but that node shares its location with another node and the control plane has no ip_pool / node_id filter, so the proxy was created on another node of the same location. Use ProxTree → Rotations → Assign IP (or give the node its own location) if the customer must be on that node.',
                    'chosen-gone-' . $service->id,
                    3600,
                );
            }
        }

        // The pool is a hard promise to the customer. If the control plane ignored the
        // `ip_pool` filter (older versions do), do NOT hand out IPs from another series:
        // delete what was just created, drop the nonce so the next attempt is a fresh
        // request, and fail loudly.
        if ($ipPool) {
            $outside = array_values(array_filter(
                $instances,
                fn ($instance) => !IpPools::contains($ipPool, (string) ($instance['ip'] ?? '')),
            ));

            if ($outside !== []) {
                foreach ($instances as $instance) {
                    try {
                        if (!empty($instance['id'])) {
                            $client->deleteProxy($instance['id']);
                        }
                    } catch (ControlPlaneException $e) {
                        SafeLog::warning('ProxTree: could not roll back instance ' . ($instance['id'] ?? '?') . ': ' . $e->getMessage());
                    }
                }
                $service->properties()->where('key', self::CREATE_NONCE_KEY)->delete();
                if ($chosenIp !== null) {
                    // A retry must not ask for the same exact IP / node again.
                    $service->properties()->whereIn('key', [self::CHOSEN_IP_KEY, self::CHOSEN_NODE_KEY])->delete();
                }
                $service->unsetRelation('properties');

                throw new Exception(
                    'The control plane returned IPs outside the selected pool ' . $ipPool
                    . ' (e.g. ' . ($outside[0]['ip'] ?? '?') . '). It does not support the ip_pool filter yet — the order was rolled back. '
                    . 'Set the plan\'s IP Pool to "any" or upgrade the control plane.'
                );
            }
        }

        self::storeInstances($service, $instances);

        return self::emailData($service, $instances);
    }

    /**
     * The IP the customer picked at checkout, normalised, or null (none / automatic / invalid /
     * plan sells more than one IP).
     */
    private static function chosenIp(Service $service, array $plan): ?string
    {
        if ($plan['ip_count'] !== 1) {
            return null;
        }

        $value = trim((string) $service->properties()->where('key', self::CHOSEN_IP_KEY)->value('value'));
        if ($value === '' || $value === 'auto') {
            return null;
        }

        $binary = @inet_pton($value);

        return $binary === false ? null : (string) inet_ntop($binary);
    }

    /**
     * The node the customer picked at checkout, or null (none / automatic / plan sells more than one IP).
     */
    private static function chosenNode(Service $service, array $plan): ?string
    {
        $value = trim((string) $service->properties()->where('key', self::CHOSEN_NODE_KEY)->value('value'));

        return $value === '' || $value === 'auto' || strlen($value) > 80 ? null : $value;
    }

    /**
     * Location of a node, whether it is the only node with free IPs there, and all IPs it holds.
     *
     * @return array{location: string, unique: bool, addresses: list<string>}
     */
    private static function nodeInfo(ControlPlaneClient $client, int $serverId, string $nodeId, array $plan): array
    {
        $info = ['location' => '', 'unique' => false, 'addresses' => []];

        try {
            $eligible = CheckoutChoices::eligible($client, $serverId ?: null, (string) ($plan['location'] ?? ''), (string) $plan['ip_mode'], (string) ($plan['ip_pool'] ?? ''));
            foreach ($eligible as $candidate) {
                if ($candidate['node_id'] === $nodeId) {
                    $info['location'] = (string) $candidate['location'];
                    break;
                }
            }
            $info['unique'] = isset(CheckoutChoices::nodesByUniqueLocation($eligible)[$nodeId]);
        } catch (Throwable) {
        }

        try {
            foreach ($client->node($nodeId)['ips'] ?? [] as $ip) {
                $address = self::normAddress((string) ($ip['address'] ?? ''));
                if ($address !== '') {
                    $info['addresses'][] = $address;
                }
            }
        } catch (Throwable) {
        }

        return $info;
    }

    private static function normAddress(string $address): string
    {
        $address = trim($address);
        $binary = @inet_pton($address);

        return $binary === false ? $address : (string) inet_ntop($binary);
    }

    /**
     * Up to 5 free IPs on a node that fit the plan, in random order (so orders spread over the node's IPs).
     *
     * @return list<string>
     */
    private static function addressesOnNode(ControlPlaneClient $client, int $serverId, string $nodeId, array $plan): array
    {
        try {
            $eligible = CheckoutChoices::eligible($client, $serverId ?: null, (string) ($plan['location'] ?? ''), (string) $plan['ip_mode'], (string) ($plan['ip_pool'] ?? ''));
        } catch (Throwable) {
            return [];
        }

        $addresses = [];
        foreach ($eligible as $candidate) {
            if ($candidate['node_id'] === $nodeId) {
                $addresses[] = $candidate['address'];
            }
        }

        shuffle($addresses);

        return array_slice($addresses, 0, 5);
    }

    /**
     * The data merged into the `new_server_created` email template.
     * Keys are prefixed so they can never collide with another extension's
     * template data; EmailTemplateEnsurer renders them in the stock template.
     */
    private static function emailData(Service $service, array $instances): array
    {
        // Server setting `email_credentials` (default on): when off, the mail carries
        // only addresses and the dashboard link; credentials stay in the dashboard.
        $settings = Notifier::settingsFor($service->product?->server);
        $showCredentials = !array_key_exists('email_credentials', $settings) || self::truthy($settings['email_credentials']);
        if (!$showCredentials) {
            $instances = array_map(fn ($instance) => array_merge($instance, ['username' => '', 'password' => '']), $instances);
        }

        $first = $instances[0];

        return [
            'proxtree_ip' => $first['ip'] ?? '',
            'proxtree_port' => (string) ($first['port'] ?? ''),
            'proxtree_ports' => implode(', ', array_map(fn ($instance) => (string) ($instance['port'] ?? ''), $instances)),
            'proxtree_username' => $first['username'] ?? '',
            'proxtree_password' => $first['password'] ?? '',
            'proxtree_protocols' => implode(', ', $first['protocols'] ?? []),
            'proxtree_expires_at' => (string) ($first['expires_at'] ?? ''),
            'proxtree_instances' => $instances,
            'proxtree_show_credentials' => $showCredentials,
            'proxtree_dashboard_url' => route('proxtree.services.index', $service),
        ];
    }

    /**
     * Suspend every stored instance. Idempotent: already-suspended and
     * remotely-missing instances are treated as suspended.
     *
     * @throws Exception when nothing is stored or the control plane fails
     */
    public static function suspend(Service $service): void
    {
        $instances = self::instances($service);
        if ($instances === []) {
            // Never provisioned (or provisioning failed): nothing to suspend. Throwing
            // here would make an unprovisioned service impossible to suspend/cancel.
            SafeLog::warning('ProxTree: suspend skipped, no instances stored for service ' . $service->id);

            return;
        }

        $client = self::clientFor($service);

        foreach ($instances as $instance) {
            try {
                $client->suspend($instance['id']);
            } catch (ControlPlaneException $e) {
                if ($e->isNotFound()) {
                    SafeLog::warning('ProxTree: instance ' . $instance['id'] . ' missing on suspend (service ' . $service->id . ')');

                    continue;
                }
                if ($e->isConflict()) {
                    // Only active instances can be suspended — already suspended.
                    continue;
                }
                throw $e;
            }
        }
    }

    /**
     * Resume every stored instance, extending expiry to the service's current
     * expires_at first (renewal-while-suspended: resume past expires_at is refused).
     *
     * @throws Exception when nothing is stored or the control plane fails
     */
    public static function resume(Service $service): void
    {
        $instances = self::instances($service);
        if ($instances === []) {
            SafeLog::warning('ProxTree: resume skipped, no instances stored for service ' . $service->id);

            return;
        }

        $client = self::clientFor($service);
        $adminSuspended = self::adminSuspendedIds($service);

        foreach ($instances as $instance) {
            if (in_array((string) ($instance['id'] ?? ''), $adminSuspended, true)) {
                // Suspended by an admin: billing/renewal must not switch it back on.
                continue;
            }

            if ($service->expires_at) {
                try {
                    $client->extend($instance['id'], self::cpExpiry($service)->toRfc3339String());
                } catch (ControlPlaneException $e) {
                    if (!$e->isNotFound()) {
                        throw $e;
                    }
                }
            }

            try {
                $client->resume($instance['id']);
            } catch (ControlPlaneException $e) {
                if ($e->isNotFound()) {
                    SafeLog::warning('ProxTree: instance ' . $instance['id'] . ' missing on resume (service ' . $service->id . ')');

                    continue;
                }
                if ($e->isConflict()) {
                    // Only suspended instances can be resumed — already active.
                    continue;
                }
                throw $e;
            }
        }
    }

    /**
     * Start / stop / restart ONE proxy instance on the control plane.
     *
     * The control plane has no separate power API: stop = suspend, start =
     * resume (after extending to the service's expiry, because resuming past
     * expires_at is refused), restart = stop then start. Already being in the
     * target state (HTTP 409) counts as success, so repeated clicks are safe.
     *
     * @param  'start'|'stop'|'restart'  $action
     * @param  string|null  $expiresAt  RFC 3339 expiry of the owning service, if any
     *
     * @throws ControlPlaneException on any other control-plane failure
     */
    public static function power(ControlPlaneClient $client, string $instanceId, string $action, ?string $expiresAt = null): void
    {
        if (!in_array($action, ['start', 'stop', 'restart'], true)) {
            throw new \InvalidArgumentException('Unknown proxy action.');
        }

        if ($action !== 'start') {
            try {
                $client->suspend($instanceId);
            } catch (ControlPlaneException $e) {
                if (!$e->isConflict()) {
                    throw $e;
                }
            }
        }

        if ($action === 'stop') {
            return;
        }

        if ($expiresAt && Carbon::parse($expiresAt)->isFuture()) {
            $client->extend($instanceId, $expiresAt);
        }

        try {
            $client->resume($instanceId);
        } catch (ControlPlaneException $e) {
            if (!$e->isConflict()) {
                throw $e;
            }
        }
    }

    /**
     * Delete every stored instance, then clear the ProxTree properties so a
     * re-create works. A control-plane 404 means already gone = success.
     *
     * @throws Exception when nothing is stored or the control plane fails
     */
    public static function terminate(Service $service): void
    {
        $instances = self::instances($service);

        $client = null;
        try {
            $client = self::clientFor($service);
        } catch (Exception $e) {
            if ($instances !== []) {
                throw $e;
            }
            // No server assigned and nothing stored: only local cleanup is left.
        }

        if ($client) {
            $ids = array_values(array_filter(array_column($instances, 'id')));

            if ($ids === []) {
                // Never provisioned, or provisioning died after the control plane
                // committed: remove any orphans filed under this service's reference.
                try {
                    $ids = array_values(array_filter(array_column(
                        $client->proxies(['external_ref' => self::externalRef($service)])['instances'] ?? [],
                        'id',
                    )));
                } catch (ControlPlaneException $e) {
                    SafeLog::warning('ProxTree: orphan lookup failed on terminate of service ' . $service->id . ': ' . $e->getMessage());
                }
            }

            foreach ($ids as $instanceId) {
                try {
                    $client->deleteProxy($instanceId);
                } catch (ControlPlaneException $e) {
                    if (!$e->isNotFound()) {
                        throw $e;
                    }
                }
            }
        }

        $service->properties()->where('key', 'like', self::PROPERTY_PREFIX . '%')->delete();
        $service->unsetRelation('properties');
    }

    /**
     * Extend every stored instance to the service's current expires_at (renewal).
     *
     * @throws Exception when the control plane fails
     */
    public static function extend(Service $service): void
    {
        if (!$service->expires_at) {
            return;
        }

        $instances = self::instances($service);
        if ($instances === []) {
            return;
        }

        $client = self::clientFor($service);

        foreach ($instances as $instance) {
            try {
                $client->extend($instance['id'], self::cpExpiry($service)->toRfc3339String());
            } catch (ControlPlaneException $e) {
                if ($e->isNotFound()) {
                    SafeLog::warning('ProxTree: instance ' . $instance['id'] . ' missing on extend (service ' . $service->id . ')');

                    continue;
                }
                throw $e;
            }
        }
    }

    /**
     * Reset one instance's credentials and persist the confirmed pair.
     *
     * @return array{username: string, password: string}
     *
     * @throws ControlPlaneException on control-plane failure
     */
    public static function resetCredentials(Service $service, string $instanceId): array
    {
        $response = self::resetWithHints(self::clientFor($service), $instanceId, $service->product?->server);

        $username = (string) ($response['username'] ?? '');
        $password = (string) ($response['password'] ?? '');
        if ($username === '' || $password === '') {
            throw new Exception('ProxTree control plane returned incomplete credentials');
        }

        self::withLock($service, function () use ($service, $instanceId, $username, $password) {
            $instances = self::freshInstances($service);
            foreach ($instances as &$instance) {
                if (($instance['id'] ?? null) === $instanceId) {
                    $instance['username'] = $username;
                    $instance['password'] = $password;
                }
            }
            unset($instance);

            self::storeInstances($service, $instances);
        });

        return ['username' => $username, 'password' => $password];
    }

    /**
     * File a rotation request for one instance.
     *
     * @throws ControlPlaneException on control-plane failure (409 = already pending)
     */
    public static function requestRotation(Service $service, string $instanceId, ?string $reason): array
    {
        return self::clientFor($service)->requestRotation($instanceId, $reason);
    }

    /**
     * Remember an IP a proxy just left (see ReleasedIps) so the next rotation does not get it back.
     */
    private static function noteReleased(Service $service, ?string $oldIp, ?string $newIp = null): void
    {
        $norm = fn ($a) => (string) (@inet_ntop((string) @inet_pton(trim((string) $a))) ?: trim((string) $a));
        $old = $norm($oldIp);
        if ($old === '' || ($newIp !== null && $norm($newIp) === $old)) {
            return;
        }

        try {
            ReleasedIps::note((int) ($service->product?->server_id ?? 0) ?: null, $old);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * A rotation accepted on the control plane replaces the instance with a NEW one (new id,
     * new ip/port) under the same external_ref. The stored copy then keeps the old id and old
     * IP for ever, so the old IP stays "sold". When exactly one stored instance has vanished
     * from the control plane and exactly one unknown live instance exists for the same service,
     * the second is the replacement of the first: take over its id / ip / port / state and keep
     * the stored username and password.
     *
     * @param  array<int, array<string, mixed>>  $stored  stored instances of one service
     * @param  array<int, array<string, mixed>>  $remote  control-plane instances of that service
     * @return array{0: array<int, array<string, mixed>>, 1: list<string>, 2: list<string>} [stored, replaced old ids, IPs left behind]
     */
    private static function reconcileReplaced(array $stored, array $remote): array
    {
        $dead = ['deleted', 'terminated', 'failed', 'removed'];
        $remoteIds = [];
        $storedIds = [];
        foreach ($remote as $instance) {
            $remoteIds[(string) ($instance['id'] ?? '')] = true;
        }
        foreach ($stored as $instance) {
            $storedIds[(string) ($instance['id'] ?? '')] = true;
        }

        $missing = [];
        foreach ($stored as $i => $instance) {
            if (($instance['id'] ?? '') !== '' && !isset($remoteIds[(string) $instance['id']])) {
                $missing[] = $i;
            }
        }

        $extra = array_values(array_filter($remote, fn ($instance) => ($instance['id'] ?? '') !== ''
            && !isset($storedIds[(string) $instance['id']])
            && !in_array(strtolower((string) ($instance['status'] ?? '')), $dead, true)));

        if (count($missing) !== 1 || count($extra) !== 1) {
            return [$stored, [], []];
        }

        $i = $missing[0];
        $oldId = (string) $stored[$i]['id'];
        $oldIp = (string) ($stored[$i]['ip'] ?? '');
        foreach (['id', 'ip', 'port', 'protocols', 'status', 'expires_at', 'max_conns', 'new_conn_rate'] as $field) {
            if (array_key_exists($field, $extra[0])) {
                $stored[$i][$field] = $extra[0][$field];
            }
        }

        $left = ($oldIp !== '' && $oldIp !== (string) ($stored[$i]['ip'] ?? '')) ? [$oldIp] : [];

        return [$stored, [$oldId], $left];
    }

    /**
     * Refresh stored instances from the control plane (e.g. after an accepted
     * rotation changed ip/port). Credentials are preserved — list responses
     * never contain them; matched by instance id.
     */
    public static function syncInstancesFromControlPlane(Service $service): array
    {
        if (self::instances($service) === []) {
            return [];
        }

        // The slow HTTP call happens outside the lock; the merge below re-reads
        // the stored instances under it, so a concurrent credential reset is
        // never overwritten with a stale password.
        $response = self::clientFor($service)->proxies(['external_ref' => self::externalRef($service)]);
        $remote = collect($response['instances'] ?? [])->keyBy('id');

        return self::withLock($service, function () use ($service, $remote) {
            $stored = self::freshInstances($service);

            $changed = false;
            foreach ($stored as &$instance) {
                $fresh = $remote->get($instance['id'] ?? '');
                if (!$fresh) {
                    continue;
                }
                $oldIp = $instance['ip'] ?? null;
                foreach (['ip', 'port', 'protocols', 'status', 'expires_at', 'max_conns', 'new_conn_rate'] as $field) {
                    if (array_key_exists($field, $fresh) && ($instance[$field] ?? null) !== $fresh[$field]) {
                        $instance[$field] = $fresh[$field];
                        $changed = true;
                    }
                }
                self::noteReleased($service, $oldIp, $instance['ip'] ?? null);
            }
            unset($instance);

            [$stored, $replaced, $left] = self::reconcileReplaced($stored, $remote->values()->all());
            if ($replaced !== []) {
                $changed = true;
            }
            foreach ($left as $leftIp) {
                self::noteReleased($service, $leftIp);
            }

            if ($changed) {
                self::storeInstances($service, $stored);
                foreach ($replaced as $oldId) {
                    $service->properties()->where('key', self::REF_PREFIX . $oldId)->delete();
                }
                $service->unsetRelation('properties');
            }

            return $stored;
        });
    }

    /**
     * Persist the full instance array plus flat convenience properties for instance[0].
     */
    public static function storeInstances(Service $service, array $instances): void
    {
        $instances = array_values($instances);

        $service->properties()->updateOrCreate(
            ['key' => self::INSTANCES_KEY],
            ['name' => 'ProxTree Instances', 'value' => self::seal(json_encode($instances))],
        );

        $first = $instances[0] ?? null;
        if ($first) {
            $flat = [
                'proxtree_ip' => ['ProxTree IP', (string) ($first['ip'] ?? '')],
                'proxtree_port' => ['ProxTree Port', (string) ($first['port'] ?? '')],
                'proxtree_username' => ['ProxTree Username', (string) ($first['username'] ?? '')],
                'proxtree_password' => ['ProxTree Password', self::seal((string) ($first['password'] ?? ''))],
                'proxtree_protocols' => ['ProxTree Protocols', implode(',', $first['protocols'] ?? [])],
            ];
            foreach ($flat as $key => [$name, $value]) {
                $service->properties()->updateOrCreate(['key' => $key], ['name' => $name, 'value' => $value]);
            }
        }

        foreach ($instances as $instance) {
            if (!empty($instance['id'])) {
                $service->properties()->updateOrCreate(
                    ['key' => self::REF_PREFIX . $instance['id']],
                    ['name' => 'ProxTree Instance Ref', 'value' => (string) $service->id],
                );
            }
        }

        $service->unsetRelation('properties');
    }

    /**
     * Why this customer may not request an IP rotation for $instanceId right
     * now (disabled plan, cooldown, rolling 30-day limit), or null when allowed.
     */
    public static function rotationAllowance(Service $service, string $instanceId): ?string
    {
        $plan = self::planConfig($service->product);

        if ($plan['rotation_policy'] === 'disabled') {
            return 'IP rotation is not available for this plan.';
        }

        $times = collect(self::rotationLog($service)[$instanceId] ?? [])
            ->map(fn ($at) => Carbon::parse($at))
            ->sort()
            ->values();

        if ($plan['rotation_cooldown_hours'] > 0 && $times->isNotEmpty()) {
            $next = $times->last()->copy()->addHours($plan['rotation_cooldown_hours']);
            if ($next->isFuture()) {
                return 'You can request another rotation ' . $next->diffForHumans() . '.';
            }
        }

        if ($plan['rotation_monthly_limit'] > 0) {
            $recent = $times->filter(fn ($at) => $at->gt(now()->subDays(30)))->values();
            if ($recent->count() >= $plan['rotation_monthly_limit']) {
                return 'Rotation limit reached (' . $plan['rotation_monthly_limit'] . ' per 30 days). The next one is available '
                    . $recent->first()->copy()->addDays(30)->diffForHumans() . '.';
            }
        }

        return null;
    }

    /**
     * Remember that a rotation was requested for $instanceId (feeds the
     * cooldown / limit). Entries older than 60 days are pruned.
     */
    public static function recordRotation(Service $service, string $instanceId): void
    {
        $log = self::rotationLog($service);
        $log[$instanceId][] = now()->toIso8601String();

        foreach ($log as $id => $times) {
            $log[$id] = array_values(array_filter(
                $times,
                fn ($at) => Carbon::parse($at)->gt(now()->subDays(60)),
            ));
        }

        $service->properties()->updateOrCreate(
            ['key' => self::ROTATION_LOG_KEY],
            ['name' => 'ProxTree Rotation Log', 'value' => json_encode($log)],
        );
        $service->unsetRelation('properties');
    }

    /**
     * @return array<string, list<string>> instance id => ISO timestamps
     */
    private static function rotationLog(Service $service): array
    {
        $raw = $service->properties->firstWhere('key', self::ROTATION_LOG_KEY)?->value;
        $log = $raw ? json_decode($raw, true) : [];

        return is_array($log) ? $log : [];
    }

    /**
     * Accept the rotation request that was just filed for $instanceId (plans
     * with rotation_policy = auto). Falls back to looking the request up when
     * the create response carries no id.
     *
     * @param  array  $created  response of requestRotation()
     * @return 'pinned'|'native'|false how it was accepted (see acceptRotation()), false when no request was found
     *
     * @throws ControlPlaneException on control-plane failure
     */
    public static function autoAcceptRotation(Service $service, string $instanceId, array $created = []): string|false
    {
        $client = self::clientFor($service);

        $rotation = is_array($created['rotation'] ?? null) ? $created['rotation'] : [];
        $rotationId = $rotation['id'] ?? $created['id'] ?? null;
        if (!$rotationId) {
            foreach ($client->rotations('pending')['rotations'] ?? [] as $row) {
                if (($row['proxy_instance_id'] ?? null) === $instanceId) {
                    $rotation = $row;
                    $rotationId = $row['id'] ?? null;
                    break;
                }
            }
        }
        if (!$rotationId) {
            return false;
        }

        $rotation['id'] = (string) $rotationId;
        $rotation['proxy_instance_id'] = (string) ($rotation['proxy_instance_id'] ?? $instanceId);

        return self::acceptRotation($client, $rotation, (int) ($service->product?->server_id ?? 0) ?: null)['mode'];
    }

    /**
     * Accept one pending rotation.
     *
     * With "Released IP cooldown" > 0 (Settings) the add-on picks a clean free IP on the proxy's
     * node itself (never one a proxy was rotated away from recently) and moves the proxy there
     * ("pinned"; new username and password). When that is not possible — no clean IP, or the
     * control plane ignores ip_pool — the control plane's own accept is used ("native").
     *
     * @param  array<string, mixed>  $rotation  row from GET /v1/rotations (id, proxy_instance_id)
     * @return array{mode: 'pinned'|'native', ip?: string, port?: mixed, old_removed?: bool, response?: array}
     *
     * @throws ControlPlaneException when the native accept fails
     */
    public static function acceptRotation(ControlPlaneClient $client, array $rotation, ?int $serverId = null): array
    {
        $rotationId = (string) ($rotation['id'] ?? '');
        $instanceId = (string) ($rotation['proxy_instance_id'] ?? '');
        $days = (int) AddonSettings::get($serverId, 'released_ip_cooldown_days', 7);

        if ($days > 0 && $rotationId !== '' && $instanceId !== '') {
            try {
                $address = RotationReassign::pickClean($client, $rotation, $serverId, $days);
                if ($address !== null) {
                    $moved = RotationReassign::run($client, $rotation, $address);

                    return ['mode' => 'pinned', 'ip' => $moved['ip'], 'port' => $moved['port'], 'old_removed' => $moved['old_removed']];
                }
                SafeLog::info('ProxTree: no clean IP on the node for rotation ' . $rotationId . ', using the control plane accept.');
            } catch (Throwable $e) {
                SafeLog::warning('ProxTree: choosing a clean IP for rotation ' . $rotationId . ' failed (' . $e->getMessage() . '), using the control plane accept.');
            }
        }

        $response = $client->resolveRotation($rotationId, 'accept');
        if ($instanceId !== '') {
            self::syncAfterRotation($instanceId);
        }

        return ['mode' => 'native', 'response' => $response];
    }

    /**
     * After a rotation was accepted on the control plane the instance has a new ip/port, but
     * the Paymenter copy still holds the OLD address until something syncs it. Because "free
     * IPs" are derived from the stored copy (soldCountsByIp), the old IP would keep counting
     * as sold. Call this right after every accept so the old IP is released immediately.
     */
    public static function syncAfterRotation(string $instanceId): void
    {
        try {
            $serviceId = self::serviceIdForInstance($instanceId);
            $service = $serviceId ? Service::with('product.server', 'properties')->find($serviceId) : null;
            if ($service) {
                self::syncInstancesFromControlPlane($service);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Swap one stored instance for a replacement created by RotationReassign
     * (new id / ip / port / credentials), keeping its position in the list.
     * Runs under the per-service lock; also drops the old instance-ref row so
     * the old id no longer resolves to this service.
     */
    public static function replaceInstance(Service $service, string $oldId, array $new): void
    {
        self::withLock($service, function () use ($service, $oldId, $new) {
            $stored = self::freshInstances($service);

            $found = false;
            foreach ($stored as $i => $instance) {
                if (($instance['id'] ?? null) === $oldId) {
                    self::noteReleased($service, $instance['ip'] ?? null, $new['ip'] ?? null);
                    $stored[$i] = array_merge($instance, $new);
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $stored[] = $new;
            }

            self::storeInstances($service, $stored);

            $service->properties()->where('key', self::REF_PREFIX . $oldId)->delete();
            $service->unsetRelation('properties');
        });
    }

    /**
     * Drop one instance from the Paymenter side (stored list, instance ref and
     * admin-suspend lock) after it was force-deleted on the control plane, so the
     * customer's service no longer shows a proxy that does not exist.
     *
     * @return int|null the service id it belonged to, null when no service owned it
     */
    public static function forgetInstance(string $instanceId): ?int
    {
        $serviceId = self::serviceIdForInstance($instanceId);
        $service = $serviceId ? Service::find($serviceId) : null;
        if (!$service) {
            return null;
        }

        self::withLock($service, function () use ($service, $instanceId) {
            $kept = array_values(array_filter(
                self::freshInstances($service),
                fn ($instance) => ($instance['id'] ?? null) !== $instanceId,
            ));

            self::storeInstances($service, $kept);

            if ($kept === []) {
                $service->properties()->whereIn('key', ['proxtree_ip', 'proxtree_port', 'proxtree_username', 'proxtree_password', 'proxtree_protocols'])->delete();
            }

            $service->properties()->where('key', self::REF_PREFIX . $instanceId)->delete();
            self::setAdminSuspended($service, $instanceId, false);
            $service->unsetRelation('properties');
        });

        return (int) $service->id;
    }

    public static function isStoppedInstance(array $instance): bool
    {
        return in_array(strtolower((string) ($instance['status'] ?? '')), ['suspended', 'stopped'], true);
    }

    /**
     * Paymenter service id that owns a control-plane instance id (or null).
     */
    public static function serviceIdForInstance(string $instanceId): ?int
    {
        $id = Property::where('key', self::REF_PREFIX . $instanceId)
            ->where('model_type', Service::class)
            ->value('model_id');

        if (!$id) {
            // Legacy rows not yet migrated (plaintext JSON): scan once.
            $id = Property::where('key', self::INSTANCES_KEY)
                ->where('model_type', Service::class)
                ->where('value', 'like', '%"' . addcslashes($instanceId, '%_\\') . '"%')
                ->value('model_id');
        }

        return $id ? (int) $id : null;
    }

    /**
     * Render stored instances as a downloadable proxy list.
     *
     * @param  'txt'|'csv'|'uri'  $format  txt = ip:port:user:pass, uri = proto://user:pass@ip:port
     */
    public static function exportInstances(array $instances, string $format): string
    {
        $instances = IpPools::sortInstances($instances);

        if ($format === 'csv') {
            $handle = fopen('php://temp', 'r+');
            fputcsv($handle, ['ip', 'port', 'username', 'password', 'protocols', 'expires_at'], ',', '"', '');
            foreach ($instances as $instance) {
                fputcsv($handle, [
                    $instance['ip'] ?? '',
                    $instance['port'] ?? '',
                    $instance['username'] ?? '',
                    $instance['password'] ?? '',
                    implode(' ', $instance['protocols'] ?? []),
                    $instance['expires_at'] ?? '',
                ], ',', '"', '');
            }
            rewind($handle);
            $csv = (string) stream_get_contents($handle);
            fclose($handle);

            return $csv;
        }

        $lines = [];
        foreach ($instances as $instance) {
            $ip = (string) ($instance['ip'] ?? '');
            $port = (string) ($instance['port'] ?? '');
            $user = (string) ($instance['username'] ?? '');
            $pass = (string) ($instance['password'] ?? '');

            if ($format === 'uri') {
                $protocols = $instance['protocols'] ?? [];
                $scheme = 'socks5';
                foreach (['socks5', 'http', 'socks4'] as $preferred) {
                    if (in_array($preferred, $protocols, true)) {
                        $scheme = $preferred;
                        break;
                    }
                }
                $host = str_contains($ip, ':') ? '[' . $ip . ']' : $ip; // IPv6 literal
                $lines[] = $scheme . '://' . rawurlencode($user) . ':' . rawurlencode($pass) . '@' . $host . ':' . $port;
            } else {
                $lines[] = $ip . ':' . $port . ':' . $user . ':' . $pass;
            }
        }

        return implode("\n", $lines) . "\n";
    }

    public static function externalRef(Service $service): string
    {
        return 'paymenter-service-' . $service->id;
    }
}
