<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Livewire\Client\Concerns;

use App\Exceptions\DisplayException;
use Illuminate\Support\Facades\RateLimiter;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Setting;

/**
 * Uniform RateLimiter guard for mutating Livewire actions, keyed per
 * action + managed server + user so one busy server cannot starve another.
 *
 * Limits are configurable by admins under Proxmox VE → Settings.
 */
trait ThrottlesActions
{
    /**
     * @throws DisplayException when the user is over the attempt budget
     */
    protected function throttle(string $action, int $maxAttempts = 5, int $decaySeconds = 60): void
    {
        $maxAttempts = $this->configuredLimit('rate_limit_' . $action . '_max_attempts', $maxAttempts);
        $decaySeconds = $this->configuredLimit('rate_limit_' . $action . '_decay_seconds', $decaySeconds);

        if ($maxAttempts <= 0) {
            return;
        }

        $key = 'proxmoxve:' . $action . ':' . $this->server->id . ':' . auth()->id();

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            throw new DisplayException(__('proxmoxve::manage.rate_limited', [
                'seconds' => RateLimiter::availableIn($key),
            ]));
        }

        RateLimiter::increment($key, $decaySeconds);
    }

    private function configuredLimit(string $key, int $fallback): int
    {
        $specific = Setting::get($key);
        if ($specific !== null) {
            return (int) $specific;
        }

        // Try the category default before falling back to the hard-coded value.
        $category = preg_replace('/_(max_attempts|decay_seconds)$/', '', $key);
        $category = str_replace(['_request', '_cancel', '_hostname', '_onboot'], '', $category);
        $categoryValue = Setting::get($category . (str_ends_with($key, '_max_attempts') ? '_max_attempts' : '_decay_seconds'));

        return $categoryValue !== null ? (int) $categoryValue : $fallback;
    }
}
