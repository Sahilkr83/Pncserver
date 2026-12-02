<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SupportTicketResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SupportTicketResource;
use Paymenter\Extensions\Others\PNCSupport\Models\Department;
use Paymenter\Extensions\Others\PNCSupport\Models\Note;
use Paymenter\Extensions\Others\PNCSupport\Models\Priority;
use Paymenter\Extensions\Others\PNCSupport\Models\SavedReply;
use Paymenter\Extensions\Others\PNCSupport\Models\Status;
use Paymenter\Extensions\Others\PNCSupport\Models\Tag;
use Paymenter\Extensions\Others\PNCSupport\Services\Access;
use Paymenter\Extensions\Others\PNCSupport\Services\Assignment;
use Paymenter\Extensions\Others\PNCSupport\Services\Attachments;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;
use Paymenter\Extensions\Others\PNCSupport\Services\Notifier;
use Paymenter\Extensions\Others\PNCSupport\Services\Placeholders;
use Paymenter\Extensions\Others\PNCSupport\Services\Sla;
use Paymenter\Extensions\Others\PNCSupport\Services\TicketSync;

/**
 * Staff conversation page. Every action re-checks permission and department
 * access on the server; hiding a button is never the only protection.
 */
class ViewSupportTicket extends Page
{
    use InteractsWithRecord;
    use WithFileUploads;

    protected static string $resource = SupportTicketResource::class;

    protected string $view = 'pncsupport::admin.ticket';

    public string $reply = '';

    public string $note = '';

    public $savedReplyId = null;

    public array $uploads = [];

    public array $newUploads = [];

    /** @var list<string> */
    public array $uploadErrors = [];

    public function mount(int|string $record): void
    {
        // Resolved through the resource query, so department scoping applies (404 otherwise).
        $this->record = $this->resolveRecord($record);

        abort_unless(Access::canSee(auth()->user(), $this->record), 404);
    }

    public function getTitle(): string
    {
        return 'Ticket #' . $this->record->ticket_id;
    }

    private function guard(string $ability): void
    {
        abort_unless(Access::can(auth()->user(), $ability), 403);
        abort_unless(Access::canSee(auth()->user(), $this->record), 404);
    }

    private function reload(): void
    {
        $this->record = SupportTicketResource::getEloquentQuery()->findOrFail($this->record->getKey());
    }

    private function done(string $title): void
    {
        $this->reload();
        Notification::make()->title($title)->success()->send();
    }

    // ---------------------------------------------------------------- header actions

