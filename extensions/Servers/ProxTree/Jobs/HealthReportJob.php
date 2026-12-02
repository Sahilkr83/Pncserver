<?php

namespace Paymenter\Extensions\Servers\ProxTree\Jobs;

use App\Models\Product;
use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\ProxTree\Services\ControlPlaneClient;
use Paymenter\Extensions\Servers\ProxTree\Services\NodeHealth;
use Paymenter\Extensions\Servers\ProxTree\Services\Notifier;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeLog;
use Paymenter\Extensions\Servers\ProxTree\Services\Schema;
use Throwable;

/**
 * Daily 08:00 (scheduler). Sends the summary only when the server setting
 * `report_frequency` is `daily`, or `weekly` and today is Monday.
 * Every number comes from the control plane, the product table or the
 * ProxTree history tables; anything unavailable is reported as such.
 */
class HealthReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    public function handle(): void
    {
        foreach (Server::where('extension', 'ProxTree')->get() as $server) {
            $settings = Notifier::settingsFor($server);
            $frequency = (string) ($settings['report_frequency'] ?? 'off');

            if (!in_array($frequency, ['daily', 'weekly'], true) || ($frequency === 'weekly' && now()->dayOfWeekIso !== 1)) {
                continue;
            }

            try {
                $body = self::build($server, $frequency === 'weekly' ? 7 : 1);
            } catch (Throwable $e) {
                SafeLog::warning('ProxTree: health report failed for server ' . $server->id);

                continue;
            }

            Notifier::admin($server, 'ProxTree ' . $frequency . ' health report — ' . $server->name, $body, 'report-' . $frequency . '-' . now()->format('Y-m-d'), 2 * 86400);
        }
    }

    public static function build(Server $server, int $days): string
    {
        $since = now()->subDays($days);
        $lines = ['Period: last ' . $days . ' day(s), generated ' . now()->toDateTimeString()];

        // Nodes + proxies (control plane)
        try {
            $client = ControlPlaneClient::forServer($server)->withTimeout(8);
            $nodes = $client->nodes()['nodes'] ?? [];
            $states = NodeHealth::states((int) $server->id);

            $lines[] = '';
            $lines[] = 'NODES (' . count($nodes) . ')';
            foreach ($nodes as $node) {
                $id = (string) ($node['id'] ?? '');
                $state = $states[$id]->state ?? 'unknown';
                $lines[] = '- ' . ($node['name'] ?? $id) . ' (' . ($node['location'] ?? '?') . '): reported ' . ($node['status'] ?? 'unknown') . ', health ' . $state
                    . ', last heartbeat ' . ($node['last_heartbeat_at'] ?? 'never');
            }

            try {
                $instances = $client->allProxies()['instances'] ?? [];
                $running = $stopped = 0;
                foreach ($instances as $i) {
                    $status = strtolower((string) ($i['status'] ?? ''));
                    if (in_array($status, ['deleted', 'terminated', 'removed'], true)) {
                        continue;
                    }
                    in_array($status, ['suspended', 'stopped'], true) ? $stopped++ : $running++;
                }
                $lines[] = '';
                $lines[] = 'PROXIES: ' . ($running + $stopped) . ' total, ' . $running . ' running, ' . $stopped . ' stopped';
            } catch (Throwable $e) {
                $lines[] = '';
                $lines[] = 'PROXIES: Not Available (control plane did not answer)';
            }
        } catch (Throwable $e) {
            $lines[] = '';
            $lines[] = 'NODES / PROXIES: Not Available — the control plane could not be reached.';
        }

        // Stock
        $lines[] = '';
        $lines[] = 'STOCK (sellable units per plan, from the last stock sync)';
        foreach (Product::where('server_id', $server->id)->orderBy('name')->get() as $product) {
            $lines[] = '- ' . $product->name . ': ' . ($product->stock === null ? 'Not Available' : $product->stock);
        }

        // Failed operations + API errors
        if (Schema::ready()) {
            try {
                $failed = DB::table('proxtree_audit_logs')->where('outcome', 'failed')->where('created_at', '>=', $since)
                    ->selectRaw('action, count(*) as c')->groupBy('action')->orderByDesc('c')->limit(5)->get();
                $lines[] = '';
                $lines[] = 'FAILED ADMIN OPERATIONS: ' . (int) $failed->sum('c');
                foreach ($failed as $row) {
                    $lines[] = '- ' . $row->action . ': ' . $row->c;
                }

                $errors = DB::table('proxtree_api_errors')->where('server_id', $server->id)->where('last_seen_at', '>=', $since)
                    ->orderByDesc('occurrences')->limit(5)->get();
                $lines[] = '';
                $lines[] = 'CONTROL-PLANE API ERRORS (grouped): ' . $errors->count() . ' group(s)';
                foreach ($errors as $row) {
                    $lines[] = '- ' . $row->operation . ' HTTP ' . ($row->http_status ?? 'n/a') . ' x' . $row->occurrences;
                }
            } catch (Throwable $e) {
                $lines[] = '';
                $lines[] = 'FAILED OPERATIONS / API ERRORS: Not Available';
            }
        }

        return implode("\n", $lines);
    }
}
