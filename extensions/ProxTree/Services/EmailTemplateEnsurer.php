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

    public static function ensure(): void
    {
        try {
            $template = NotificationTemplate::where('key', self::TEMPLATE_KEY)->first();
            if (!$template || str_contains((string) $template->body, self::MARKER)) {
                return;
            }

            $template->body = rtrim((string) $template->body) . "\n\n" . self::block();
            $template->save();
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function block(): string
    {
        return <<<'BLADE'
@isset($proxtree_username)
<!-- proxtree-credentials -->

**Proxy connection details**
@foreach (($proxtree_instances ?? []) as $proxtree_instance)
- `{{ $proxtree_instance['ip'] ?? '' }}:{{ $proxtree_instance['port'] ?? '' }}` — username `{{ $proxtree_instance['username'] ?? '' }}` · password `{{ $proxtree_instance['password'] ?? '' }}`
@endforeach
- Protocols: {{ $proxtree_protocols ?? '' }}
- Manage your proxies, reset credentials or request an IP rotation: {{ $proxtree_dashboard_url ?? '' }}
@endisset
BLADE;
    }
}
