<?php

namespace App\ResellerCore;

use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Eligibility
{
    private const ALLOCATIONS = [
        'VirtPanel' => 'ext_virtpanel_servers',
        'ProxmoxVE' => 'ext_proxmoxve_servers',
    ];

    public const MAXIMUM_MINIMUM = 100;

    public static function providers(): array
    {
        return once(fn () => array_filter(self::ALLOCATIONS, fn (string $table) => Schema::hasTable($table)));
    }

    public static function minimum(array $config): int
    {
        return (int) ($config['minimum_services'] ?? 1);
    }

    public static function supportedProducts(): Builder
    {
        return Product::query()->whereHas('server', fn ($query) => $query->where('type', 'server')->whereIn('extension', array_keys(self::providers())));
    }

    public static function publicProducts(array $products): Collection
    {
        return self::supportedProducts()->whereKey($products)->where('hidden', false)
            ->where(fn ($query) => $query->whereNull('stock')->orWhere('stock', '>', 0))
            ->has('category')
            ->with(['category', 'plans.prices.currency'])->orderBy('sort')->get()
            ->filter(fn (Product $product) => $product->price()->available);
    }

    public static function ownership(int $user, array $products, bool $active = false): bool
    {
        return self::services($user, $products)
            ->when($active, fn ($query) => $query->where('status', Service::STATUS_ACTIVE))->exists();
    }

    private static function services(int $user, array $products): Builder
    {
        return Service::query()->where('user_id', $user)->whereIn('product_id', $products)
            ->whereHas('product.server', fn ($query) => $query->where('type', 'server')->whereIn('extension', array_keys(self::providers())));
    }

    public static function forCustomer(int $user, array $products): Collection
    {
        if (!$products || !self::providers()) {
            return collect();
        }

        return self::services($user, $products)->where('status', Service::STATUS_ACTIVE)
            ->where(function ($query) {
                foreach (self::providers() as $provider => $table) {
                    $query->orWhere(fn ($query) => $query
                        ->whereHas('product.server', fn ($server) => $server->where('extension', $provider))
                        ->whereExists(self::allocations($table)->select('id')->whereColumn("$table.service_id", 'services.id')));
                }
            })->with('product:id,name')->orderBy('id')->get();
    }

    public static function lockEligible(int $user, ?int $selected, array $products, int $minimum = 1): ?Service
    {
        if (!$selected || !$products || !self::providers()) {
            return null;
        }

        $services = self::services($user, $products)->where('status', Service::STATUS_ACTIVE)
            ->when($minimum === 1, fn ($query) => $query->whereKey($selected))
            ->orderBy('id')->lockForUpdate()->get();
        if (!$services->contains('id', $selected)) {
            return null;
        }

        $qualified = 0;
        $chosen = null;
        $tables = [];
        foreach ($services as $service) {
            $productId = $service->product_id;
            if (!array_key_exists($productId, $tables)) {
                $product = Product::whereKey($productId)->lockForUpdate()->first(['id', 'server_id']);
                $provider = $product ? Server::whereKey($product->server_id)->lockForUpdate()->first(['extension'])?->extension : null;
                $tables[$productId] = self::providers()[$provider] ?? null;
            }
            $table = $tables[$productId];
            if (!$table || !self::allocations($table)->where('service_id', $service->id)->lockForUpdate()->first(['id'])) {
                continue;
            }

            $qualified++;
            if ((int) $service->id === $selected) {
                $chosen = $service;
            }
            if ($chosen && $qualified >= $minimum) {
                return $chosen;
            }
        }

        return null;
    }

    private static function allocations(string $table): \Illuminate\Database\Query\Builder
    {
        return DB::table($table)->where('status', 'active')->where('vmid', '>', 0);
    }
}
