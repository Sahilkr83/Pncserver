<?php

namespace Paymenter\Extensions\Others\PNCSupport\Livewire\Customer;

use App\Attributes\DisabledIf;
use App\Livewire\Component;
use App\Models\Ticket;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Paymenter\Extensions\Others\PNCSupport\Models\Rating;
use Paymenter\Extensions\Others\PNCSupport\Models\Status;
use Paymenter\Extensions\Others\PNCSupport\Services\Attachments;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;
use Paymenter\Extensions\Others\PNCSupport\Services\Schema;
use Paymenter\Extensions\Others\PNCSupport\Services\Settings;
use Paymenter\Extensions\Others\PNCSupport\Services\TicketSync;

#[DisabledIf('tickets_disabled')]
class Show extends Component
{
    use WithFileUploads;

    #[Locked]
    public Ticket $ticket;

    public string $message = '';

    public array $uploads = [];

    public array $newUploads = [];

    /** @var list<string> */
    public array $uploadErrors = [];

    public int $stars = 0;

    public string $feedback = '';

    public function mount(Ticket $ticket): void
    {
        // Strict ownership. 404 (not 403) so ticket ids cannot be probed.
        abort_unless($ticket->user_id === Auth::id(), 404);

        $this->ticket = $ticket;

        if (Schema::ready()) {
            TicketSync::safe(function () {
                TicketSync::ensureMeta($this->ticket);
                TicketSync::markRead($this->ticket->id, Auth::id());
            });
        }
    }

    private function meta()
    {
        return TicketSync::ensureMeta($this->ticket->refresh())->load('status', 'priority', 'department');
    }

    public function updatedNewUploads(): void
    {
        $this->uploadErrors = [];

        foreach ($this->newUploads as $file) {
            if (count($this->uploads) >= Attachments::maxFiles()) {
                $this->uploadErrors[] = 'You can attach up to ' . Attachments::maxFiles() . ' files.';
                break;
            }

            if ($error = Attachments::check($file)) {
                $this->uploadErrors[] = $error;

                continue;
            }

            $this->uploads[] = $file;
        }

        $this->newUploads = [];
    }

    public function removeUpload(int $index): void
    {
        unset($this->uploads[$index]);
        $this->uploads = array_values($this->uploads);
    }

    public function reply(): void
    {
        abort_unless($this->ticket->user_id === Auth::id(), 404);

        $meta = $this->meta();

        if ($meta->is_locked) {
            $this->notify('This ticket is locked by our staff.', 'error');

            return;
        }

        if (in_array($meta->status?->behavior, ['closed'], true)) {
            $this->notify('This ticket is closed. Reopen it to reply.', 'error');

            return;
        }

        $this->validate(['message' => 'required|string|min:2|max:20000']);

        foreach ($this->uploads as $file) {
            if ($error = Attachments::check($file)) {
                $this->addError('uploads', $error);

                return;
            }
        }

        $rateLimitKey = 'pncsupport-reply:' . $this->ticket->id . ':' . Auth::id();
        if (RateLimiter::tooManyAttempts($rateLimitKey, 3)) {
            $this->notify('Too many messages. Please try again in 10 seconds.', 'error');

            return;
        }
        RateLimiter::increment($rateLimitKey, 10);

        $message = $this->ticket->messages()->create([
            'user_id' => Auth::id(),
            'message' => $this->message,
        ]);

        $failed = Attachments::store($message, $this->uploads);

        // A reply to a resolved ticket reopens it.
        if ($meta->status?->behavior === 'resolved') {
            TicketSync::safe(fn () => TicketSync::setStatus($this->ticket, 'waiting_staff', Auth::id(), 'Customer replied to resolved ticket'));
        }

        TicketSync::safe(fn () => TicketSync::markRead($this->ticket->id, Auth::id()));

        $failed
            ? $this->notify('Reply sent, but these files could not be saved: ' . implode(', ', $failed), 'error')
            : $this->notify('Reply sent');

        $this->reset(['message', 'uploads', 'newUploads', 'uploadErrors']);
        $this->dispatch('pncs-sent');
    }

    public function rate(): void
    {
        abort_unless($this->ticket->user_id === Auth::id(), 404);

        $meta = $this->meta();

        if (!in_array($meta->status?->behavior, ['resolved', 'closed'], true)) {
            $this->notify('You can rate a ticket once it is resolved or closed.', 'error');

            return;
        }

        $existing = Rating::where('ticket_id', $this->ticket->id)->first();
        if ($existing && !Settings::bool('allow_rerating', false)) {
            $this->notify('You already rated this ticket.', 'error');

            return;
        }

        $this->validate([
            'stars' => 'required|integer|between:1,5',
            'feedback' => 'nullable|string|max:1000',
        ], [], ['stars' => 'rating']);

        Rating::updateOrCreate(
            ['ticket_id' => $this->ticket->id],
            [
                'user_id' => Auth::id(),
                'rating' => $this->stars,
                'feedback' => trim($this->feedback) !== '' ? trim($this->feedback) : null,
                'assigned_to' => $this->ticket->assigned_to,
            ]
        );

        $this->reset(['stars', 'feedback']);
        $this->notify('Thank you for your feedback');
    }

    public function closeTicket(): void
    {
        abort_unless($this->ticket->user_id === Auth::id(), 404);

        if (config('settings.ticket_client_closing_disabled', false) || !Settings::bool('customer_can_close', true)) {
            $this->notify('Closing tickets is disabled.', 'error');

            return;
        }

        TicketSync::safe(fn () => TicketSync::setStatus($this->ticket, 'closed', Auth::id(), 'Closed by customer'));
        AuditLog::record('ticket.closed_by_customer', 'ticket', $this->ticket->id);
        $this->notify('Ticket closed');
    }

    public function reopenTicket(): void
    {
        abort_unless($this->ticket->user_id === Auth::id(), 404);

        $meta = $this->meta();

        if ($meta->is_locked || !Settings::bool('customer_can_reopen', true)) {
            $this->notify('This ticket cannot be reopened. Please open a new ticket.', 'error');

            return;
        }

        TicketSync::safe(fn () => TicketSync::setStatus($this->ticket, 'waiting_staff', Auth::id(), 'Reopened by customer'));
        AuditLog::record('ticket.reopened_by_customer', 'ticket', $this->ticket->id);
        $this->notify('Ticket reopened');
    }

    public function render()
    {
        if (!Schema::ready()) {
            return view('pncsupport::customer.not-ready')->layoutData(['title' => 'Support', 'sidebar' => true]);
        }

        $ticket = $this->ticket->refresh();
        $meta = $this->meta();

        $history = DB::table('pncsupport_status_history')
            ->where('ticket_id', $ticket->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return view('pncsupport::customer.show', [
            'ticket' => $ticket,
            'meta' => $meta,
            'messages' => $ticket->messages()->with(['user', 'attachments'])->orderBy('id')->get(),
            'service' => $ticket->service?->load('product'),
            'history' => $history,
            'rating' => Rating::where('ticket_id', $ticket->id)->first(),
            'canRerate' => Settings::bool('allow_rerating', false),
            'statusNames' => Status::pluck('name', 'id'),
            'canClose' => !config('settings.ticket_client_closing_disabled', false) && Settings::bool('customer_can_close', true),
            'canReopen' => Settings::bool('customer_can_reopen', true) && !$meta->is_locked,
            'accept' => Attachments::accept(),
            'maxFiles' => Attachments::maxFiles(),
            'maxMb' => Attachments::maxKb() / 1024,
        ])->layoutData(['title' => 'Ticket #' . $ticket->id, 'sidebar' => true]);
    }
}
