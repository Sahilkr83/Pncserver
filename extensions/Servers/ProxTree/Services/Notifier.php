<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use App\Helpers\ExtensionHelper;
use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Best-effort operational notifications. Nothing in here may ever throw:
 * a failed alert must not fail a job, a checkout or a page.
 *
 * Admin alerts go to the e-mail address(es) and/or the Discord/Slack-style
 * webhook configured on the ProxTree server row, and are de-duplicated with a
 * cache key so a recurring condition does not alert on every scheduler tick.
 */
final class Notifier
{
    /**
     * Decoded settings of a ProxTree server row.
     *
     * @return array<string, mixed>
     */
    public static function settingsFor(?Server $server): array
    {
        if (!$server) {
            return [];
        }

        try {
            return ExtensionHelper::settingsToArray($server->settings);
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * Alert the operator(s) of a ProxTree server row.
     *
     * @param  string  $dedupeKey  same key within $ttlSeconds = alert only once
     * @return bool true when an alert was dispatched to at least one channel
     */
    public static function admin(?Server $server, string $subject, string $body, string $dedupeKey, int $ttlSeconds = 43200): bool
    {
        if (!$server) {
            return false;
        }

        try {
            if (!Cache::add('proxtree_alert_' . md5($server->id . '|' . $dedupeKey), 1, $ttlSeconds)) {
                return false;
            }
        } catch (Throwable $e) {
            // Cache is down: still deliver (the scheduler cadence bounds the noise).
            report($e);
        }

        $settings = self::settingsFor($server);
        $sent = false;

        $emails = array_values(array_filter(
            preg_split('/[\s,;]+/', (string) ($settings['alert_email'] ?? '')) ?: [],
            fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false,
        ));
        if ($emails !== []) {
            try {
                Mail::raw($body, function ($message) use ($emails, $subject) {
                    $message->to($emails)->subject('[ProxTree] ' . $subject);
                });
                $sent = true;
            } catch (Throwable $e) {
                SafeLog::warning('ProxTree: alert e-mail failed: ' . Str::limit($e->getMessage(), 200));
            }
        }

        $webhook = trim((string) ($settings['alert_webhook_url'] ?? ''));
        if ($webhook !== '' && filter_var($webhook, FILTER_VALIDATE_URL) !== false) {
            try {
                $text = Str::limit('**[ProxTree] ' . $subject . "**\n" . $body, 1800, '…');
                // `content` is read by Discord, `text` by Slack (and most compatible hooks).
                $response = Http::timeout(5)->post($webhook, ['content' => $text, 'text' => $text]);
                $sent = $sent || $response->successful();
            } catch (Throwable $e) {
                // Never log the exception message: it can contain the webhook URL (a secret).
                SafeLog::warning('ProxTree: alert webhook failed');
            }
        }

        try {
            $sent = Webhooks::send($settings, Webhooks::eventName($dedupeKey), $subject, $body) > 0 || $sent;
        } catch (Throwable $e) {
            SafeLog::warning('ProxTree: webhook dispatch failed');
        }

        if (!$sent) {
            SafeLog::warning('ProxTree alert (no channel configured or delivery failed): ' . $subject);
        }

        return $sent;
    }

    /**
     * Plain-text e-mail to a customer.
     */
    public static function user(?User $user, string $subject, string $body): bool
    {
        if (!$user || !filter_var($user->email ?? '', FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        try {
            Mail::raw($body, function ($message) use ($user, $subject) {
                $message->to($user->email)->subject($subject);
            });

            return true;
        } catch (Throwable $e) {
            SafeLog::warning('ProxTree: customer e-mail failed: ' . Str::limit($e->getMessage(), 200));

            return false;
        }
    }
}
