<?php

namespace Paymenter\Extensions\Servers\ProxTree\Jobs;

use App\Models\Product;
use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Paymenter\Extensions\Servers\ProxTree\Services\Notifier;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeLog;
use Throwable;

class SyncStockJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 60;

    public function handle(): void
    {
        $serverIds = Server::where('extension', 'ProxTree')->pluck('id');

        if ($serverIds->isEmpty()) {
            return;
        }

        Product::whereIn('server_id', $serverIds)
            ->with('server')
            ->chunkById(50, function ($products) {
                foreach ($products as $product) {
                    try {
                        $availability = ProxTreeProvisioner::availabilityFor($product);
                        $plan = ProxTreeProvisioner::planConfig($product);

                        // Sellable units = how many complete plans the node can
                        // still host. One plan needs ip_count IPs; with
                        // instances_per_ip > 1 each of those IPs must have that
                        // many free slots, which the control plane already folds
                        // into best_node_free_bundles (fallback: raw slots).
                        $detail = $availability['detail'] ?? [];
                        $bundles = $detail['best_node_free_bundles'] ?? null;
                        $perPlan = $bundles !== null
                            ? (int) $bundles
                            : (int) ($detail['best_node_free_slots'] ?? 0);
                        $units = max(0, intdiv($perPlan, $plan['ip_count']));

                        if ($product->stock !== $units) {
                            SafeLog::info('ProxTree: stock drift for product ' . $product->id . ' (' . var_export($product->stock, true) . ' -> ' . $units . ')');
                            $product->update(['stock' => $units]);
                        }

                        $threshold = max(0, (int) (Notifier::settingsFor($product->server)['low_stock_threshold'] ?? 0));
                        if ($threshold > 0 && $units <= $threshold) {
                            Notifier::admin(
                                $product->server,
                                ($units === 0 ? 'Out of stock: ' : 'Low stock: ') . $product->name,
                                $units === 0
                                    ? 'Plan "' . $product->name . '" is sold out — the control plane has no capacity for another one.'
                                    : 'Plan "' . $product->name . '" can only be sold ' . $units . ' more time(s) (alert threshold ' . $threshold . ').',
                                'stock-' . $product->id . '-' . ($units === 0 ? 'out' : 'low'),
                                12 * 3600,
                            );
                        }
                    } catch (Throwable $e) {
                        SafeLog::warning('ProxTree: stock sync failed for product ' . $product->id . ': ' . $e->getMessage());
                    }
                }
            });
    }
}
