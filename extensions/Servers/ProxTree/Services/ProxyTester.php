<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Customer "Test" button: checks that the proxy accepts connections and that
 * traffic really leaves through it.
 *
 *  1. TCP connect to ip:port (latency).
 *  2. Fetch the admin-configured test URL THROUGH the proxy with the customer's
 *     own credentials; the answer must be the visible IP address.
 *
 * The URL is fixed by the admin (server setting `proxy_test_url`), never by the
 * customer. Credentials are only used for this one request; error text from the
 * HTTP client is never returned or logged because it can contain them.
 */
final class ProxyTester
{
    public const DEFAULT_URL = 'https://api.ipify.org';

    /**
     * @param  list<string>  $protocols
     * @return array{ok: bool, tcp_ms: ?int, http_ms: ?int, exit_ip: ?string, message: string}
     */
    public static function run(string $ip, int $port, array $protocols, string $username, string $password, ?string $url): array
    {
        $result = ['ok' => false, 'tcp_ms' => null, 'http_ms' => null, 'exit_ip' => null, 'message' => ''];

        if (filter_var($ip, FILTER_VALIDATE_IP) === false || $port < 1 || $port > 65535) {
            $result['message'] = 'This proxy has no valid address yet.';

            return $result;
        }

        $host = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;

        // 1. TCP reachability
        $start = microtime(true);
        $socket = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 4);
        if (!$socket) {
            $result['message'] = 'The proxy does not accept connections (stopped, starting up, or blocked).';

            return $result;
        }
        fclose($socket);
        $result['tcp_ms'] = (int) round((microtime(true) - $start) * 1000);

        // 2. Real traffic through the proxy
        $scheme = in_array('socks5', $protocols, true) ? 'socks5h' : (in_array('http', $protocols, true) ? 'http' : (in_array('socks4', $protocols, true) ? 'socks4' : null));
        $url = self::validUrl($url) ?? self::DEFAULT_URL;
        if ($scheme === null || !extension_loaded('curl')) {
            $result['ok'] = true;
            $result['message'] = 'Port is open (' . $result['tcp_ms'] . ' ms). A full traffic test is not available here.';

            return $result;
        }

        $proxy = $scheme . '://' . rawurlencode($username) . ':' . rawurlencode($password) . '@' . $host . ':' . $port;
        $start = microtime(true);
        try {
            $response = Http::timeout(8)->withOptions(['proxy' => $proxy, 'allow_redirects' => false])->get($url);
            $result['http_ms'] = (int) round((microtime(true) - $start) * 1000);
            $body = trim(substr((string) $response->body(), 0, 80));

            if ($response->successful() && filter_var($body, FILTER_VALIDATE_IP) !== false) {
                $result['ok'] = true;
                $result['exit_ip'] = $body;
                $result['message'] = 'Working. Traffic exits from ' . $body . ' (' . $result['http_ms'] . ' ms).';
            } elseif ($response->status() === 407) {
                $result['message'] = 'The proxy rejected the username/password. Use "Reset credentials" if you are unsure.';
            } else {
                $result['message'] = 'The proxy answered but the test page did not return an IP (HTTP ' . $response->status() . ').';
            }
        } catch (Throwable $e) {
            $result['message'] = 'Port is open, but a request through the proxy failed (wrong login, wrong protocol, or timeout).';
        }

        return $result;
    }

    private static function validUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return $url !== '' && in_array($scheme, ['http', 'https'], true) && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
    }
}
