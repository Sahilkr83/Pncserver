<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Signed JSON webhooks for admin alerts (server settings `webhook_urls`,
 * `webhook_secret`). Separate from the Discord/Slack URL in `alert_webhook_url`.
 *
 * Payload: {event, title, message, timestamp}. Customer-supplied free text
 * (rotation "Reason:" lines) is stripped; no credentials are ever included.
 * Request headers:
 *   X-ProxTree-Event, X-ProxTree-Timestamp,
 *   X-ProxTree-Signature: sha256=HMAC_SHA256(secret, "<timestamp>.<raw body>")
 * Receivers should reject timestamps older than a few minutes.
 * Delivery: 5 s timeout, 2 attempts. URLs are never logged (they can be secrets).
 */
final class Webhooks
{
    public const MAX_ENDPOINTS = 5;

    /**
     * @param  array<string, mixed>  $settings
     * @return list<string>
     */
    public static function endpoints(array $settings): array
    {
        $urls = preg_split('/[\s,;]+/', (string) ($settings['webhook_urls'] ?? '')) ?: [];
        $valid = [];

        foreach ($urls as $url) {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            if (in_array($scheme, ['http', 'https'], true) && filter_var($url, FILTER_VALIDATE_URL) !== false) {
                $valid[$url] = $url;
            }
        }

        return array_slice(array_values($valid), 0, self::MAX_ENDPOINTS);
    }

    public static function sign(string $timestamp, string $body, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    /**
     * Event name from a dedupe key: "node-down-3f9a…" -> "node-down".
     */
    public static function eventName(string $dedupeKey): string
    {
        $parts = [];
        foreach (explode('-', $dedupeKey) as $part) {
            if ($part === '' || ctype_digit($part) || (strlen($part) >= 8 && ctype_xdigit($part))) {
                break;
            }
            $parts[] = $part;
        }

        return $parts === [] ? 'alert' : implode('.', array_slice($parts, 0, 3));
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return int number of endpoints that acknowledged with 2xx
     */
    public static function send(array $settings, string $event, string $title, string $message): int
    {
        $endpoints = self::endpoints($settings);
        if ($endpoints === []) {
            return 0;
        }

        $secret = (string) ($settings['webhook_secret'] ?? '');
        $message = preg_replace('/^Reason:.*$/mi', 'Reason: [omitted]', $message) ?? $message;

        $body = (string) json_encode([
            'event' => $event,
            'title' => Str::limit($title, 200, '…'),
            'message' => Str::limit($message, 1500, '…'),
            'timestamp' => now()->toIso8601String(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $timestamp = (string) time();
        $headers = ['X-ProxTree-Event' => $event, 'X-ProxTree-Timestamp' => $timestamp];
        if ($secret !== '') {
            $headers['X-ProxTree-Signature'] = self::sign($timestamp, $body, $secret);
        }

        $delivered = 0;
        foreach ($endpoints as $url) {
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                try {
                    $response = Http::withHeaders($headers)
                        ->withBody($body, 'application/json')
                        ->connectTimeout(3)
                        ->timeout(5)
                        ->post($url);

                    if ($response->successful()) {
                        $delivered++;

                        break;
                    }
                    if ($response->status() < 500 && $response->status() !== 429) {
                        break; // client error: retrying will not help
                    }
                } catch (Throwable $e) {
                    // never log the exception: it can contain the URL
                }

                if ($attempt === 1) {
                    usleep(300_000);
                }
            }
        }

        if ($delivered < count($endpoints)) {
            SafeLog::warning('ProxTree: ' . (count($endpoints) - $delivered) . ' webhook endpoint(s) did not accept event ' . $event);
        }

        return $delivered;
    }
}
