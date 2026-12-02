<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\PNCSupport\Models\Department;
use Paymenter\Extensions\Others\PNCSupport\Models\Priority;
use Paymenter\Extensions\Others\PNCSupport\Models\Status;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;
use Throwable;

/**
 * Keeps pncsupport_tickets in step with native tickets, whoever changes them
 * (this extension, the native client area, the native admin panel, the API).
 * Never throws into native code paths.
 */
final class TicketSync
{
    /** True while this extension itself changes the native status (prevents echo). */
    private static bool $muted = false;

    /** native tickets.status for each PNC status behavior */
    private const NATIVE_FOR_BEHAVIOR = [
        'open' => 'open',
        'waiting_staff' => 'open',
        'on_hold' => 'open',
        'waiting_customer' => 'replied',
        'resolved' => 'closed',
        'closed' => 'closed',
    ];

    public static function safe(callable $callback): void
    {
        if (!Schema::ready()) {
            return;
        }

        try {
            $callback();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function nativeFor(string $behavior): string
    {
        return self::NATIVE_FOR_BEHAVIOR[$behavior] ?? 'open';
    }

    private static function statusByKey(string $key): ?Status
    {
        return Status::where('key', $key)->first();
    }

    /**
     * Returns the PNC row for a native ticket, creating it when missing.
     *
     * @param  bool  $fresh  true only for a ticket that was just created: then SLA deadlines,
     *                       auto-assignment and "new ticket" notifications run as well.
     */
    public static function ensureMeta(Ticket $ticket, bool $fresh = false): TicketMeta
    {
        $existing = TicketMeta::where('ticket_id', $ticket->id)->first();
        if ($existing) {
            return $existing;
        }

        $department = trim((string) $ticket->department);
        $departmentId = $department !== ''
            ? Department::where('slug', Str::slug($department))->orWhere('name', $department)->value('id')
            : null;

        $statusKey = match ($ticket->status) {
            'closed' => 'closed',
            'replied' => 'waiting_customer',
            default => 'open',
        };

        $priorityKey = match ($ticket->priority) {
            'low', 'medium', 'high', 'urgent' => $ticket->priority,
            default => 'medium',
        };

        $statusId = self::statusByKey($statusKey)?->id;

        $meta = TicketMeta::create([
            'ticket_id' => $ticket->id,
            'department_id' => $departmentId,
            'status_id' => $statusId,
            'priority_id' => Priority::where('key', $priorityKey)->value('id'),
            'closed_at' => $statusKey === 'closed' ? now() : null,
        ]);

        if ($statusId) {
            DB::table('pncsupport_status_history')->insert([
                'ticket_id' => $ticket->id,
                'from_status_id' => null,
                'to_status_id' => $statusId,
                'user_id' => null,
                'note' => 'Ticket created',
                'created_at' => now(),
            ]);
        }

        self::recompute($meta, $ticket);

        if ($fresh) {
            self::onFreshTicket($ticket, $meta);
        }

        return $meta;
    }

    private static function onFreshTicket(Ticket $ticket, TicketMeta $meta): void
    {
        Sla::apply($meta, $ticket);
        Assignment::auto($ticket->refresh(), $meta);

        $ticket->refresh();
        $recipients = $ticket->assigned_to
            ? [User::find($ticket->assigned_to)]
            : Access::staff($meta->department_id);

        $urgent = $meta->priority_id && Priority::whereKey($meta->priority_id)->value('key') === 'urgent';

        Notifier::staff(
            $recipients,
            ($urgent ? 'URGENT ticket' : 'New ticket') . " #{$ticket->id}",
            "{$ticket->subject}\nCustomer: " . ($ticket->user?->name ?? '—'),
            "new|{$ticket->id}",
            $meta,
            discord: $urgent || Settings::bool('discord_notify_all', false)
        );

        if (Settings::bool('notify_customer_created', false)) {
            Notifier::customer(
                $ticket->user,
                "We received your ticket #{$ticket->id}",
                "Hello,\n\nWe received your ticket \"{$ticket->subject}\" and our team will reply as soon as possible.\n\n" . route('pncsupport.show', $ticket),
                "created|{$ticket->id}"
            );
        }
    }

    /**
     * Rebuilds reply timestamps from the native messages.
     */
    public static function recompute(TicketMeta $meta, Ticket $ticket): void
    {
        $first = $lastCustomer = $lastStaff = $lastUser = null;

        foreach (DB::table('ticket_messages')->where('ticket_id', $ticket->id)->orderBy('id')->get(['user_id', 'created_at']) as $message) {
            $lastUser = $message->user_id;
            if ((int) $message->user_id === (int) $ticket->user_id) {
                $lastCustomer = $message->created_at;
            } else {
                $first ??= $message->created_at;
                $lastStaff = $message->created_at;
            }
        }

        $meta->forceFill([
            'first_response_at' => $first,
            'last_customer_reply_at' => $lastCustomer,
            'last_staff_reply_at' => $lastStaff,
            'last_reply_user_id' => $lastUser,
        ])->save();
    }

    public static function onMessageCreated(TicketMessage $message): void
    {
        $ticket = $message->ticket;
        if (!$ticket) {
            return;
        }

        $meta = self::ensureMeta($ticket);
        $fromCustomer = (int) $message->user_id === (int) $ticket->user_id;
        $at = $message->created_at ?? now();

        $meta->last_reply_user_id = $message->user_id;
        if ($fromCustomer) {
            $meta->last_customer_reply_at = $at;
            $meta->reminder_sent_at = null;
        } else {
            $meta->last_staff_reply_at = $at;
            $meta->first_response_at ??= $at;
        }
        $meta->save();

        if ($fromCustomer && $ticket->created_at && $message->created_at && $message->created_at->gt($ticket->created_at->copy()->addSeconds(5))) {
            // A reply (not the opening message): tell the assigned agent, or the department.
            $recipients = $ticket->assigned_to ? [User::find($ticket->assigned_to)] : Access::staff($meta->department_id);
            Notifier::staff(
                $recipients,
                "New customer reply on #{$ticket->id}",
                "{$ticket->subject}\n\n" . Str::limit(strip_tags((string) $message->message), 300),
                "reply|{$message->id}",
                $meta
            );
        }

        // A customer reply needs staff; a staff reply waits for the customer.
        // On-hold tickets keep their status.
        $current = $meta->status?->behavior;
        if ($current === 'on_hold') {
            return;
        }

        $target = $fromCustomer ? 'waiting_staff' : 'waiting_customer';
        if ($current !== $target) {
            self::setStatus($ticket, $target, $message->user_id, $fromCustomer ? 'Customer replied' : 'Staff replied', syncNative: false);
        }
    }

    /**
     * Native status was changed elsewhere (native admin, API): follow it.
     */
    public static function onTicketUpdated(Ticket $ticket): void
    {
        if (self::$muted || !$ticket->wasChanged('status')) {
            return;
        }

        $meta = self::ensureMeta($ticket);
        $behavior = $meta->status?->behavior ?? 'open';

        if (self::nativeFor($behavior) === $ticket->status) {
            return;
        }

        $key = match ($ticket->status) {
            'closed' => 'closed',
            'replied' => 'waiting_customer',
            default => 'open',
        };

        self::setStatus($ticket, $key, auth()->id(), 'Status changed in native ticket system', syncNative: false);
    }

    /**
     * Single place that changes a ticket's PNC status. Logs history, stamps
     * resolved/closed times, pauses/resumes SLA clocks for on-hold, and
     * (optionally) keeps the native status in step.
     *
     * @param  bool  $notify  e-mail the customer about the change (only for staff-initiated changes)
     */
    public static function setStatus(Ticket $ticket, string $statusKey, ?int $userId = null, ?string $note = null, bool $syncNative = true, bool $notify = false): bool
    {
        $status = self::statusByKey($statusKey);
        if (!$status) {
            return false;
        }

        $meta = self::ensureMeta($ticket);
        $from = $meta->status_id;
        $fromBehavior = $meta->status?->behavior;

        if ($from === $status->id) {
            return true;
        }

        $wasMuted = self::$muted;
        self::$muted = true;

        try {
            DB::transaction(function () use ($ticket, $meta, $status, $from, $fromBehavior, $userId, $note, $syncNative) {
                if ($syncNative) {
                    $native = self::nativeFor($status->behavior);
                    if ($ticket->status !== $native) {
                        $ticket->update(['status' => $native]);
                    }
                }

                // SLA clock: stop while on hold, shift the deadlines by the time spent on hold.
                if ($status->behavior === 'on_hold' && $fromBehavior !== 'on_hold') {
                    $meta->hold_started_at = now();
                } elseif ($fromBehavior === 'on_hold' && $status->behavior !== 'on_hold' && $meta->hold_started_at) {
                    $seconds = $meta->hold_started_at->diffInSeconds(now());
                    $meta->sla_first_due_at = $meta->sla_first_due_at?->copy()->addSeconds($seconds);
                    $meta->sla_resolution_due_at = $meta->sla_resolution_due_at?->copy()->addSeconds($seconds);
                    $meta->hold_started_at = null;
                }

                $meta->status_id = $status->id;
                $meta->resolved_at = $status->behavior === 'resolved' ? now() : ($status->behavior === 'closed' ? $meta->resolved_at : null);
                $meta->closed_at = $status->behavior === 'closed' ? now() : null;
                $meta->save();

                DB::table('pncsupport_status_history')->insert([
                    'ticket_id' => $ticket->id,
                    'from_status_id' => $from,
                    'to_status_id' => $status->id,
                    'user_id' => $userId,
                    'note' => $note ? Str::limit($note, 250, '') : null,
                    'created_at' => now(),
                ]);
            });
        } finally {
            self::$muted = $wasMuted;
        }

        if ($notify && Settings::bool('notify_customer_status', true)) {
            self::notifyCustomerOfStatus($ticket, $status, $fromBehavior);
        }

        return true;
    }

    private static function notifyCustomerOfStatus(Ticket $ticket, Status $status, ?string $fromBehavior): void
    {
        $url = route('pncsupport.show', $ticket);

        if ($status->behavior === 'resolved') {
            $subject = "Ticket #{$ticket->id} resolved";
            $body = "Hello,\n\nYour ticket \"{$ticket->subject}\" was marked as resolved. If you still need help, just reply and we will reopen it. You can also rate our support there.\n\n{$url}";
        } elseif (in_array($fromBehavior, ['resolved', 'closed'], true) && in_array($status->behavior, ['open', 'waiting_staff', 'waiting_customer'], true)) {
            $subject = "Ticket #{$ticket->id} reopened";
            $body = "Hello,\n\nYour ticket \"{$ticket->subject}\" was reopened.\n\n{$url}";
        } else {
            $subject = "Ticket #{$ticket->id} status: {$status->name}";
            $body = "Hello,\n\nThe status of your ticket \"{$ticket->subject}\" is now \"{$status->name}\".\n\n{$url}";
        }

        Notifier::customer($ticket->user, $subject, $body, "status|{$ticket->id}|{$status->id}|" . now()->format('YmdHi'));
    }

    public static function markRead(int $ticketId, int $userId): void
    {
        DB::table('pncsupport_reads')->upsert(
            [['ticket_id' => $ticketId, 'user_id' => $userId, 'read_at' => now()]],
            ['ticket_id', 'user_id'],
            ['read_at']
        );
    }
}
