<?php

namespace Paymenter\Extensions\Servers\HostPanel\Services;

use App\Helpers\ExtensionHelper;
use App\Models\Server;
use App\Models\Service;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;

class AgentClient
{
    public function __construct(
        private readonly string $url,
        private readonly string $token,
        private readonly bool $verifyTls = true,
    ) {}

    public static function forServer(Server $server): self
    {
        $settings = ExtensionHelper::settingsToArray($server->settings);
        $url = rtrim((string) ($settings['url'] ?? ''), '/');
        $token = (string) ($settings['token'] ?? '');

        if ($url === '' || $token === '') {
            throw new Exception('HostPanel server "' . $server->name . '" is missing its agent URL or token');
        }

        return new self($url, $token, !empty($settings['verify_tls']));
    }

    public static function forService(Service $service): self
    {
        $server = $service->product?->server;
        if (!$server) {
            throw new Exception('No server assigned to this product');
        }

        return self::forServer($server);
    }

    /**
     * @return array<string, mixed> the agent's "data" object
     *
     * @throws AgentException
     */
    public function call(string $path, array $data = [], int $timeout = 30, int $retries = 0): array
    {
        $attempt = 0;
        while (true) {
            try {
                $response = Http::withToken($this->token)
                    ->acceptJson()
                    ->asJson()
                    ->connectTimeout(5)
                    ->timeout($timeout)
                    ->withOptions(['verify' => $this->verifyTls])
                    ->post($this->url . $path, $data === [] ? new \stdClass : $data);
            } catch (ConnectionException) {
                // Only for calls that are safe to repeat (account provisioning is idempotent on the agent).
                if ($attempt++ < $retries) {
                    sleep(min(20, 2 ** $attempt));

                    continue;
                }
                throw new AgentException('The hosting server is not reachable right now. Please try again shortly.');
            }
            if (in_array($response->status(), [502, 503, 504], true) && $attempt++ < $retries) {
                sleep(min(20, 2 ** $attempt));

                continue;
            }
            break;
        }

        $json = $response->json();
        if (!is_array($json)) {
            throw new AgentException('Unexpected reply from the hosting server.', $response->status());
        }
        if (!($json['ok'] ?? false)) {
            throw new AgentException((string) ($json['error'] ?? 'The hosting server reported an error.'), $response->status());
        }

        return is_array($json['data'] ?? null) ? $json['data'] : [];
    }

    /**
     * Open a streamed download (backups). Returns [stream, content-length|null].
     *
     * @return array{0: StreamInterface, 1: ?int}
     *
     * @throws AgentException
     */
    public function stream(string $path, array $data): array
    {
        try {
            $response = Http::withToken($this->token)
                ->connectTimeout(5)
                ->timeout(3600)
                ->withOptions(['verify' => $this->verifyTls, 'stream' => true])
                ->asJson()
                ->post($this->url . $path, $data);
        } catch (ConnectionException) {
            throw new AgentException('The hosting server is not reachable right now. Please try again shortly.');
        }

        if (!$response->successful()) {
            $json = json_decode((string) $response->body(), true);
            throw new AgentException(is_array($json) ? (string) ($json['error'] ?? 'Download failed.') : 'Download failed.', $response->status());
        }

        $length = $response->header('Content-Length');

        return [$response->toPsrResponse()->getBody(), is_numeric($length) ? (int) $length : null];
    }
}
