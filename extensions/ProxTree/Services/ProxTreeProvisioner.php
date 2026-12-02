<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Service;
use Exception;
use Illuminate\Support\Str;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeLog;

class ProxTreeProvisioner
{
    public const INSTANCES_KEY = 'proxtree_instances';

    public const CREATE_NONCE_KEY = 'proxtree_create_nonce';

    public const PROPERTY_PREFIX = 'proxtree_';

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
        $raw = $service->properties->firstWhere('key', self::INSTANCES_KEY)?->value;

        if (!$raw) {
            return [];
        }

        $instances = json_decode($raw, true);

        return is_array($instances) ? $instances : [];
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

        return SafeCache::remember($key, 30, function () use ($server, $plan) {
            return ControlPlaneClient::forServer($server)->availability(
                $plan['location'],
                $plan['ip_count'],
                $plan['protocols'][0] ?? null,
                $plan['instances_per_ip'],
                $plan['ip_mode'],
            );
        });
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

        // Pre-check stock so a sold-out plan fails with a clear message.
        $availability = $client->availability(
            $plan['location'], $plan['ip_count'], $plan['protocols'][0] ?? null,
            $plan['instances_per_ip'], $plan['ip_mode'],
        );
        if (!($availability['available'] ?? false)) {
            // Prefer the control plane's own explanation: it names the cause
            // (e.g. registered IPs that are not present on the server) instead
            // of a generic "insufficient capacity".
            $hint = (string) ($availability['detail']['hint'] ?? '');
            throw new Exception('Insufficient proxy capacity'
                . ($plan['location'] ? ' in location ' . $plan['location'] : '')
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
            $payload['expires_at'] = $service->expires_at->toIso8601String();
        } else {
            $payload['duration_seconds'] = 30 * 24 * 3600;
        }
        if ($plan['location']) {
            $payload['location'] = $plan['location'];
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

        $response = $client->createProxies($payload, 'service-' . $service->id . '-create-' . $nonce);

        $instances = array_values($response['instances'] ?? []);
        if ($instances === []) {
            throw new Exception('ProxTree control plane returned no instances');
        }

        self::storeInstances($service, $instances);

        return self::emailData($service, $instances);
    }

    /**
     * The data merged into the `new_server_created` email template.
     * Keys are prefixed so they can never collide with another extension's
     * template data; EmailTemplateEnsurer renders them in the stock template.
     */
    private static function emailData(Service $service, array $instances): array
    {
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
            throw new Exception('Server does not exist');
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
            throw new Exception('Server does not exist');
        }

        $client = self::clientFor($service);

        foreach ($instances as $instance) {
            if ($service->expires_at) {
                try {
                    $client->extend($instance['id'], $service->expires_at->toRfc3339String());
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
     * Delete every stored instance, then clear the ProxTree properties so a
     * re-create works. A control-plane 404 means already gone = success.
     *
     * @throws Exception when nothing is stored or the control plane fails
     */
    public static function terminate(Service $service): void
    {
        $instances = self::instances($service);
        if ($instances === []) {
            throw new Exception('Server does not exist');
        }

        $client = self::clientFor($service);

        foreach ($instances as $instance) {
            try {
                $client->deleteProxy($instance['id']);
            } catch (ControlPlaneException $e) {
                if (!$e->isNotFound()) {
                    throw $e;
                }
            }
        }

        $service->properties()->where('key', 'like', self::PROPERTY_PREFIX . '%')->delete();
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
                $client->extend($instance['id'], $service->expires_at->toRfc3339String());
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
        $response = self::clientFor($service)->resetCredentials($instanceId);

        $username = (string) ($response['username'] ?? '');
        $password = (string) ($response['password'] ?? '');
        if ($username === '' || $password === '') {
            throw new Exception('ProxTree control plane returned incomplete credentials');
        }

        $instances = self::instances($service);
        foreach ($instances as &$instance) {
            if (($instance['id'] ?? null) === $instanceId) {
                $instance['username'] = $username;
                $instance['password'] = $password;
            }
        }
        unset($instance);

        self::storeInstances($service, $instances);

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
     * Refresh stored instances from the control plane (e.g. after an accepted
     * rotation changed ip/port). Credentials are preserved — list responses
     * never contain them; matched by instance id.
     */
    public static function syncInstancesFromControlPlane(Service $service): array
    {
        $stored = self::instances($service);
        if ($stored === []) {
            return [];
        }

        $response = self::clientFor($service)->proxies(['external_ref' => self::externalRef($service)]);
        $remote = collect($response['instances'] ?? [])->keyBy('id');

        $changed = false;
        foreach ($stored as &$instance) {
            $fresh = $remote->get($instance['id'] ?? '');
            if (!$fresh) {
                continue;
            }
            foreach (['ip', 'port', 'protocols', 'status', 'expires_at', 'max_conns', 'new_conn_rate'] as $field) {
                if (array_key_exists($field, $fresh) && ($instance[$field] ?? null) !== $fresh[$field]) {
                    $instance[$field] = $fresh[$field];
                    $changed = true;
                }
            }
        }
        unset($instance);

        if ($changed) {
            self::storeInstances($service, $stored);
        }

        return $stored;
    }

    /**
     * Persist the full instance array plus flat convenience properties for instance[0].
     */
    public static function storeInstances(Service $service, array $instances): void
    {
        $service->properties()->updateOrCreate(
            ['key' => self::INSTANCES_KEY],
            ['name' => 'ProxTree Instances', 'value' => json_encode(array_values($instances))],
        );

        $first = $instances[0] ?? null;
        if ($first) {
            $flat = [
                'proxtree_ip' => ['ProxTree IP', (string) ($first['ip'] ?? '')],
                'proxtree_port' => ['ProxTree Port', (string) ($first['port'] ?? '')],
                'proxtree_username' => ['ProxTree Username', (string) ($first['username'] ?? '')],
                'proxtree_password' => ['ProxTree Password', (string) ($first['password'] ?? '')],
                'proxtree_protocols' => ['ProxTree Protocols', implode(',', $first['protocols'] ?? [])],
            ];
            foreach ($flat as $key => [$name, $value]) {
                $service->properties()->updateOrCreate(['key' => $key], ['name' => $name, 'value' => $value]);
            }
        }

        $service->unsetRelation('properties');
    }

    public static function externalRef(Service $service): string
    {
        return 'paymenter-service-' . $service->id;
    }
}
