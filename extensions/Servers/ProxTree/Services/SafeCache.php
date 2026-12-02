<?php

namespace Paymenter\Extensions\Servers\ProxTree\Services;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cache::remember that degrades to a direct call when the cache store itself
 * fails (permissions, full disk, driver outage). A cache write failure must
 * never take a page down — the value is computed fresh instead.
 */
final class SafeCache
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function remember(string $key, int $ttl, callable $callback): mixed
    {
        try {
            return Cache::remember($key, $ttl, $callback);
        } catch (Throwable $e) {
            report($e);

            return $callback();
        }
    }

    public static function forget(string $key): void
    {
        try {
            Cache::forget($key);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  \DateTimeInterface|\DateInterval|int|null  $ttl
     */
    public static function put(string $key, mixed $value, mixed $ttl = null): void
    {
        try {
            Cache::put($key, $value, $ttl);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            return Cache::get($key, $default);
        } catch (Throwable $e) {
            report($e);

            return $default;
        }
    }
}
