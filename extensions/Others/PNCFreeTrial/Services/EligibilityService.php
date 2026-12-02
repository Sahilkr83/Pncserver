<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Services;

use App\Models\Service;
use App\Models\User;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialException;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialProduct;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialRequest;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialSignal;
use Paymenter\Extensions\Others\PNCFreeTrial\Support\Settings;

/**
 * Decides whether a customer may request a trial and how risky the request looks.
 *
 * Hard blocks (limits, cooldown, verification, duplicate verified email/phone, history) return
 * a clear customer-facing reason. Soft signals (IP, fingerprint, duplicate-account patterns)
 * only add to a risk score and flags: IP alone never identifies a customer.
 *
 * History is read from pnc_trial_requests / pnc_trial_signals, which are never deleted
 * when a service is deleted, so deletion cannot be used to bypass limits.
 */
class EligibilityService
{
    /**
     * @param  array{ip?:?string,fingerprint?:?string}  $context
     * @return array{allowed:bool,reasons:string[],risk_score:int,risk_flags:string[],signals:array<string,string>}
     */
    public function check(User $user, TrialProduct $tp, array $context = []): array
    {
        $reasons = [];
        $score = 0;
        $flags = [];
        $exception = $this->activeException($user, $tp);

        if (!$tp->enabled || !$tp->product_id) {
            return $this->result(false, ['This product is not available for trials.'], 0, [], []);
        }

        // Verification requirements
        if (Settings::get('require_email_verified') && !$user->email_verified_at) {
            $reasons[] = 'Please verify your email address before requesting a trial.';
        }
        $phone = $this->phoneOf($user);
        if (Settings::get('require_phone') && !$phone) {
            $reasons[] = 'Please add a phone number to your account before requesting a trial.';
        }

        // Existing customers
        if (Settings::get('block_existing_customers') && !$exception && $this->hasPaidService($user)) {
            $reasons[] = 'Trials are only available to new customers.';
        }

        $history = TrialRequest::query()
            ->where('user_id', $user->id)
            ->whereNotIn('status', ['rejected', 'cancelled']); // rejected/cancelled requests do not use up a trial

        // Open request for same product
        if ((clone $history)->where('product_id', $tp->product_id)->whereIn('status', ['pending', 'info_requested', 'awaiting_payment', 'approved'])->exists()) {
            $reasons[] = 'You already have an open trial request for this product.';
        }

        $extra = $exception?->extra_trials ?? 0;

        // Per product per customer
        $perProduct = (int) ($tp->max_per_customer ?: Settings::get('max_trials_per_product', 1));
        if ($perProduct > 0 && (clone $history)->where('product_id', $tp->product_id)->count() >= $perProduct + $extra) {
            $reasons[] = 'You have reached the trial limit for this product.';
        }

        // Per customer across all products
        $perCustomer = (int) Settings::get('max_trials_per_customer', 0);
        if ($perCustomer > 0 && (clone $history)->count() >= $perCustomer + $extra) {
            $reasons[] = 'You have reached the maximum number of trials for your account.';
        }

        // Lifetime (counts rejected-after-approval etc. too: any request that was ever approved)
        $lifetime = (int) Settings::get('lifetime_trial_limit', 0);
        if ($lifetime > 0 && TrialRequest::where('user_id', $user->id)->whereNotNull('decided_at')->where('status', '!=', 'rejected')->count() >= $lifetime + $extra) {
            $reasons[] = 'You have reached the lifetime trial limit.';
        }

        // Product-wide cap
        if ($tp->max_requests !== null && TrialRequest::where('product_id', $tp->product_id)->whereNotIn('status', ['rejected', 'cancelled'])->count() >= $tp->max_requests) {
            $reasons[] = 'All trial slots for this product have been taken.';
        }

        // Cooldown
        $cooldown = (int) Settings::get('cooldown_hours', 0);
        if ($cooldown > 0 && !$exception) {
            $last = TrialRequest::where('user_id', $user->id)->latest('created_at')->first();
            if ($last && $last->created_at->gt(now()->subHours($cooldown))) {
                $reasons[] = 'Please wait until ' . $last->created_at->copy()->addHours($cooldown)->format('M d, Y H:i') . ' UTC before requesting another trial.';
            }
        }

        // Signals (hashed): duplicate verified email / phone, plus soft IP and fingerprint risk
        $signals = $this->signalsFor($user, $phone, $context);
        if (!($exception?->bypass_signals)) {
            foreach ($signals as $type => $hash) {
                $others = TrialSignal::query()
                    ->where('type', $type)
                    ->where('value_hash', $hash)
                    ->where(function ($q) use ($user) {
                        $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id);
                    })
                    ->whereIn('request_id', TrialRequest::query()->whereNotIn('status', ['rejected', 'cancelled'])->select('id'))
                    ->distinct()->count('user_id');

                if ($others === 0) {
                    continue;
                }

                switch ($type) {
                    case 'email':
                        if (Settings::get('block_duplicate_email')) {
                            $reasons[] = 'A trial has already been used with this email address.';
                        }
                        break;
                    case 'phone':
                        if (Settings::get('block_duplicate_phone')) {
                            $reasons[] = 'A trial has already been used with this phone number.';
                        }
                        break;
                    case 'ip':
                        if (Settings::get('block_duplicate_ip')) {
                            $reasons[] = 'A trial has already been requested from this network.';
                        } else {
                            $score += min(30, 10 * $others);
                            $flags[] = "ip_shared_with_{$others}_other_accounts";
                        }
                        break;
                    case 'fingerprint':
                        $score += min(40, 20 * $others);
                        $flags[] = "device_shared_with_{$others}_other_accounts";
                        break;
                }
            }
        }

