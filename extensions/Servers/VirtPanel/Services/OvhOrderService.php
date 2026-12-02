<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Services;

use App\Helpers\NotificationHelper;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Paymenter\Extensions\Servers\VirtPanel\Exceptions\OvhApiException;
use Paymenter\Extensions\Servers\VirtPanel\Models\Node;
use Paymenter\Extensions\Servers\VirtPanel\Models\OvhAccount;
use Paymenter\Extensions\Servers\VirtPanel\Models\OvhPurchase;

/**
 * Auto-purchase of OVH failover IPs through the order cart flow:
 * cart → assign → offer → item → checkout → delivery poll → move to server.
 *
 * Money-related failures are NEVER swallowed: every failure records a failed
 * OvhPurchase row, notifies the admin and rethrows.
 */
class OvhOrderService
{
    /**
     * Order delivery poll bounds (runs inside provisioning — keep contained).
     */
    private const DELIVERY_TIMEOUT = 600;

    private const DELIVERY_INTERVAL = 15;

    /**
     * Full precheck used by provisioning before attempting a purchase:
     * account flags, daily cap and a valid default payment mean.
     */
    public function canAutoPurchase(OvhAccount $account): bool
    {
        if (!$account->active || !$account->auto_purchase_enabled) {
            return false;
        }

        if ($this->purchasesToday($account) >= max(1, $account->auto_purchase_daily_cap)) {
            return false;
        }

        try {
            return $this->hasDefaultPaymentMean($account);
        } catch (Exception) {
            return false;
        }
    }

    /**
     * Number of purchase intents recorded today (any status — a failed order
     * still consumed OVH-side resources and must count against the cap).
     */
    public function purchasesToday(OvhAccount $account): int
    {
        return $account->purchases()->where('created_at', '>=', now()->startOfDay())->count();
    }

