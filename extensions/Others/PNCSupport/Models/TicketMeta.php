<?php

namespace Paymenter\Extensions\Others\PNCSupport\Models;

use App\Models\Ticket;
use Illuminate\Database\Eloquent\Model;

/**
 * PNC data attached to a native ticket (one row per ticket).
 */
class TicketMeta extends Model
{
    protected $table = 'pncsupport_tickets';

    protected $fillable = [
        'ticket_id', 'department_id', 'status_id', 'priority_id', 'is_locked', 'imported',
        'first_response_at', 'last_customer_reply_at', 'last_staff_reply_at',
        'last_reply_user_id', 'resolved_at', 'closed_at',
    ];

    protected $casts = [
        'is_locked' => 'boolean',
        'imported' => 'boolean',
        'first_response_at' => 'datetime',
        'last_customer_reply_at' => 'datetime',
        'last_staff_reply_at' => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at' => 'datetime',
        'sla_first_due_at' => 'datetime',
        'sla_resolution_due_at' => 'datetime',
        'hold_started_at' => 'datetime',
        'overdue_notified_at' => 'datetime',
        'escalated_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
    ];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function status()
    {
        return $this->belongsTo(Status::class);
    }

    public function priority()
    {
        return $this->belongsTo(Priority::class);
    }

    public function tags()
    {
        // Pivot rows are keyed by the native ticket id, not by this row's id.
        return $this->belongsToMany(Tag::class, 'pncsupport_ticket_tag', 'ticket_id', 'tag_id', 'ticket_id', 'id');
    }

    public function notes()
    {
        return $this->hasMany(Note::class, 'ticket_id', 'ticket_id');
    }

    public function rating()
    {
        return $this->hasOne(Rating::class, 'ticket_id', 'ticket_id');
    }

    /** First-response or resolution deadline passed (on-hold and finished tickets are never overdue). */
    public function isOverdue(): bool
    {
        $behavior = $this->status?->behavior;
        if (in_array($behavior, ['resolved', 'closed', 'on_hold'], true)) {
            return false;
        }

        return ($this->sla_first_due_at && !$this->first_response_at && $this->sla_first_due_at->isPast())
            || ($this->sla_resolution_due_at && $this->sla_resolution_due_at->isPast());
    }

    public function lastReplyUser()
    {
        return $this->belongsTo(\App\Models\User::class, 'last_reply_user_id');
    }
}
