<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SupportTicketResource;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;
use Throwable;

/**
 * Best-effort notifications. Nothing in here ever throws: a failed alert must
 * not break a ticket action or a scheduled job. Every event is de-duplicated
 * with a cache key so the same event never produces two messages.
 *
 * Channels: plain e-mail through Paymenter's configured mailer, Filament
 * in-panel notification (when the admin panel has database notifications),
 * optional Discord webhook. Customer "staff replied" e-mails are NOT sent
 * here: the native ticket system already sends them.
 */
final class Notifier
{
    private static function once(string $key, int $ttl = 3600): bool
    {
        try {
            return Cache::add('pncsupport_n_' . md5($key), 1, $ttl);
        } catch (Throwable $e) {
            return true;
        }
    }

    public static function ticketUrl(?TicketMeta $meta): string
    {
        try {
            return $meta ? SupportTicketResource::getUrl('view', ['record' => $meta], panel: 'admin') : url('/admin');
        } catch (Throwable $e) {
            return url('/admin');
        }
    }

    /**
     * @param  iterable<User>  $users
     */
    public static function staff(iterable $users, string $subject, string $body, string $dedupeKey, ?TicketMeta $meta = null, bool $discord = false): void
    {
        if (!self::once('staff|' . $dedupeKey)) {
            return;
        }

        $body = trim($body . "\n\n" . self::ticketUrl($meta));
        $recipients = Collection::make($users)->filter()->unique('id');

        if (Settings::bool('notify_staff_email', true)) {
            foreach ($recipients as $user) {
                if (!filter_var($user->email ?? '', FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                try {
                    Mail::raw($body, fn ($m) => $m->to($user->email)->subject('[Support] ' . $subject));
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        if (Settings::bool('notify_staff_panel', true)) {
            try {
                if (DbSchema::hasTable('notifications')) {
                    foreach ($recipients as $user) {
                        \Filament\Notifications\Notification::make()->title($subject)->body(Str::limit(strip_tags($body), 200))->sendToDatabase($user);
                    }
                }
            } catch (Throwable $e) {
                // In-panel delivery is optional; e-mail above is the dependable channel.
            }
        }

        if ($discord) {
            self::discord($subject, $body, $dedupeKey);
        }
    }

    public static function customer(?User $user, string $subject, string $body, string $dedupeKey): void
    {
        if (!$user || !filter_var($user->email ?? '', FILTER_VALIDATE_EMAIL) || !self::once('customer|' . $dedupeKey)) {
            return;
        }

        try {
            Mail::raw($body, fn ($m) => $m->to($user->email)->subject($subject));
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function discord(string $title, string $body, string $dedupeKey): void
    {
        $url = trim((string) Settings::get('discord_webhook_url', ''));

        if ($url === '' || !str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false || !self::once('discord|' . $dedupeKey)) {
            return;
        }

        try {
            Http::timeout(5)->post($url, [
                'content' => null,
                'embeds' => [[
                    'title' => Str::limit($title, 200, ''),
                    'description' => Str::limit($body, 1800, '…'),
                    'color' => 0x0066FF,
                ]],
            ]);
        } catch (Throwable $e) {
            // Never log the exception: its message can contain the webhook URL (a secret).
        }
    }
}