    /**
     * Whether the account has a payment mean flagged default + valid (the
     * mean autoPayWithPreferredPaymentMethod would charge).
     */
    public function hasDefaultPaymentMean(OvhAccount $account): bool
    {
        $api = $account->api();

        foreach (['creditCard', 'bankAccount', 'paypal', 'deferredPaymentAccount'] as $type) {
            foreach ($api->get('/me/paymentMean/' . $type) ?? [] as $id) {
                $mean = $api->get('/me/paymentMean/' . $type . '/' . $id);

                if (($mean['defaultPaymentMean'] ?? false) && ($mean['state'] ?? '') === 'valid') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Buy one failover IP and route it to the node's OVH dedicated server.
     *
     * @return string the delivered bare IPv4 address
     *
     * @throws OvhApiException on any failure (a failed purchase row is recorded)
     */
    public function purchaseFailoverIp(OvhAccount $account, Node $node): string
    {
        if (!$account->active) {
            throw new OvhApiException('No IPs available on node "' . $node->name . '" and OVH account "' . $account->name . '" is not active');
        }
        if (!$account->auto_purchase_enabled) {
            throw new OvhApiException('No IPs available on node "' . $node->name . '" and auto-purchase is disabled on OVH account "' . $account->name . '"');
        }
        if ($this->purchasesToday($account) >= max(1, $account->auto_purchase_daily_cap)) {
            throw new OvhApiException('No IPs available on node "' . $node->name . '" and the daily auto-purchase cap (' . $account->auto_purchase_daily_cap . ') of OVH account "' . $account->name . '" is reached');
        }
        if (!$this->hasDefaultPaymentMean($account)) {
            throw new OvhApiException('No IPs available on node "' . $node->name . '" and OVH account "' . $account->name . '" has no valid default payment mean');
        }

        $api = $account->api();

        // Record the purchase intent while holding a lock on the account row,
        // so two concurrent provisions cannot both pass the daily-cap check
        $purchase = DB::transaction(function () use ($account, $node) {
            $locked = OvhAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();

            if ($this->purchasesToday($locked) >= max(1, $locked->auto_purchase_daily_cap)) {
                throw new OvhApiException('No IPs available on node "' . $node->name . '" and the daily auto-purchase cap (' . $locked->auto_purchase_daily_cap . ') of OVH account "' . $locked->name . '" is reached');
            }

            return OvhPurchase::create([
                'ovh_account_id' => $account->id,
                'node_id' => $node->id,
                'status' => 'pending',
            ]);
        });

        try {
            $before = $this->failoverBlocks($api);

            // 1. Cart (subsidiary from the account itself, region mapping as fallback)
            $cart = $api->post('/order/cart', [
                'ovhSubsidiary' => $this->subsidiary($api, $account),
                'description' => 'paymenter-node-' . $node->id,
            ]);
            $cartId = $cart['cartId'] ?? null;
            if (!$cartId) {
                throw new OvhApiException('OVH did not return a cart id', endpoint: '/order/cart');
            }

            // 2. Attach the cart to the account (checkout requires it)
            $api->post('/order/cart/' . $cartId . '/assign');

            // 3. The configured plan must be on offer
            $offers = $api->get('/order/cart/' . $cartId . '/ip') ?? [];
            if (!collect($offers)->firstWhere('planCode', $account->auto_purchase_plan)) {
                throw new OvhApiException('OVH does not offer plan "' . $account->auto_purchase_plan . '" for this account', endpoint: '/order/cart/' . $cartId . '/ip');
            }

            // 4. Add the item (captures the currency from the quoted TOTAL price)
            $item = $api->post('/order/cart/' . $cartId . '/ip', [
                'planCode' => $account->auto_purchase_plan,
                'duration' => 'P1M',
                'pricingMode' => 'default',
                'quantity' => 1,
            ]);
            $currency = collect($item['prices'] ?? [])->firstWhere('label', 'TOTAL')['price']['currencyCode'] ?? null;

            // 5. Simulated checkout: price + contract gate (contracts need a human)
            $checkout = $api->get('/order/cart/' . $cartId . '/checkout');
            if (!empty($checkout['contracts'])) {
                throw new OvhApiException('OVH requires manual contract acceptance — auto-purchase cannot continue');
            }
            $amount = $checkout['prices']['withTax'] ?? $checkout['prices']['withoutTax'] ?? null;

            // 6. Execute the checkout, charging the default payment mean
            $order = $api->post('/order/cart/' . $cartId . '/checkout', [
                'autoPayWithPreferredPaymentMethod' => true,
                'waiveRetractationPeriod' => true,
            ]);
            $orderId = $order['orderId'] ?? null;
            if (!$orderId) {
                throw new OvhApiException('OVH checkout did not return an order id', endpoint: '/order/cart/' . $cartId . '/checkout');
            }
            $purchase->update([
                'order_id' => (int) $orderId,
                'amount' => $amount,
                'currency' => $currency,
            ]);

            // 7. Wait for delivery, find the new block, route it to the server
            $this->waitForDelivery($api, (int) $orderId);

            $block = $this->findNewBlock($api, $before);
            $ip = str_ends_with($block, '/32') ? substr($block, 0, -3) : $block;
            $purchase->update(['ip' => $ip]);

            $move = $api->post('/ip/' . rawurlencode($block) . '/move', ['to' => $node->ovh_service_name]);
            if (isset($move['taskId'])) {
                $api->waitForIpTask($block, (int) $move['taskId']);
            }

            $purchase->update(['status' => 'delivered']);
            $account->update(['last_purchase_at' => now()]);

            $this->notifyAdmin(true, 'OVH failover IP purchased', 'OVH account "' . $account->name . '" auto-purchased failover IP ' . $ip . ' for node "' . $node->name . '" (order ' . $orderId . ', ' . ($amount ?? '?') . ' ' . ($currency ?? '?') . ').');

            return $ip;
        } catch (Exception $e) {
            $purchase->update(['status' => 'failed', 'error' => $e->getMessage()]);

            $this->notifyAdmin(false, 'OVH failover IP purchase failed', 'Auto-purchase on OVH account "' . $account->name . '" for node "' . $node->name . '" failed'
                . ($purchase->order_id ? ' after order ' . $purchase->order_id . ' was placed (manual reconciliation may be required)' : '')
                . ': ' . $e->getMessage());

            throw $e;
        }
    }

    /**
     * Poll the order status until delivered. notPaid means the auto-charge of
     * the default payment mean failed — there is no point waiting for a human.
     *
     * @throws OvhApiException
     */
    private function waitForDelivery(OvhApiClient $api, int $orderId): void
    {
        $deadline = microtime(true) + self::DELIVERY_TIMEOUT;

        while (microtime(true) < $deadline) {
            $status = $api->get('/me/order/' . $orderId . '/status');
            $status = is_string($status) ? $status : '';

            if ($status === 'delivered') {
                return;
            }

            if (in_array($status, ['notPaid', 'cancelled', 'cancelling'], true)) {
                throw new OvhApiException('OVH order ' . $orderId . ' reached status "' . $status . '" — payment via the default payment mean failed or the order was cancelled');
            }

            sleep(self::DELIVERY_INTERVAL);
        }

        throw new OvhApiException('OVH order ' . $orderId . ' was not delivered within ' . self::DELIVERY_TIMEOUT . 's');
    }

    /**
     * The failover block that appeared since $before was snapshotted.
     *
     * @param  array<int, string>  $before
     *
     * @throws OvhApiException
     */
    private function findNewBlock(OvhApiClient $api, array $before): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $new = array_values(array_diff($this->failoverBlocks($api), $before));

            if ($new !== []) {
                return $new[0];
            }

            sleep(10);
        }

        throw new OvhApiException('OVH order was delivered but no new failover IP appeared in the account');
    }

    /**
     * All failover IP blocks currently on the account ("1.2.3.4/32", …).
     *
     * @return array<int, string>
     */
    private function failoverBlocks(OvhApiClient $api): array
    {
        return array_values($api->get('/ip', ['type' => 'failover']) ?? []);
    }

    /**
     * The account's own order subsidiary (region mapping as fallback).
     */
    private function subsidiary(OvhApiClient $api, OvhAccount $account): string
    {
        try {
            $me = $api->me();
            if (!empty($me['ovhSubsidiary'])) {
                return (string) $me['ovhSubsidiary'];
            }
        } catch (OvhApiException) {
            // fall through to the region mapping
        }

        return $account->defaultSubsidiary();
    }

    /**
     * Admin notification for purchase outcomes. Core has no extension-facing
     * notification-template mechanism, so this uses the system email address
     * (NotificationHelper::sendSystemEmailNotification) plus the log; mail
     * failures are reported, never thrown into the purchase flow.
     */
    private function notifyAdmin(bool $success, string $subject, string $body): void
    {
        Log::{$success ? 'info' : 'error'}('[VirtPanel] ' . $subject . ' ' . $body);

        try {
            NotificationHelper::sendSystemEmailNotification('[VirtPanel] ' . $subject, $body);
        } catch (Exception $e) {
            report($e);
        }
    }
}
