<?php

namespace Paymenter\Extensions\Servers\ProxTree\Listeners;

use App\Classes\Cart;
use App\Events\CartItem\Creating as CartItemCreating;
use App\Events\Order\Creating as OrderCreating;
use App\Exceptions\DisplayException;
use App\Models\Product;
use Paymenter\Extensions\Servers\ProxTree\Services\ProxTreeProvisioner;
use Paymenter\Extensions\Servers\ProxTree\Services\SafeLog;
use Throwable;

class BlockWhenUnavailable
{
    /**
     * Server-side stock gate against the ProxTree control plane.
     *
     * @throws DisplayException surfaces as an error toast and blocks add-to-cart / rolls back checkout
     */
    public function handle(object $event): void
    {
        try {
            if ($event instanceof CartItemCreating) {
                $this->gateCartItem($event->cartItem->product);
            } elseif ($event instanceof OrderCreating) {
                $this->gateOrder();
            }
        } catch (DisplayException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Add-to-cart gate: fail OPEN on control-plane network errors (the
     * checkout gate is the authoritative one).
     *
     * @throws DisplayException when the plan is out of stock
     */
    private function gateCartItem(?Product $product): void
    {
        if (!$this->isProxTreeProduct($product)) {
            return;
        }

        $this->guardMaintenance($product);

        try {
            $availability = ProxTreeProvisioner::availabilityFor($product);
        } catch (Throwable $e) {
            SafeLog::warning('ProxTree: availability check failed at add-to-cart, failing open: ' . $e->getMessage());

            return;
        }

        if (!($availability['available'] ?? false)) {
            throw new DisplayException($this->outOfStockMessage($product, $availability));
        }
    }

    /**
     * Checkout gate (inside the order DB transaction): fail CLOSED — when the
     * control plane is unreachable the purchase must not complete.
     *
     * @throws DisplayException when the plan is out of stock or the control plane is down
     */
    private function gateOrder(): void
    {
        $products = Cart::items()
            ->pluck('product')
            ->filter()
            ->unique('id');

        foreach ($products as $product) {
            if (!$this->isProxTreeProduct($product)) {
                continue;
            }

            $this->guardMaintenance($product);

            try {
                $availability = ProxTreeProvisioner::availabilityFor($product);
            } catch (Throwable $e) {
                throw new DisplayException('Proxy service temporarily unavailable, try again shortly.');
            }

            if (!($availability['available'] ?? false)) {
                throw new DisplayException($this->outOfStockMessage($product, $availability));
            }
        }
    }

    /**
     * Server-wide maintenance flag (server setting `maintenance_mode`).
     *
     * @throws DisplayException
     */
    private function guardMaintenance(Product $product): void
    {
        $settings = \Paymenter\Extensions\Servers\ProxTree\Services\Notifier::settingsFor($product->server);
        $flag = $settings['maintenance_mode'] ?? false;

        if ($flag === true || $flag === 1 || in_array(strtolower((string) $flag), ['1', 'true', 'on', 'yes'], true)) {
            throw new DisplayException('This proxy service is in maintenance and is not accepting new orders right now.');
        }
    }

    private function isProxTreeProduct(?Product $product): bool
    {
        return $product && $product->server?->extension === 'ProxTree';
    }

    private function outOfStockMessage(Product $product, array $availability = []): string
    {
        $plan = ProxTreeProvisioner::planConfig($product);
        $location = $plan['location'] ?? null;

        $message = 'This proxy plan is currently out of stock' . ($location ? ' in ' . $location : '')
            . (($plan['ip_pool'] ?? null) ? ' (IP pool ' . $plan['ip_pool'] . ')' : '') . '.';

        // Explain the usual hidden cause: capacity exists on paper but the
        // server does not actually own those addresses.
        $unreported = $availability['detail']['unreported_ips'] ?? [];
        $unreachable = $availability['detail']['unreachable_ips'] ?? [];
        $mode = $plan['ip_mode'] ?? 'any';
        if (!empty($unreported)) {
            $message .= ' (' . count($unreported) . ' registered IP(s) are not present on the server and cannot be sold.)';
        } elseif (!empty($unreachable)) {
            $message .= ' (' . count($unreachable) . ' IP(s) are not reachable from the server and cannot be sold.)';
        } elseif ($mode === 'dedicated') {
            $message .= ' No dedicated (exclusive) IP is free right now.';
        } elseif ($mode === 'oversell') {
            $message .= ' No shared-IP capacity is free right now.';
        }

        return $message;
    }
}
