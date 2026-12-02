<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use App\Models\NotificationTemplate;
use Throwable;

/**
 * Makes the stock `new_server_created` email actually ship proxy credentials.
 *
 * Paymenter merges the array returned by createServer() into the template
 * data, but the stock template only prints the service name — the returned
 * credentials never render. This ensurer appends a ProxTree block (once,
 * marker-guarded) when a ProxTree server row is created or saved.
 */
final class EmailTemplateEnsurer
{
    private const TEMPLATE_KEY = 'new_server_created';

    private const MARKER = 'proxtree-credentials';

    /** Bump when block() changes: ensure() then replaces the older block in place. */
    private const VERSION = 'v2';

    public static function ensure(): void
    {
        try {
            $template = NotificationTemplate::where('key', self::TEMPLATE_KEY)->first();
            if (!$template) {
                return;
            }

            $body = (string) $template->body;
            $current = self::MARKER . ':' . self::VERSION;

            if (str_contains($body, $current)) {
                return;
            }

            // Older (v1) block written by 1.3.x / 1.4.0: replace it in place.
            if (str_contains($body, '<!-- ' . self::MARKER . ' -->')) {
                $body = (string) preg_replace_callback(
                    '/@isset\(\$proxtree_username\).*?@endisset/s',
                    fn () => self::block(),
                    $body,
                    1,
                );
            } else {
                $body = rtrim($body) . "\n\n" . self::block();
            }

            $template->body = $body;
            $template->save();
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function block(): string
    {
        return <<<'BLADE'
@isset($proxtree_username)
<!-- proxtree-credentials:v2 -->

**Proxy connection details**
@foreach (($proxtree_instances ?? []) as $proxtree_instance)
@if (($proxtree_show_credentials ?? true))
- `{{ $proxtree_instance['ip'] ?? '' }}:{{ $proxtree_instance['port'] ?? '' }}` — username `{{ $proxtree_instance['username'] ?? '' }}` · password `{{ $proxtree_instance['password'] ?? '' }}`
@else
- `{{ $proxtree_instance['ip'] ?? '' }}:{{ $proxtree_instance['port'] ?? '' }}`
@endif
@endforeach
- Protocols: {{ $proxtree_protocols ?? '' }}
@unless (($proxtree_show_credentials ?? true))
- Your username and password are available in your dashboard (link below).
@endunless
- Manage your proxies, reset credentials or request an IP rotation: {{ $proxtree_dashboard_url ?? '' }}
@endisset
BLADE;
    }
}