    protected function getHeaderActions(): array
    {
        $can = fn (string $a) => fn () => Access::can(auth()->user(), $a);
        $behavior = fn () => $this->record->status?->behavior;

        return [
            Action::make('assign')->label('Assign')->icon('ri-user-add-line')->color('gray')
                ->visible($can('tickets.assign'))
                ->fillForm(fn () => ['user_id' => $this->record->ticket->assigned_to])
                ->schema([
                    Select::make('user_id')->label('Staff member')->placeholder('Unassigned')
                        ->options(fn () => Access::staff($this->record->department_id)->mapWithKeys(fn ($u) => [$u->id => $u->name])->all()),
                ])
                ->action(function (array $data) {
                    $this->guard('tickets.assign');
                    Assignment::assign($this->record->ticket, filled($data['user_id']) ? (int) $data['user_id'] : null, auth()->id());
                    $this->done('Assignment updated');
                }),

            Action::make('transfer')->label('Transfer')->icon('ri-arrow-left-right-line')->color('gray')
                ->visible($can('tickets.assign'))
                ->fillForm(fn () => ['department_id' => $this->record->department_id])
                ->schema([
                    Select::make('department_id')->label('Department')->required()
                        ->options(fn () => Department::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                ])
                ->action(function (array $data) {
                    $this->guard('tickets.assign');
                    $department = Department::findOrFail($data['department_id']);
                    if ((int) $department->id === (int) $this->record->department_id) {
                        return;
                    }

                    $this->record->update(['department_id' => $department->id]);
                    $this->record->ticket->update(['department' => $department->name]);
                    Sla::apply($this->record->refresh(), $this->record->ticket);
                    AuditLog::record('ticket.transferred', 'ticket', $this->record->ticket_id, ['department' => $department->name]);

                    Notifier::staff(
                        Access::staff($department->id),
                        "Ticket #{$this->record->ticket_id} transferred to {$department->name}",
                        (string) $this->record->ticket->subject,
                        "transfer|{$this->record->ticket_id}|{$department->id}",
                        $this->record
                    );

                    $this->done('Ticket transferred');
                }),

            Action::make('priority')->label('Priority')->icon('ri-flag-line')->color('gray')
                ->visible($can('tickets.reply'))
                ->fillForm(fn () => ['priority_id' => $this->record->priority_id])
                ->schema([
                    Select::make('priority_id')->label('Priority')->required()
                        ->options(fn () => Priority::orderBy('weight')->pluck('name', 'id')->all()),
                ])
                ->action(function (array $data) {
                    $this->guard('tickets.reply');
                    $priority = Priority::findOrFail($data['priority_id']);
                    $this->record->update(['priority_id' => $priority->id]);
                    $this->record->ticket->update(['priority' => $priority->key]);
                    Sla::apply($this->record->refresh(), $this->record->ticket);
                    AuditLog::record('ticket.priority_changed', 'ticket', $this->record->ticket_id, ['priority' => $priority->key]);
                    $this->done('Priority updated');
                }),

            Action::make('status')->label('Status')->icon('ri-flow-chart')->color('gray')
                ->visible($can('tickets.reply'))
                ->fillForm(fn () => ['status' => $this->record->status?->key])
                ->schema([
                    Select::make('status')->label('Status')->required()
                        ->options(fn () => Status::orderBy('sort_order')->pluck('name', 'key')->all()),
                ])
                ->action(function (array $data) {
                    $this->guard('tickets.reply');
                    TicketSync::setStatus($this->record->ticket, $data['status'], auth()->id(), 'Changed by ' . auth()->user()->name, notify: true);
                    AuditLog::record('ticket.status_changed', 'ticket', $this->record->ticket_id, ['status' => $data['status']]);
                    $this->done('Status updated');
                }),

            Action::make('tags')->label('Tags')->icon('ri-price-tag-3-line')->color('gray')
                ->visible($can('tickets.reply'))
                ->fillForm(fn () => ['tags' => $this->record->tags->pluck('id')->all()])
                ->schema([
                    Select::make('tags')->multiple()->options(fn () => Tag::orderBy('name')->pluck('name', 'id')->all()),
                ])
                ->action(function (array $data) {
                    $this->guard('tickets.reply');
                    $ids = Tag::whereIn('id', $data['tags'] ?? [])->pluck('id')->all();
                    $this->record->tags()->sync($ids);
                    AuditLog::record('ticket.tags_changed', 'ticket', $this->record->ticket_id, ['tags' => $ids]);
                    $this->done('Tags updated');
                }),

            Action::make('lock')
                ->label(fn () => $this->record->is_locked ? 'Unlock' : 'Lock')
                ->icon(fn () => $this->record->is_locked ? 'ri-lock-unlock-line' : 'ri-lock-line')->color('gray')
                ->visible($can('tickets.reply'))
                ->action(function () {
                    $this->guard('tickets.reply');
                    $this->record->update(['is_locked' => !$this->record->is_locked]);
                    AuditLog::record($this->record->is_locked ? 'ticket.locked' : 'ticket.unlocked', 'ticket', $this->record->ticket_id);
                    $this->done($this->record->is_locked ? 'Ticket locked' : 'Ticket unlocked');
                }),

            Action::make('resolve')->label('Resolve')->icon('ri-checkbox-circle-line')->color('success')
                ->visible(fn () => Access::can(auth()->user(), 'tickets.reply') && !in_array($behavior(), ['resolved', 'closed'], true))
                ->requiresConfirmation()
                ->action(function () {
                    $this->guard('tickets.reply');
                    TicketSync::setStatus($this->record->ticket, 'resolved', auth()->id(), 'Resolved by ' . auth()->user()->name, notify: true);
                    AuditLog::record('ticket.resolved', 'ticket', $this->record->ticket_id);
                    $this->done('Ticket resolved');
                }),

            Action::make('close')->label('Close')->icon('ri-close-circle-line')->color('danger')
                ->visible(fn () => Access::can(auth()->user(), 'tickets.reply') && $behavior() !== 'closed')
                ->requiresConfirmation()
                ->action(function () {
                    $this->guard('tickets.reply');
                    TicketSync::setStatus($this->record->ticket, 'closed', auth()->id(), 'Closed by ' . auth()->user()->name, notify: true);
                    AuditLog::record('ticket.closed', 'ticket', $this->record->ticket_id);
                    $this->done('Ticket closed');
                }),

            Action::make('reopen')->label('Reopen')->icon('ri-refresh-line')->color('primary')
                ->visible(fn () => Access::can(auth()->user(), 'tickets.reply') && in_array($behavior(), ['resolved', 'closed'], true))
                ->action(function () {
                    $this->guard('tickets.reply');
                    TicketSync::setStatus($this->record->ticket, 'open', auth()->id(), 'Reopened by ' . auth()->user()->name, notify: true);
                    AuditLog::record('ticket.reopened', 'ticket', $this->record->ticket_id);
                    $this->done('Ticket reopened');
                }),
        ];
    }

    // ---------------------------------------------------------------- conversation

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

    public function updatedSavedReplyId($value): void
    {
        $this->guard('tickets.reply');

        $saved = filled($value) ? SavedReply::find((int) $value) : null;
        if ($saved) {
            $text = Placeholders::render($saved->body, $this->record->ticket, auth()->user());
            $this->reply = trim($this->reply . (filled($this->reply) ? "\n\n" : '') . $text);
        }

        $this->savedReplyId = null;
    }

    public function sendReply(): void
    {
        $this->guard('tickets.reply');
        $this->validate(['reply' => 'required|string|min:2|max:20000']);

        foreach ($this->uploads as $file) {
            if ($error = Attachments::check($file)) {
                $this->addError('uploads', $error);

                return;
            }
        }

        $ticket = $this->record->ticket;

        $message = $ticket->messages()->create([
            'user_id' => auth()->id(),
            'message' => $this->reply,
        ]);

        $failed = Attachments::store($message, $this->uploads);

        if (!$ticket->assigned_to) {
            Assignment::assign($ticket, auth()->id(), auth()->id(), false);
        }

        $this->reset(['reply', 'uploads', 'newUploads', 'uploadErrors']);
        $this->reload();

        $failed
            ? Notification::make()->title('Reply sent, but these files could not be saved: ' . implode(', ', $failed))->warning()->send()
            : Notification::make()->title('Reply sent')->success()->send();
    }

    public function addNote(): void
    {
        // Internal notes need their own permission, for reading as well as writing.
        $this->guard('notes.view');
        $this->validate(['note' => 'required|string|min:1|max:10000']);

        Note::create([
            'ticket_id' => $this->record->ticket_id,
            'user_id' => auth()->id(),
            'body' => $this->note,
        ]);

        AuditLog::record('ticket.note_added', 'ticket', $this->record->ticket_id);

        $this->reset('note');
        $this->done('Internal note added');
    }

    // ---------------------------------------------------------------- view data

    public function pncData(): array
    {
        $meta = $this->record->loadMissing(['ticket.user', 'ticket.assignedTo', 'ticket.service.product', 'status', 'priority', 'department', 'tags', 'rating']);
        $ticket = $meta->ticket;
        $user = auth()->user();
        $canNotes = Access::can($user, 'notes.view');

        $timeline = $ticket->messages()->with(['user', 'attachments'])->orderBy('id')->get()
            ->map(fn ($m) => ['type' => 'message', 'at' => $m->created_at, 'item' => $m]);

        if ($canNotes) {
            $timeline = $timeline->concat(
                $meta->notes()->with('user')->get()->map(fn ($n) => ['type' => 'note', 'at' => $n->created_at, 'item' => $n])
            );
        }

        $invoices = collect();
        try {
            $invoices = \App\Models\Invoice::where('user_id', $ticket->user_id)->latest('id')->limit(5)->get();
        } catch (\Throwable $e) {
            // Invoices are informational only.
        }

        $customerUrl = $serviceUrl = null;
        try {
            $customerUrl = \App\Admin\Resources\UserResource::getUrl('edit', ['record' => $ticket->user]);
            $serviceUrl = $ticket->service ? \App\Admin\Resources\ServiceResource::getUrl('edit', ['record' => $ticket->service]) : null;
        } catch (\Throwable $e) {
        }

        return [
            'meta' => $meta,
            'ticket' => $ticket,
            'timeline' => $timeline->sortBy('at')->values(),
            'canNotes' => $canNotes,
            'canReply' => Access::can($user, 'tickets.reply'),
            'savedReplies' => SavedReply::orderBy('category')->orderBy('title')->get()->groupBy('category'),
            'history' => DB::table('pncsupport_status_history')->where('ticket_id', $ticket->id)->orderByDesc('id')->limit(30)->get(),
            'statusNames' => Status::pluck('name', 'id'),
            'staffNames' => DB::table('users')->whereIn('id', DB::table('pncsupport_status_history')->where('ticket_id', $ticket->id)->whereNotNull('user_id')->pluck('user_id'))
                ->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [$u->id => trim($u->first_name . ' ' . $u->last_name)]),
            'sla' => Sla::describe($meta),
            'invoices' => $invoices,
            'customerUrl' => $customerUrl,
            'serviceUrl' => $serviceUrl,
            'accept' => Attachments::accept(),
            'maxFiles' => Attachments::maxFiles(),
            'maxMb' => Attachments::maxKb() / 1024,
        ];
    }
}
