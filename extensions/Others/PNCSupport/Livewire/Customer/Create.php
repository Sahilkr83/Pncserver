<?php

namespace Paymenter\Extensions\Others\PNCSupport\Livewire\Customer;

use App\Attributes\DisabledIf;
use App\Livewire\Component;
use App\Models\Ticket;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Paymenter\Extensions\Others\PNCSupport\Models\Department;
use Paymenter\Extensions\Others\PNCSupport\Models\Priority;
use Paymenter\Extensions\Others\PNCSupport\Services\Attachments;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;
use Paymenter\Extensions\Others\PNCSupport\Services\Schema;
use Paymenter\Extensions\Others\PNCSupport\Services\TicketSync;

#[DisabledIf('tickets_disabled')]
class Create extends Component
{
    use WithFileUploads;

    public string $subject = '';

    public ?int $departmentId = null;

    public ?int $serviceId = null;

    public ?int $priorityId = null;

    public string $message = '';

    /** Files already accepted. */
    public array $uploads = [];

    /** Picker input; merged into $uploads after validation. */
    public array $newUploads = [];

    /** @var list<string> */
    public array $uploadErrors = [];

    public function mount(): void
    {
        $this->priorityId = Priority::where('key', 'medium')->value('id');
    }

    public function updatedNewUploads(): void
    {
        $this->uploadErrors = [];

        foreach ($this->newUploads as $file) {
            if (count($this->uploads) >= Attachments::maxFiles()) {
                $this->uploadErrors[] = 'You can attach up to ' . Attachments::maxFiles() . ' files.';
                break;
            }

            $error = Attachments::check($file);
            if ($error) {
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

    public function create()
    {
        $departments = Department::where('is_active', true)->pluck('id')->all();

        $this->validate([
            'subject' => 'required|string|min:3|max:150',
            'departmentId' => $departments ? ['required', 'in:' . implode(',', $departments)] : ['nullable'],
            'serviceId' => 'nullable|exists:services,id,user_id,' . Auth::id(),
            'priorityId' => 'required|exists:pncsupport_priorities,id',
            'message' => 'required|string|min:5|max:20000',
        ], [], [
            'departmentId' => 'department',
            'serviceId' => 'service',
            'priorityId' => 'priority',
            'message' => 'description',
        ]);

        foreach ($this->uploads as $file) {
            if ($error = Attachments::check($file)) {
                $this->addError('uploads', $error);

                return;
            }
        }

        $rateLimitKey = 'pncsupport-create:' . Auth::id();
        if (RateLimiter::tooManyAttempts($rateLimitKey, 1)) {
            $this->notify('Too many ticket creation attempts. Please try again in 30 seconds.', 'error');

            return;
        }
        RateLimiter::increment($rateLimitKey, 30);

        $department = $this->departmentId ? Department::find($this->departmentId) : null;
        $priority = Priority::find($this->priorityId);

        $ticket = Ticket::create([
            'user_id' => Auth::id(),
            'department' => $department?->name,
            'service_id' => $this->serviceId,
            'subject' => $this->subject,
            'priority' => $priority->key,
        ]);

        $message = $ticket->messages()->create([
            'user_id' => Auth::id(),
            'message' => $this->message,
        ]);

        $failed = Attachments::store($message, $this->uploads);

        TicketSync::safe(function () use ($ticket) {
            TicketSync::ensureMeta($ticket);
        });

        AuditLog::record('ticket.created', 'ticket', $ticket->id);

        if ($failed) {
            $this->notify('Ticket created, but these files could not be saved: ' . implode(', ', $failed), 'error', true);
        } else {
            $this->notify('Ticket created successfully', redirect: true);
        }

        $this->reset(['subject', 'message', 'uploads', 'newUploads']);

        return $this->redirect(route('pncsupport.show', $ticket), true);
    }

    public function render()
    {
        if (!Schema::ready()) {
            return view('pncsupport::customer.not-ready')->layoutData(['title' => 'New ticket', 'sidebar' => true]);
        }

        return view('pncsupport::customer.create', [
            'departments' => Department::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'priorities' => Priority::orderBy('weight')->get(),
            'services' => Auth::user()->services()->with('product')->orderByDesc('id')->get(),
            'accept' => Attachments::accept(),
            'maxFiles' => Attachments::maxFiles(),
            'maxMb' => Attachments::maxKb() / 1024,
        ])->layoutData(['title' => 'New ticket', 'sidebar' => true]);
    }
}
