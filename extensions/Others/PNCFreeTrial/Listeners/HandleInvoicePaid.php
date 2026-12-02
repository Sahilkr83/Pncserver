<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Listeners;

use App\Events\Invoice\Paid;
use Paymenter\Extensions\Others\PNCFreeTrial\Services\TrialService;
use Throwable;

/**
 * Reacts to Paymenter's own Invoice\Paid event. Failures are reported but never allowed to break
 * core invoice processing for other items on the same invoice.
 */
class HandleInvoicePaid
{
    public function handle(Paid $event): void
    {
        try {
            app(TrialService::class)->onInvoicePaid($event->invoice);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
