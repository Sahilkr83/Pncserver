<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;

/**
 * Support analytics, computed in PHP over a bounded window so it behaves the
 * same on MySQL, MariaDB and PostgreSQL. Capped at 5000 tickets per query.
 */
final class Analytics
{
    private const CAP = 5000;

    private static function minutes(?Carbon $from, ?Carbon $to): ?float
    {
        return ($from && $to && $to->gte($from)) ? $from->diffInSeconds($to) / 60 : null;
    }

    private static function avg(iterable $values): ?float
    {
        $values = collect($values)->filter(fn ($v) => $v !== null)->values();

        return $values->isEmpty() ? null : round($values->avg(), 1);
    }

    public static function compute(Carbon $from, Carbon $to, ?int $departmentId = null, ?array $allowedDepartments = null): array
    {
        $base = TicketMeta::query()->with(['ticket:id,created_at,assigned_to,subject', 'status', 'department', 'rating'])
            ->whereHas('ticket', fn ($q) => $q->whereBetween('created_at', [$from, $to]))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($allowedDepartments !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('department_id', $allowedDepartments)->orWhereNull('department_id')))
            ->limit(self::CAP);

        $rows = $base->get();

        $firstResponse = $rows->map(fn ($m) => self::minutes($m->ticket->created_at, $m->first_response_at));
        $resolution = $rows->map(fn ($m) => self::minutes($m->ticket->created_at, $m->resolved_at ?? $m->closed_at));
        $resolved = $rows->filter(fn ($m) => in_array($m->status?->behavior, ['resolved', 'closed'], true));

        $slaFirst = $rows->filter(fn ($m) => $m->sla_first_due_at && $m->first_response_at);
        $slaRes = $rows->filter(fn ($m) => $m->sla_resolution_due_at && ($m->resolved_at ?? $m->closed_at));
        $slaTotal = $slaFirst->count() + $slaRes->count();
        $slaOk = $slaFirst->filter(fn ($m) => $m->first_response_at->lte($m->sla_first_due_at))->count()
            + $slaRes->filter(fn ($m) => ($m->resolved_at ?? $m->closed_at)->lte($m->sla_resolution_due_at))->count();

        $ratings = $rows->pluck('rating')->filter();

        $staff = $rows->filter(fn ($m) => $m->ticket->assigned_to)->groupBy(fn ($m) => $m->ticket->assigned_to)
            ->map(function ($group, $userId) {
                $user = DB::table('users')->where('id', $userId)->first(['first_name', 'last_name']);

                return [
                    'name' => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: "User #{$userId}",
                    'tickets' => $group->count(),
                    'resolved' => $group->filter(fn ($m) => in_array($m->status?->behavior, ['resolved', 'closed'], true))->count(),
                    'first_response' => self::avg($group->map(fn ($m) => self::minutes($m->ticket->created_at, $m->first_response_at))),
                    'rating' => self::avg($group->pluck('rating')->filter()->pluck('rating')),
                ];
            })->sortByDesc('tickets')->values();

        $departments = $rows->groupBy(fn ($m) => $m->department?->name ?? 'No department')
            ->map(fn ($group, $name) => [
                'name' => $name,
                'tickets' => $group->count(),
                'resolved' => $group->filter(fn ($m) => in_array($m->status?->behavior, ['resolved', 'closed'], true))->count(),
                'first_response' => self::avg($group->map(fn ($m) => self::minutes($m->ticket->created_at, $m->first_response_at))),
                'resolution' => self::avg($group->map(fn ($m) => self::minutes($m->ticket->created_at, $m->resolved_at ?? $m->closed_at))),
            ])->sortByDesc('tickets')->values();

        // Per-day created / resolved for the chart (max 62 days shown).
        $days = [];
        $cursor = $from->copy()->startOfDay();
        while ($cursor->lte($to) && count($days) < 62) {
            $days[$cursor->toDateString()] = ['created' => 0, 'resolved' => 0];
            $cursor->addDay();
        }
        foreach ($rows as $m) {
            $d = $m->ticket->created_at->toDateString();
            if (isset($days[$d])) {
                $days[$d]['created']++;
            }
            $r = ($m->resolved_at ?? $m->closed_at)?->toDateString();
            if ($r && isset($days[$r])) {
                $days[$r]['resolved']++;
            }
        }

        $backlog = TicketMeta::query()
            ->whereHas('status', fn ($q) => $q->whereNotIn('behavior', ['resolved', 'closed']))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($allowedDepartments !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('department_id', $allowedDepartments)->orWhereNull('department_id')))
            ->count();

        return [
            'created' => $rows->count(),
            'resolved' => $resolved->count(),
            'first_response' => self::avg($firstResponse),
            'resolution' => self::avg($resolution),
            'csat' => self::avg($ratings->pluck('rating')),
            'csat_count' => $ratings->count(),
            'sla' => $slaTotal ? round($slaOk / $slaTotal * 100) : null,
            'backlog' => $backlog,
            'staff' => $staff,
            'departments' => $departments,
            'days' => $days,
            'truncated' => $rows->count() >= self::CAP,
        ];
    }

    public static function human(?float $minutes): string
    {
        if ($minutes === null) {
            return '—';
        }
        if ($minutes < 60) {
            return round($minutes) . ' min';
        }
        if ($minutes < 60 * 48) {
            return round($minutes / 60, 1) . ' h';
        }

        return round($minutes / 1440, 1) . ' d';
    }
}
