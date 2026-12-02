<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Enums;

enum RequestStatus: string
{
    case Pending = 'pending';
    case InfoRequested = 'info_requested';
    case AwaitingPayment = 'awaiting_payment';
    case Approved = 'approved';   // approved (free) or approved + paid, waiting for provisioning
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InfoRequested => 'More info needed',
            self::AwaitingPayment => 'Awaiting Payment',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::InfoRequested, self::AwaitingPayment, self::Approved], true);
    }
}
