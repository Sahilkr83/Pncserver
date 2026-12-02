<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\PNCSupport\Models\Department;
use Paymenter\Extensions\Others\PNCSupport\Models\Priority;
use Paymenter\Extensions\Others\PNCSupport\Models\Status;
use Throwable;

/**
 * Copies PNC metadata for existing native tickets. READ-ONLY on `tickets`,
 * `ticket_messages` and attachments: it only inserts into pncsupport_* tables.
 * Idempotent: tickets that already have a pncsupport_tickets row are skipped.
 */
final class NativeImporter
{
    private const STATUS_MAP = [
        'open' => 'open',
        'replied' => 'waiting_customer',
        'closed' => 'closed',
    ];

    private const PRIORITY_MAP = [
        'low' => 'low',
        'medium' => 'medium',
        'normal' => 'medium',
        'high' => 'high',
        'urgent' => 'urgent',
    ];

    /**
     * @return array{imported:int, failed:int}
     */
    public static function run(): array
    {
        $imported = 0;
        $failed = 0;

        $statusIds = Status::pluck('id', 'key')->all();
        $priorityIds = Priority::pluck('id', 'key')->all();
        $departments = [];

        DB::table('tickets')
            ->leftJoin('pncsupport_tickets as p', 'p.ticket_id', '=', 'tickets.id')
            ->whereNull('p.id')
            ->select('tickets.*')
            ->chunkById(200, function ($tickets) use (&$imported, &$failed, $statusIds, $priorityIds, &$departments) {
                foreach ($tickets as $ticket) {
                    try {
                        DB::transaction(function () use ($ticket, $statusIds, $priorityIds, &$departments) {
                            self::importOne($ticket, $statusIds, $priorityIds, $departments);
                        });
                        $imported++;
                    } catch (Throwable $e) {
                        $failed++;
                        report($e);
                    }
                }
            }, 'tickets.id', 'id');

        AuditLog::record('import.native_tickets', 'tickets', null, compact('imported', 'failed'));

        return compact('imported', 'failed');
    }

    private static function importOne(object $ticket, array $statusIds, array $priorityIds, array &$departments): void
    {
        $departmentId = null;
        $deptName = trim((string) $ticket->department);
        if ($deptName !== '') {
            $slug = Str::slug($deptName) ?: 'dept-' . substr(md5($deptName), 0, 8);
            $departments[$slug] ??= Department::firstOrCreate(
                ['slug' => $slug],
                ['name' => $deptName, 'is_active' => true],
            )->id;
            $departmentId = $departments[$slug];
        }

        $statusKey = self::STATUS_MAP[$ticket->status] ?? 'open';
        $priorityKey = self::PRIORITY_MAP[$ticket->priority] ?? 'medium';
        $statusId = $statusIds[$statusKey] ?? null;

        $firstResponse = null;
        $lastCustomer = null;
        $lastStaff = null;
        $lastReplyUser = null;

        $messages = DB::table('ticket_messages')
            ->where('ticket_id', $ticket->id)
            ->orderBy('id')
            ->get(['user_id', 'created_at']);

        foreach ($messages as $message) {
            $lastReplyUser = $message->user_id;
            if ((int) $message->user_id === (int) $ticket->user_id) {
                $lastCustomer = $message->created_at;
            } else {
                $firstResponse ??= $message->created_at;
                $lastStaff = $message->created_at;
            }
        }

        DB::table('pncsupport_tickets')->insert([
            'ticket_id' => $ticket->id,
            'department_id' => $departmentId,
            'status_id' => $statusId,
            'priority_id' => $priorityIds[$priorityKey] ?? null,
            'is_locked' => false,
            'imported' => true,
            'first_response_at' => $firstResponse,
            'last_customer_reply_at' => $lastCustomer,
            'last_staff_reply_at' => $lastStaff,
            'last_reply_user_id' => $lastReplyUser,
            'closed_at' => $statusKey === 'closed' ? $ticket->updated_at : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($statusId) {
            DB::table('pncsupport_status_history')->insert([
                'ticket_id' => $ticket->id,
                'from_status_id' => null,
                'to_status_id' => $statusId,
                'user_id' => null,
                'note' => 'Imported from native ticket system',
                'created_at' => now(),
            ]);
        }
    }
}
