<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use App\Models\Ticket;
use Paymenter\Extensions\Others\PNCSupport\Models\SlaPolicy;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;

final class Sla
{
    /**
     * Most specific active policy wins: priority+department, then priority, then department, then catch-all.
     */
    public static function policyFor(TicketMeta $meta): ?SlaPolicy
    {
        $best = null;
        $bestScore = -1;

        foreach (SlaPolicy::where('is_active', true)->get() as $policy) {
            if ($policy->priority_id && (int) $policy->priority_id !== (int) $meta->priority_id) {
                continue;
            }
            if ($policy->department_id && (int) $policy->department_id !== (int) $meta->department_id) {
                continue;
            }

            $score = ($policy->priority_id ? 2 : 0) + ($policy->department_id ? 1 : 0);
            if ($score > $bestScore) {
                $best = $policy;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * (Re)computes the deadlines from the ticket's creation time.
     * Call again after a priority or department change.
     */
    public static function apply(TicketMeta $meta, Ticket $ticket): void
    {
        $policy = self::policyFor($meta);
        $created = $ticket->created_at ?? now();

        $meta->sla_first_due_at = $policy?->first_response_minutes ? $created->copy()->addMinutes($policy->first_response_minutes) : null;
        $meta->sla_resolution_due_at = $policy?->resolution_minutes ? $created->copy()->addMinutes($policy->resolution_minutes) : null;

        // A different deadline means a different overdue situation.
        $meta->overdue_notified_at = null;
        $meta->escalated_at = null;
        $meta->save();
    }

    public static function describe(?TicketMeta $meta): array
    {
        if (!$meta) {
            return [];
        }

        return [
            'first' => $meta->sla_first_due_at,
            'resolution' => $meta->sla_resolution_due_at,
            'overdue' => $meta->isOverdue(),
        ];
    }
}
