<?php

namespace Paymenter\Extensions\Others\PNCSupport\Livewire\Customer;

use App\Attributes\DisabledIf;
use App\Livewire\Component;
use App\Models\Ticket;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Paymenter\Extensions\Others\PNCSupport\Models\Department;
use Paymenter\Extensions\Others\PNCSupport\Models\Status;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;
use Paymenter\Extensions\Others\PNCSupport\Services\Schema;
use Paymenter\Extensions\Others\PNCSupport\Services\TicketSync;

#[DisabledIf('tickets_disabled')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $department = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingDepartment(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $userId = Auth::id();

        if (!Schema::ready()) {
            return view('pncsupport::customer.not-ready')->layoutData(['title' => 'Support', 'sidebar' => true]);
        }

        // Tickets created before the extension was enabled get their PNC row on first visit.
        Ticket::where('user_id', $userId)
            ->whereNotIn('id', TicketMeta::query()->select('ticket_id'))
            ->limit(200)
            ->get()
            ->each(fn (Ticket $ticket) => TicketSync::safe(fn () => TicketSync::ensureMeta($ticket)));

        $counts = TicketMeta::query()
            ->join('tickets', 'tickets.id', '=', 'pncsupport_tickets.ticket_id')
            ->leftJoin('pncsupport_statuses as s', 's.id', '=', 'pncsupport_tickets.status_id')
            ->where('tickets.user_id', $userId)
            ->selectRaw('s.key as skey, s.behavior as behavior, count(*) as total')
            ->groupBy('s.key', 's.behavior')
            ->get();

        $stats = [
            'total' => (int) $counts->sum('total'),
            'open' => (int) $counts->whereIn('behavior', ['open', 'waiting_staff', 'on_hold'])->sum('total'),
            'waiting' => (int) $counts->where('behavior', 'waiting_customer')->sum('total'),
            'progress' => (int) $counts->where('skey', 'in_progress')->sum('total'),
            'resolved' => (int) $counts->whereIn('behavior', ['resolved', 'closed'])->sum('total'),
        ];

        $query = TicketMeta::query()
            ->with(['ticket', 'status', 'priority', 'department', 'lastReplyUser'])
            ->whereHas('ticket', function ($q) use ($userId) {
                $q->where('user_id', $userId);
                if (trim($this->search) !== '') {
                    $term = trim($this->search);
                    $like = '%' . addcslashes($term, '%_\\') . '%';
                    $q->where(function ($q) use ($like, $term) {
                        $q->where('subject', 'like', $like);
                        if (ctype_digit(ltrim($term, '#'))) {
                            $q->orWhere('id', (int) ltrim($term, '#'));
                        }
                    });
                }
            })
            ->when($this->status !== '', fn ($q) => $q->where('status_id', (int) $this->status))
            ->when($this->department !== '', fn ($q) => $q->where('department_id', (int) $this->department))
            ->orderByDesc('updated_at');

        $reads = DB::table('pncsupport_reads')->where('user_id', $userId)->pluck('read_at', 'ticket_id');

        return view('pncsupport::customer.index', [
            'tickets' => $query->paginate((int) config('settings.pagination', 15)),
            'stats' => $stats,
            'statuses' => Status::orderBy('sort_order')->get(),
            'departments' => Department::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'reads' => $reads,
        ])->layoutData(['title' => 'Support', 'sidebar' => true]);
    }
}