        // Duplicate-account risk: normalized email matches (plus-tags, dotted gmail) are caught by the
        // 'email' signal above; the checks below add soft risk for brand-new or unverified accounts.
        if ($user->created_at && $user->created_at->gt(now()->subHour())) {
            $score += 10;
            $flags[] = 'account_created_within_the_last_hour';
        }
        if (!$user->email_verified_at) {
            $score += 15;
            $flags[] = 'email_not_verified';
        }

        $blockAt = (int) Settings::get('risk_block_threshold', 0);
        if ($blockAt > 0 && $score >= $blockAt && !$exception) {
            $reasons[] = 'This request could not be accepted automatically. Please contact support.';
        }

        return $this->result($reasons === [], array_values(array_unique($reasons)), min($score, 100), $flags, $signals);
    }

    /** Persist the hashed signals for a stored request (call inside the request-creation transaction). */
    public function storeSignals(TrialRequest $request, array $signals): void
    {
        foreach ($signals as $type => $hash) {
            TrialSignal::create([
                'request_id' => $request->id,
                'user_id' => $request->user_id,
                'type' => $type,
                'value_hash' => $hash,
            ]);
        }
    }

    /** @return array<string,string> */
    public function signalsFor(User $user, ?string $phone, array $context): array
    {
        $signals = ['email' => $this->hash($this->normalizeEmail($user->email))];

        if ($phone) {
            $signals['phone'] = $this->hash(preg_replace('/\D+/', '', $phone));
        }
        if (!empty($context['ip'])) {
            $signals['ip'] = $this->hash($context['ip']);
        }
        if (Settings::get('use_fingerprint') && !empty($context['fingerprint'])) {
            $signals['fingerprint'] = $this->hash($context['fingerprint']);
        }

        return $signals;
    }

    /** Collapses plus-tags and gmail dots so a+1@x.com and a@x.com are the same person. */
    public function normalizeEmail(string $email): string
    {
        $email = strtolower(trim($email));
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $local = explode('+', $local, 2)[0];
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local . '@' . $domain;
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) (Settings::get('signal_secret') ?: config('app.key')));
    }

    private function phoneOf(User $user): ?string
    {
        $key = (string) Settings::get('phone_property_key', 'phone');
        $value = $user->properties()->where('key', $key)->value('value');

        return $value ? (string) $value : null;
    }

    private function hasPaidService(User $user): bool
    {
        return Service::where('user_id', $user->id)
            ->whereIn('status', ['active', 'suspended'])
            ->where('price', '>', 0)
            ->exists();
    }

    private function activeException(User $user, TrialProduct $tp): ?TrialException
    {
        return TrialException::where('user_id', $user->id)
            ->where(function ($q) use ($tp) {
                $q->whereNull('product_id')->orWhere('product_id', $tp->product_id);
            })
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest()
            ->first();
    }

    private function result(bool $allowed, array $reasons, int $score, array $flags, array $signals): array
    {
        return ['allowed' => $allowed, 'reasons' => $reasons, 'risk_score' => $score, 'risk_flags' => $flags, 'signals' => $signals];
    }
}
