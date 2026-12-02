<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Livewire\Client\Concerns;

use App\Exceptions\DisplayException;
use Illuminate\Support\Facades\RateLimiter;
use Paymenter\Extensions\Servers\VirtPanel\Models\Setting;

/**
 * Uniform RateLimiter guard for mutating Livewire actions, keyed per
 * action + managed server + user so one busy server cannot starve another.
 *
 * Limits are configurable by admins under VirtPanel → Settings.
 */
trait ThrottlesActions
{
    /**
     * @throws DisplayException when the user is over the attempt budget
     */
    protected function throttle(string $action, int $maxAttempts = 5, int $decaySeconds = 60): void
    {
        // Settings keys are snake_case ("rate_limit_settings_hostname_…"); the
        // action names are hyphenated for readability, so normalise before the
        // lookup or the admin's values never match and the fallbacks always win.
        $settingsAction = str_replace('-', '_', $action);

        $maxAttempts = $this->configuredLimit('rate_limit_' . $settingsAction . '_max_attempts', $maxAttempts);
        $decaySeconds = $this->configuredLimit('rate_limit_' . $settingsAction . '_decay_seconds', $decaySeconds);

        if ($maxAttempts <= 0) {
            return;
        }

        $key = 'virtpanel:' . $action . ':' . $this->server->id . ':' . auth()->id();

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            throw new DisplayException(__('virtpanel::manage.rate_limited', [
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

    /**
     * Rate-limit budget for an action driven by a raw RateLimiter (Console,
     * Overview power) rather than throttle(): reads the same admin settings,
     * with the given hard-coded fallbacks. A 0 limit disables the guard.
     *
     * @return array{0: int, 1: int} [maxAttempts, decaySeconds]
     */
    protected function rateLimitBudget(string $action, int $fallbackAttempts, int $fallbackDecay): array
    {
        $settingsAction = str_replace('-', '_', $action);

        return [
            $this->configuredLimit('rate_limit_' . $settingsAction . '_max_attempts', $fallbackAttempts),
            $this->configuredLimit('rate_limit_' . $settingsAction . '_decay_seconds', $fallbackDecay),
        ];
    }
}
