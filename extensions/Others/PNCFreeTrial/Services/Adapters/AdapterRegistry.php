<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Services\Adapters;

use App\Models\Product;

/**
 * Maps products to adapters. 'auto' picks the first adapter that supports the product,
 * otherwise falls back to the manual adapter. Third parties can add adapters with register().
 */
class AdapterRegistry
{
    /** @var array<string, class-string<TrialAdapter>> */
    private static array $adapters = [
        'virtpanel' => VirtPanelAdapter::class,
        'proxtree' => ProxTreeAdapter::class,
        'manual' => ManualAdapter::class,
    ];

    public static function register(string $key, string $class): void
    {
        self::$adapters[$key] = $class;
    }

    /** @return array<string, string> key => label */
    public static function options(): array
    {
        $out = ['auto' => 'Auto-detect'];
        foreach (self::$adapters as $key => $class) {
            $out[$key] = (new $class)->label();
        }

        return $out;
    }

    public static function get(string $key): TrialAdapter
    {
        $class = self::$adapters[$key] ?? ManualAdapter::class;

        return new $class;
    }

    public static function forProduct(Product $product, string $preferred = 'auto'): TrialAdapter
    {
        if ($preferred !== 'auto') {
            $adapter = self::get($preferred);
            if ($preferred === 'manual' || $adapter->supportsProduct($product)) {
                return $adapter;
            }

            return new ManualAdapter; // chosen adapter does not fit this product: never guess
        }

        foreach (self::$adapters as $key => $class) {
            if ($key === 'manual') {
                continue;
            }
            $adapter = new $class;
            if ($adapter->supportsProduct($product)) {
                return $adapter;
            }
        }

        return new ManualAdapter;
    }
}
