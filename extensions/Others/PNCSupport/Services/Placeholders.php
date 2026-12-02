<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use App\Models\Ticket;
use App\Models\User;

final class Placeholders
{
    public const HELP = '{customer_name}  {ticket_id}  {service_name}  {staff_name}';

    public static function render(string $text, Ticket $ticket, ?User $staff): string
    {
        $service = $ticket->service?->loadMissing('product');

        return strtr($text, [
            '{customer_name}' => (string) ($ticket->user?->first_name ?: $ticket->user?->name ?: 'there'),
            '{ticket_id}' => (string) $ticket->id,
            '{service_name}' => (string) ($service ? ($service->product?->name ?? 'your service') . ' #' . $service->id : 'your service'),
            '{staff_name}' => (string) ($staff?->first_name ?: $staff?->name ?: 'Support'),
        ]);
    }
}
