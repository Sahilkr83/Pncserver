<?php

namespace App\ResellerCore;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ApplicationQueue
{
    public const STATE_KEY = 'reseller:application-queue:v2';

    public function status(int $customer): array
    {
        return $this->dispatch('status', $customer);
    }

    public function join(int $customer): array
    {
        return $this->dispatch('join', $customer);
    }

    public function requireSession(int $customer, ?string $token, bool $activity = false): void
    {
        $this->dispatch($activity ? 'activity' : 'require', $customer, $token);
    }

    public function leave(int $customer, ?string $token): void
    {
        $this->dispatch('leave', $customer, $token);
    }

    public function stats(): array
    {
        return $this->dispatch('stats');
    }

    public function pause(bool $paused): void
    {
        $this->dispatch('pause', supplied: $paused ? 'true' : 'false');
    }

    public static function limits(): array
    {
        $defaults = config('reseller.queue');
        $configured = Settings::findOrFail(1)->configuration['application_queue'] ?? [];
        return array_replace($defaults, array_intersect_key($configured, $defaults));
    }

    private function dispatch(string $action, int $customer = 0, ?string $supplied = null): array
    {
        $limits = self::limits();
        try {
            $result = Cache::store('redis')->lock(self::STATE_KEY . ':lock', 5)->block(2,
                fn () => Redis::connection('cache')->eval(
                    file_get_contents(__DIR__ . '/application-queue.lua'), 1, self::STATE_KEY,
                    now()->getTimestamp(), $action, $customer, $supplied ?? '', (string) Str::uuid(),
                    $limits['max_active'], $limits['max_waiting'], $limits['inactivity_seconds'],
                    $limits['duration_seconds'], $limits['waiting_seconds'],
                )
            );
            $state = json_decode($result, true, flags: JSON_THROW_ON_ERROR);
        } catch (LockTimeoutException|\RedisException|\Predis\Connection\ConnectionException|\JsonException|\TypeError) {
            throw ValidationException::withMessages(['queue' => __('reseller.queue.unavailable')]);
        }

        if (isset($state['error'])) {
            throw ValidationException::withMessages(['queue' => __('reseller.queue.' . $state['error'])]);
        }

        return array_replace(['token' => null, 'expires' => null, 'position' => null, 'average_wait' => null], $state);
    }
}
