<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PNCSupport\Models\Department;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;

final class Assignment
{
    /**
     * Manual or automatic assignment. $userId null = unassign.
     */
    public static function assign(Ticket $ticket, ?int $userId, ?int $byUserId = null, bool $notify = true): void
    {
        if ($userId !== null && !User::whereKey($userId)->whereNotNull('role_id')->exists()) {
            return;
        }

        if ((int) $ticket->assigned_to === (int) $userId) {
            return;
        }

        $ticket->update(['assigned_to' => $userId]);

        AuditLog::record($userId ? 'ticket.assigned' : 'ticket.unassigned', 'ticket', $ticket->id, ['to' => $userId, 'by' => $byUserId]);

        if ($userId && $notify && $userId !== $byUserId) {
            $meta = TicketMeta::where('ticket_id', $ticket->id)->first();
            Notifier::staff(
                [User::find($userId)],
                "Ticket #{$ticket->id} assigned to you",
                "Ticket #{$ticket->id}: {$ticket->subject}",
                "assigned|{$ticket->id}|{$userId}",
                $meta
            );
        }
    }

    /**
     * Picks an agent from the ticket's department according to the department's rule.
     */
    public static function auto(Ticket $ticket, TicketMeta $meta): ?int
    {
        if (!Settings::bool('auto_assign_enabled', true) || $ticket->assigned_to || !$meta->department_id) {
            return null;
        }

        $department = Department::find($meta->department_id);
        if (!$department || $department->auto_assign === 'none' || !$department->is_active) {
            return null;
        }

        $staff = $department->staff()->whereNotNull('role_id')->orderBy('users.id')->pluck('users.id')->all();
        if ($staff === []) {
            return null;
        }

        if ($department->auto_assign === 'least_busy') {
            $load = DB::table('tickets')->whereIn('assigned_to', $staff)->where('status', '!=', 'closed')
                ->selectRaw('assigned_to, count(*) as c')->groupBy('assigned_to')->pluck('c', 'assigned_to');
            usort($staff, fn ($a, $b) => [$load[$a] ?? 0, $a] <=> [$load[$b] ?? 0, $b]);
            $pick = $staff[0];
        } else {
            // round_robin: the next staff id after the one used last
            $next = collect($staff)->first(fn ($id) => $id > (int) $department->last_assigned_user_id);
            $pick = $next ?? $staff[0];
        }

        $department->forceFill(['last_assigned_user_id' => $pick])->save();
        self::assign($ticket, (int) $pick, null, true);

        return (int) $pick;
    }
}
