<?php

namespace Paymenter\Extensions\Others\PNCSupport\Jobs;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Paymenter\Extensions\Others\PNCSupport\Models\Priority;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;
use Paymenter\Extensions\Others\PNCSupport\Services\Access;
use Paymenter\Extensions\Others\PNCSupport\Services\Assignment;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;
use Paymenter\Extensions\Others\PNCSupport\Services\Notifier;
use Paymenter\Extensions\Others\PNCSupport\Services\Schema;
use Paymenter\Extensions\Others\PNCSupport\Services\Settings;
use Paymenter\Extensions\Others\PNCSupport\Services\Sla;
use Paymenter\Extensions\Others\PNCSupport\Services\TicketSync;
use Throwable;

/**
 * Every 5 minutes (Paymenter scheduler + queue worker). Each step is
 * independent and bounded; a failure in one never stops the others.
 *
 *  1. auto-assign tickets that still have no agent
 *  2. SLA overdue alerts
 *  3. escalation of tickets that stayed overdue
 *  4. reminders to customers who have not answered
 *  5. auto-close of inactive and long-resolved tickets
 *
 * Reminders and auto-close are OFF until an admin sets the days/hours.
 */
class ProcessSupportAutomation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 240;

    private const BATCH = 100;

    public function handle(): void
    {
        if (!Schema::ready()) {
            return;
        }

        foreach (['autoAssign', 'overdue', 'escalate', 'remind', 'autoClose'] as $step) {
            try {
                $this->{$step}();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function active()
    {
        return TicketMeta::query()->with(['status', 'priority', 'department'])
            ->whereHas('status', fn ($q) => $q->whereNotIn('behavior', ['resolved', 'closed']));
    }

    private function autoAssign(): void
    {
        if (!Settings::bool('auto_assign_enabled', true)) {
            return;
        }

        $this->active()->whereNotNull('department_id')
            ->whereHas('ticket', fn ($q) => $q->whereNull('assigned_to'))
            ->with('ticket')->limit(self::BATCH)->get()
            ->each(fn (TicketMeta $meta) => Assignment::auto($meta->ticket, $meta));
    }

    private function overdue(): void
    {
        $now = now();

        $this->active()->whereNull('overdue_notified_at')
            ->whereHas('status', fn ($q) => $q->where('behavior', '!=', 'on_hold'))
            ->where(function ($q) use ($now) {
                $q->where(fn ($q) => $q->whereNull('first_response_at')->whereNotNull('sla_first_due_at')->where('sla_first_due_at', '<', $now))
                    ->orWhere(fn ($q) => $q->whereNotNull('sla_resolution_due_at')->where('sla_resolution_due_at', '<', $now));
            })
            ->with('ticket')->limit(self::BATCH)->get()
            ->each(function (TicketMeta $meta) use ($now) {
                $ticket = $meta->ticket;
                $recipients = $ticket->assigned_to ? [User::find($ticket->assigned_to)] : Access::staff($meta->department_id);

                Notifier::staff(
                    $recipients,
                    "SLA overdue: ticket #{$ticket->id}",
                    "{$ticket->subject}\nThe SLA deadline has passed.",
                    "overdue|{$ticket->id}|" . ($meta->sla_first_due_at?->timestamp ?? 0) . '|' . ($meta->sla_resolution_due_at?->timestamp ?? 0),
                    $meta,
                    discord: true
                );

                $meta->forceFill(['overdue_notified_at' => $now])->save();
            });
    }

    private function escalate(): void
    {
        $this->active()->whereNotNull('overdue_notified_at')->whereNull('escalated_at')
            ->with('ticket')->limit(self::BATCH)->get()
            ->each(function (TicketMeta $meta) {
                $minutes = Sla::policyFor($meta)?->escalate_after_minutes;
                if (!$minutes || $meta->overdue_notified_at->copy()->addMinutes($minutes)->isFuture()) {
                    return;
                }

                $ticket = $meta->ticket;

                // One step up in priority, then tell the people who manage support.
                $next = Priority::where('weight', '>', (int) $meta->priority?->weight)->orderBy('weight')->first();
                if ($next) {
                    $meta->priority_id = $next->id;
                    $ticket->update(['priority' => $next->key]);
                }
                $meta->escalated_at = now();
                $meta->save();

                $managers = User::whereNotNull('role_id')->get()->filter(fn (User $u) => $u->hasPermission('admin.pncsupport.settings.manage'));
                Notifier::staff($managers, "Escalated: ticket #{$ticket->id}", "{$ticket->subject}\nStill overdue after {$minutes} minutes.", "escalate|{$ticket->id}", $meta, discord: true);

                AuditLog::record('ticket.escalated', 'ticket', $ticket->id, ['priority' => $next?->key]);
            });
    }

    private function remind(): void
    {
        $hours = Settings::int('reminder_hours', 0, 0, 24 * 60);
        if ($hours === 0) {
            return;
        }

        TicketMeta::query()->with('ticket')
            ->whereHas('status', fn ($q) => $q->where('behavior', 'waiting_customer'))
            ->whereNull('reminder_sent_at')
            ->whereNotNull('last_staff_reply_at')
            ->where('last_staff_reply_at', '<', now()->subHours($hours))
            ->limit(self::BATCH)->get()
            ->each(function (TicketMeta $meta) {
                $ticket = $meta->ticket;
                Notifier::customer(
                    $ticket->user,
                    "Reminder: ticket #{$ticket->id} is waiting for your reply",
                    "Hello,\n\nWe are waiting for your answer on \"{$ticket->subject}\".\n\n" . route('pncsupport.show', $ticket),
                    "remind|{$ticket->id}|" . $meta->last_staff_reply_at->timestamp
                );
                $meta->forceFill(['reminder_sent_at' => now()])->save();
            });
    }

    private function autoClose(): void
    {
        $days = Settings::int('auto_close_days', 0, 0, 365);
        $resolvedDays = Settings::int('auto_close_resolved_days', 0, 0, 365);

        if ($days > 0) {
            TicketMeta::query()->with('ticket')
                ->whereHas('status', fn ($q) => $q->where('behavior', 'waiting_customer'))
                ->whereNotNull('last_staff_reply_at')
                ->where('last_staff_reply_at', '<', now()->subDays($days))
                ->limit(self::BATCH)->get()
                ->each(fn (TicketMeta $meta) => $this->close($meta->ticket, "Closed automatically after {$days} days without a customer reply"));
        }

        if ($resolvedDays > 0) {
            TicketMeta::query()->with('ticket')
                ->whereHas('status', fn ($q) => $q->where('behavior', 'resolved'))
                ->whereNotNull('resolved_at')
                ->where('resolved_at', '<', now()->subDays($resolvedDays))
                ->limit(self::BATCH)->get()
                ->each(fn (TicketMeta $meta) => $this->close($meta->ticket, "Closed automatically {$resolvedDays} days after being resolved"));
        }
    }

    private function close(Ticket $ticket, string $note): void
    {
        TicketSync::setStatus($ticket, 'closed', null, $note, notify: true);
        AuditLog::record('ticket.auto_closed', 'ticket', $ticket->id);
    }
}
