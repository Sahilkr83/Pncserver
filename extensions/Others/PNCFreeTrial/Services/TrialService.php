<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Services;

use App\Enums\InvoiceTransactionStatus;
use App\Helpers\ExtensionHelper;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PNCFreeTrial\Enums\RequestStatus;
use Paymenter\Extensions\Others\PNCFreeTrial\Jobs\ProvisionTrialJob;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialProduct;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\TrialRequest;
use Paymenter\Extensions\Others\PNCFreeTrial\Support\Audit;
use Paymenter\Extensions\Others\PNCFreeTrial\Support\Durations;
use Paymenter\Extensions\Others\PNCFreeTrial\Support\Settings;
use Paymenter\Extensions\Others\PNCFreeTrial\Support\TrialRuleException;
use Throwable;

/**
 * Request lifecycle up to provisioning: submit -> (approve | reject | ask for info) -> invoice -> paid -> provision job.
 *
 * Everything that matters is decided server-side from admin-set data. The customer
 * only chooses a product, plan, hostname/OS/config fields and gives a reason.
 * Price and duration are never read from customer input.
 */
class TrialService
{
    public function __construct(private readonly EligibilityService $eligibility = new EligibilityService) {}

    /**
     * Create a Pending request. Serialized per user (row lock) so simultaneous submits cannot
     * both pass the limit checks.
     *
     * @param  array{plan_id?:int|string|null,hostname?:?string,os?:?string,config?:array,reason?:?string,accept_terms?:mixed}  $input
     * @param  array{ip?:?string,fingerprint?:?string}  $context
     *
     * @throws TrialRuleException
     */
    public function submit(User $user, TrialProduct $tp, array $input, array $context = []): TrialRequest
    {
        try {
            $request = $this->createPending($user, $tp, $input, $context);
        } catch (TrialRuleException $e) {
            // Logged after the transaction rolled back, so the block itself is kept in the audit trail.
            Audit::log('request_blocked', $e->getMessage(), ['product_id' => $tp->product_id], null, null, 'customer');

            throw $e;
        }

        // Products with manual approval off are approved automatically, unless the request is flagged.
        if (!$tp->manual_approval && $request->risk_score < (int) Settings::get('risk_flag_threshold', 50)) {
            try {
                $request = $this->approveInternal($request->id, null, []);
            } catch (Throwable $e) {
                report($e);
                Audit::log('auto_approve_failed', $e->getMessage(), [], $request->id, null, 'system');
            }
        }

        return $request;
    }

