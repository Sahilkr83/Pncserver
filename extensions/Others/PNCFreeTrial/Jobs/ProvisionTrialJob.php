<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Jobs;

use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\PNCFreeTrial\Enums\RequestStatus;
use Paymenter\Extensions\Others\PNCFreeTrial\Enums\TrialStatus;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\Trial;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialProduct;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialRequest;
use Paymenter\Extensions\Others\PNCFreeTrial\Services\Adapters\AdapterRegistry;
use Paymenter\Extensions\Others\PNCFreeTrial\Services\Adapters\UnsupportedOperation;
use Paymenter\Extensions\Others\PNCFreeTrial\Support\Audit;
use Throwable;

/**
 * Provisions one approved (and, for paid trials, paid) request.
 *
 * Safe against duplicates: unique per request, the request row is locked, trials.request_id is unique,
 * and a trial that already moved past "provisioning" is never provisioned again.
 * A failure is recorded as Provisioning Failed with the error. It is never swallowed and never retried
 * automatically, because a half-created VPS must be checked by an administrator first.
 * The trial clock starts only after the adapter reports success.
 */
class ProvisionTrialJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function __construct(public int $requestId) {}

    public function uniqueId(): string
    {
        return 'pnc-trial-provision-' . $this->requestId;
    }

    public function handle(): void
    {
        $trial = $this->claim();
        if (!$trial) {
            return;
        }

        $request = $trial->request;
        $product = Product::find($trial->product_id);

        try {
            if (!$product) {
                throw new \RuntimeException('The product no longer exists.');
            }

            $tp = TrialProduct::where('product_id', $product->id)->first();
            $adapter = AdapterRegistry::forProduct($product, $tp->adapter ?? 'auto');
            $trial->update(['adapter' => $adapter->key()]);

            if (!$adapter->capabilities()['create']) {
                throw UnsupportedOperation::for($adapter->key(), 'create');
            }

            $service = $this->ensureService($trial, $request, $product);

            $adapter->create($trial, $service);

            $service->update(['status' => Service::STATUS_ACTIVE]);

            $now = now();
            $trial->update([
                'status' => TrialStatus::Active,
                'provisioned_at' => $now,
                'started_at' => $now,                                  // the clock starts here, after success
                'expires_at' => $now->copy()->addMinutes($request->duration_minutes),
                'last_error' => null,
            ]);

            Audit::log('provisioned', null, ['service_id' => $service->id, 'adapter' => $adapter->key(), 'expires_at' => $trial->expires_at?->toIso8601String()], $request->id, $trial->id, 'system');
        } catch (Throwable $e) {
            $trial->update(['status' => TrialStatus::ProvisioningFailed, 'last_error' => Str::limit($e->getMessage(), 1000, '')]);
            Audit::log('provisioning_failed', $e->getMessage(), ['adapter' => $trial->adapter], $request->id, $trial->id, 'system');
            report($e);
        }
    }

    /** Lock the request and create/claim the trial row. Returns null when there is nothing to do. */
    private function claim(): ?Trial
    {
        return DB::transaction(function () {
            $r = TrialRequest::whereKey($this->requestId)->lockForUpdate()->first();

            if (!$r || $r->status !== RequestStatus::Approved) {
                return null;
            }

            // Never provision a paid trial without a verified payment on record.
            if ($r->isPaid() && !$r->paid_at) {
                Audit::log('provision_blocked_unpaid', 'Paid trial has no verified payment.', [], $r->id, null, 'system');

                return null;
            }

            $trial = Trial::firstOrCreate(
                ['request_id' => $r->id],
                [
                    'user_id' => $r->user_id,
                    'product_id' => $r->product_id,
                    'adapter' => 'manual',
                    'status' => TrialStatus::Provisioning,
                ],
            );

            // Already provisioned (or being cleaned up): never provision twice.
            if (!in_array($trial->status, [TrialStatus::Provisioning, TrialStatus::ProvisioningFailed], true)) {
                return null;
            }

            // Another worker started recently.
            if ($trial->status === TrialStatus::Provisioning && $trial->provisioning_started_at && $trial->provisioning_started_at->gt(now()->subMinutes(20))) {
                return null;
            }

            $trial->update([
                'status' => TrialStatus::Provisioning,
                'provisioning_started_at' => now(),
                'provision_attempts' => $trial->provision_attempts + 1,
                'last_error' => null,
            ]);

            return $trial;
        });
    }

    /** One Paymenter Service per trial. A retry reuses it so nothing is duplicated. */
    private function ensureService(Trial $trial, TrialRequest $request, Product $product): Service
    {
        if ($trial->service_id && ($existing = Service::find($trial->service_id))) {
            return $existing;
        }

        return DB::transaction(function () use ($trial, $request, $product) {
            $order = new Order(['user_id' => $request->user_id, 'currency_code' => $request->currency_code]);
            $order->send_create_email = false;
            $order->save();

            // The service itself carries no price: a paid trial is billed through the trial invoice only.
            // expires_at is date-only in Paymenter and stays beyond the real expiry as a safety margin
            // so core billing cron jobs never act on the service before this extension does.
            $days = (int) ceil($request->duration_minutes / 1440) + 1;

            $service = $order->services()->create([
                'user_id' => $request->user_id,
                'currency_code' => $request->currency_code,
                'product_id' => $product->id,
                'plan_id' => $request->plan_id,
                'price' => 0,
                'quantity' => 1,
                'status' => Service::STATUS_PENDING,
                'expires_at' => now()->addDays($days),
            ]);

            foreach (($request->config ?? []) as $key => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $service->properties()->updateOrCreate(['key' => $key], ['name' => $key, 'value' => (string) $value]);
            }

            $trial->update(['service_id' => $service->id]);

            return $service;
        });
    }
}