    private function createPending(User $user, TrialProduct $tp, array $input, array $context): TrialRequest
    {
        return DB::transaction(function () use ($user, $tp, $input, $context) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $tp = TrialProduct::whereKey($tp->id)->lockForUpdate()->firstOrFail();

            $check = $this->eligibility->check($user, $tp, $context);
            if (!$check['allowed']) {
                throw new TrialRuleException($check['reasons']);
            }

            $product = Product::find($tp->product_id);
            if (!$product) {
                throw TrialRuleException::because('This product is not available for trials.');
            }

            $data = $this->validateInput($product, $tp, $input);

            $price = $tp->isPaid() ? (float) $tp->price : 0.0;
            if ($price > 0 && !Currency::where('code', $tp->currency_code)->exists()) {
                throw TrialRuleException::because('This trial is temporarily unavailable. Please contact support.');
            }

            $request = TrialRequest::create([
                'user_id' => $user->id,
                'user_email' => $user->email,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'plan_id' => $data['plan_id'],
                'status' => RequestStatus::Pending,
                'mode' => $price > 0 ? 'paid' : 'free',
                'price' => $price,
                'currency_code' => $tp->currency_code ?: 'INR',
                'duration_minutes' => Durations::forProduct($tp),
                'hostname' => $data['hostname'],
                'os' => $data['os'],
                'config' => $data['config'],
                'reason' => $data['reason'],
                'terms_accepted_at' => now(),
                'risk_score' => $check['risk_score'],
                'risk_flags' => $check['risk_flags'],
                'ip_address' => $context['ip'] ?? null,
            ]);

            $this->eligibility->storeSignals($request, $check['signals']);
            Audit::log('request_submitted', null, ['product_id' => $product->id, 'mode' => $request->mode, 'risk_score' => $request->risk_score], $request->id, null, 'customer');

            return $request;
        });
    }

    /** @throws TrialRuleException */
    public function approve(TrialRequest $request, User $admin, array $overrides = []): TrialRequest
    {
        $this->authorize($admin, 'admin.pnc-free-trial.approve');

        return $this->approveInternal($request->id, $admin, $overrides);
    }

    /** @throws TrialRuleException */
    public function reject(TrialRequest $request, User $admin, ?string $note = null): TrialRequest
    {
        $this->authorize($admin, 'admin.pnc-free-trial.approve');

        return DB::transaction(function () use ($request, $admin, $note) {
            $r = $this->lockOpen($request->id, [RequestStatus::Pending, RequestStatus::InfoRequested, RequestStatus::AwaitingPayment]);
            $this->cancelInvoice($r);
            $r->update(['status' => RequestStatus::Rejected, 'decided_by' => $admin->id, 'decided_at' => now(), 'admin_notes' => $this->appendNote($r->admin_notes, $note)]);
            Audit::log('request_rejected', $note, [], $r->id);

            return $r;
        });
    }

    /** @throws TrialRuleException */
    public function requestInfo(TrialRequest $request, User $admin, string $message): TrialRequest
    {
        $this->authorize($admin, 'admin.pnc-free-trial.approve');
        if (trim($message) === '') {
            throw TrialRuleException::because('Please write what information you need from the customer.');
        }

        return DB::transaction(function () use ($request, $admin, $message) {
            $r = $this->lockOpen($request->id, [RequestStatus::Pending, RequestStatus::InfoRequested]);
            $r->update(['status' => RequestStatus::InfoRequested, 'info_request' => $message]);
            Audit::log('info_requested', $message, [], $r->id);

            return $r;
        });
    }

    public function addNote(TrialRequest $request, User $admin, string $note): TrialRequest
    {
        $this->authorize($admin, 'admin.pnc-free-trial.view');
        $request->update(['admin_notes' => $this->appendNote($request->admin_notes, $note)]);
        Audit::log('note_added', null, [], $request->id);

        return $request;
    }

    /**
     * Called for every paid Paymenter invoice. Idempotent: a duplicate event, duplicate gateway webhook
     * or manual re-processing finds paid_at already set and does nothing.
     *
     * Payment is verified from Paymenter's own records (invoice status + succeeded transactions),
     * never from anything the customer submitted.
     */
    public function onInvoicePaid(Invoice $invoice): void
    {
        $items = $invoice->items()->where('reference_type', TrialRequest::class)->get();

        foreach ($items as $item) {
            DB::transaction(function () use ($item, $invoice) {
                $r = TrialRequest::whereKey($item->reference_id)->lockForUpdate()->first();
                if (!$r || $r->paid_at) {
                    return;
                }

                if ((int) $r->invoice_id !== (int) $invoice->id || (int) $r->user_id !== (int) $invoice->user_id) {
                    Audit::log('payment_rejected_mismatch', 'Invoice does not belong to this request.', ['invoice_id' => $invoice->id], $r->id, null, 'system');

                    return;
                }

                if ($r->status !== RequestStatus::AwaitingPayment) {
                    Audit::log('payment_ignored_wrong_state', 'Payment received while request was ' . $r->status->value . '.', ['invoice_id' => $invoice->id], $r->id, null, 'system');

                    return;
                }

                $fresh = Invoice::find($invoice->id);
                $paid = (float) $fresh->transactions()->where('status', InvoiceTransactionStatus::Succeeded)->sum('amount');

                if ($fresh->status !== 'paid' || $fresh->currency_code !== $r->currency_code || $paid + 0.005 < (float) $r->price) {
                    Audit::log('payment_not_verified', 'Invoice paid status, currency or amount did not match.', ['invoice_id' => $invoice->id, 'paid' => $paid, 'expected' => (float) $r->price], $r->id, null, 'system');

                    return;
                }

                $r->update(['paid_at' => now(), 'status' => RequestStatus::Approved]);
                Audit::log('payment_confirmed', null, ['invoice_id' => $invoice->id, 'amount' => $paid], $r->id, null, 'system');

                ProvisionTrialJob::dispatch($r->id)->afterCommit();
            });
        }
    }

    // ------------------------------------------------------------------ internals

    private function approveInternal(int $requestId, ?User $admin, array $overrides): TrialRequest
    {
        return DB::transaction(function () use ($requestId, $admin, $overrides) {
            $r = $this->lockOpen($requestId, [RequestStatus::Pending, RequestStatus::InfoRequested]);

            if (isset($overrides['price'])) {
                $price = round((float) $overrides['price'], 2);
                if ($price < 0) {
                    throw TrialRuleException::because('The trial price cannot be negative.');
                }
                $r->price = $price;
                $r->mode = $price > 0 ? 'paid' : 'free';
            }
            if (isset($overrides['duration_minutes'])) {
                $r->duration_minutes = Durations::clamp((int) $overrides['duration_minutes']);
            }
            if (!empty($overrides['plan_id'])) {
                $product = Product::find($r->product_id);
                if (!$product || !$product->plans()->whereKey((int) $overrides['plan_id'])->exists()) {
                    throw TrialRuleException::because('That plan does not belong to this product.');
                }
                $r->plan_id = (int) $overrides['plan_id'];
            }
            if (!empty($overrides['config']) && is_array($overrides['config'])) {
                $r->config = array_merge($r->config ?? [], $overrides['config']);
            }

            $r->decided_by = $admin?->id;
            $r->decided_at = now();
            if (!empty($overrides['note'])) {
                $r->admin_notes = $this->appendNote($r->admin_notes, $overrides['note']);
            }

            if ($r->isPaid()) {
                $r->status = RequestStatus::AwaitingPayment;
                $r->save();
                $this->createInvoice($r);
            } else {
                $r->status = RequestStatus::Approved;
                $r->save();
                ProvisionTrialJob::dispatch($r->id)->afterCommit();
            }

            Audit::log('request_approved', $overrides['note'] ?? null, ['price' => (float) $r->price, 'duration_minutes' => $r->duration_minutes, 'overrides' => array_keys($overrides)], $r->id, null, $admin ? 'admin' : 'system');

            return $r;
        });
    }

    /** One invoice per request, ever. A second call returns the existing one. */
    private function createInvoice(TrialRequest $r): Invoice
    {
        if ($r->invoice_id && ($existing = Invoice::find($r->invoice_id))) {
            return $existing;
        }

        $invoice = new Invoice([
            'user_id' => $r->user_id,
            'currency_code' => $r->currency_code,
            'due_at' => now()->addDays(7),
        ]);
        $invoice->save();

        // The item references the trial request (not a Service), so core ProcessPaidInvoiceService ignores it
        // and provisioning stays under this extension's control.
        $invoice->items()->create([
            'reference_id' => $r->id,
            'reference_type' => TrialRequest::class,
            'price' => $r->price,
            'quantity' => 1,
            'description' => 'Trial: ' . $r->product_name . ' (' . Durations::human($r->duration_minutes) . ')',
        ]);

        $r->update(['invoice_id' => $invoice->id]);
        Audit::log('invoice_created', null, ['invoice_id' => $invoice->id, 'amount' => (float) $r->price], $r->id);

        return $invoice;
    }

    private function cancelInvoice(TrialRequest $r): void
    {
        if ($r->invoice_id && $r->paid_at === null) {
            Invoice::whereKey($r->invoice_id)->where('status', 'pending')->update(['status' => 'cancelled']);
        }
    }

    /** @param RequestStatus[] $allowed */
    private function lockOpen(int $id, array $allowed): TrialRequest
    {
        $r = TrialRequest::whereKey($id)->lockForUpdate()->first();
        if (!$r) {
            throw TrialRuleException::because('Request not found.');
        }
        if (!in_array($r->status, $allowed, true)) {
            throw TrialRuleException::because('This request is already ' . $r->status->label() . ' and cannot be changed this way.');
        }

        return $r;
    }

    /** @throws TrialRuleException */
    private function authorize(?User $user, string $permission): void
    {
        if (!$user || !$user->hasPermission($permission)) {
            throw TrialRuleException::because('You do not have permission to do this.');
        }
    }

    private function appendNote(?string $existing, ?string $note): ?string
    {
        if (!$note || trim($note) === '') {
            return $existing;
        }
        $line = '[' . now()->format('Y-m-d H:i') . ' UTC] ' . trim($note);

        return $existing ? $existing . "\n" . $line : $line;
    }

    /**
     * Validates customer input against what the product supports. Unknown config keys are dropped.
     *
     * @return array{plan_id:int,hostname:?string,os:?string,config:array,reason:string}
     */
    private function validateInput(Product $product, TrialProduct $tp, array $input): array
    {
        $errors = [];

        if (empty($input['accept_terms'])) {
            $errors[] = 'You must accept the Trial Terms and Conditions.';
        }

        $reason = trim((string) ($input['reason'] ?? ''));
        if (mb_strlen($reason) < 10) {
            $errors[] = 'Please tell us briefly why you want this trial (at least 10 characters).';
        }
        $reason = mb_substr($reason, 0, 1000);

        $hostname = trim((string) ($input['hostname'] ?? ''));
        if ($hostname !== '' && !preg_match('/^[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/', $hostname)) {
            $errors[] = 'The hostname may only contain letters, numbers, dots and hyphens.';
        }

        $os = trim((string) ($input['os'] ?? ''));
        if ($os !== '' && !preg_match('/^[A-Za-z0-9 ._\-\/:()]{1,100}$/', $os)) {
            $errors[] = 'The operating system value is not valid.';
        }

        // Plan must belong to this product and be allowed by the admin for trials.
        $plans = $product->plans()->get();
        $allowed = $tp->allowed_plan_ids ?: $plans->pluck('id')->all();
        $requested = !empty($input['plan_id']) ? (int) $input['plan_id'] : null;
        if ($requested !== null) {
            if (!in_array($requested, array_map('intval', $allowed), true) || !$plans->contains('id', $requested)) {
                $errors[] = 'The selected configuration is not available for trials.';
            }
            $planId = $requested;
        } else {
            $candidates = $plans->filter(fn ($p) => in_array((int) $p->id, array_map('intval', $allowed), true));
            $planId = (int) ($candidates->firstWhere('type', 'free')?->id ?? $candidates->first()?->id ?? 0);
            if (!$planId) {
                $errors[] = 'This product has no plan available for trials.';
            }
        }

        // Only keep config fields the product's own checkout config defines.
        $config = [];
        $supported = $this->supportedConfigNames($product);
        foreach ((array) ($input['config'] ?? []) as $key => $value) {
            if (is_string($key) && in_array($key, $supported, true) && (is_scalar($value) || $value === null)) {
                $config[$key] = is_string($value) ? mb_substr($value, 0, 255) : $value;
            }
        }
        if ($hostname !== '' && in_array('hostname', $supported, true)) {
            $config['hostname'] = $hostname;
        }
        if ($os !== '' && in_array('os', $supported, true)) {
            $config['os'] = $os;
        }

        if ($errors) {
            throw new TrialRuleException($errors);
        }

        return ['plan_id' => $planId, 'hostname' => $hostname ?: null, 'os' => $os ?: null, 'config' => $config, 'reason' => $reason];
    }

    /** @return string[] names of fields the product's server extension accepts at checkout */
    private function supportedConfigNames(Product $product): array
    {
        try {
            $fields = ExtensionHelper::getCheckoutConfig($product, []);
        } catch (Throwable $e) {
            return [];
        }

        $names = [];
        foreach ((array) $fields as $key => $field) {
            $name = is_array($field) ? ($field['name'] ?? (is_string($key) ? $key : null)) : (is_object($field) ? ($field->name ?? null) : null);
            if (is_string($name) && $name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }
}
