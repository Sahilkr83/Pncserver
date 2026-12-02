<div class="pncs">
    @include('pncsupport::partials.styles')

    <div class="pncs-head">
        <div>
            <h1 class="pncs-h1">Support</h1>
            <p class="pncs-mu" style="margin:2px 0 0">Get help from our team and manage your tickets.</p>
        </div>
        <a href="{{ route('pncsupport.create') }}" wire:navigate class="pncs-btn pncs-btn-primary">+ Open New Ticket</a>
    </div>

    <div class="pncs-stats">
        <div class="pncs-stat"><b>{{ $stats['total'] }}</b><span>Total tickets</span></div>
        <div class="pncs-stat"><b>{{ $stats['open'] }}</b><span>Open</span></div>
        <div class="pncs-stat"><b>{{ $stats['waiting'] }}</b><span>Waiting for your reply</span></div>
        <div class="pncs-stat"><b>{{ $stats['progress'] }}</b><span>In progress</span></div>
        <div class="pncs-stat"><b>{{ $stats['resolved'] }}</b><span>Resolved / closed</span></div>
    </div>

    <div class="pncs-card flush">
        <div class="pncs-filters">
            <input type="search" class="pncs-in" placeholder="Search by subject or #ID" wire:model.live.debounce.400ms="search" aria-label="Search tickets">
            <select class="pncs-in" wire:model.live="status" aria-label="Filter by status">
                <option value="">All statuses</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->id }}">{{ $s->name }}</option>
                @endforeach
            </select>
            <select class="pncs-in" wire:model.live="department" aria-label="Filter by department">
                <option value="">All departments</option>
                @foreach ($departments as $d)
                    <option value="{{ $d->id }}">{{ $d->name }}</option>
                @endforeach
            </select>
        </div>

        <div wire:loading.class="opacity-60" wire:target="search,status,department">
            @forelse ($tickets as $meta)
                @php
                    $t = $meta->ticket;
                    $read = $reads[$meta->ticket_id] ?? null;
                    $unread = $meta->last_staff_reply_at && (!$read || \Carbon\Carbon::parse($read)->lt($meta->last_staff_reply_at));
                    $last = $meta->last_staff_reply_at && $meta->last_customer_reply_at
                        ? max($meta->last_staff_reply_at, $meta->last_customer_reply_at)
                        : ($meta->last_staff_reply_at ?? $meta->last_customer_reply_at ?? $t->created_at);
                    $who = $meta->last_reply_user_id
                        ? ($meta->last_reply_user_id === auth()->id() ? 'You' : ($meta->lastReplyUser?->first_name ?: 'Support'))
                        : '—';
                @endphp
                <a href="{{ route('pncsupport.show', $t) }}" wire:navigate class="pncs-row" wire:key="t-{{ $t->id }}">
                    <div style="min-width:0">
                        <div class="pncs-subj">
                            @if ($unread)<span class="pncs-dot" title="New reply"></span>@endif
                            <span class="pncs-id">#{{ $t->id }}</span>{{ $t->subject }}
                        </div>
                        <div class="pncs-small">{{ $meta->department?->name ?? ($t->department ?: 'General') }}</div>
                    </div>
                    <div class="pncs-small">Last reply {{ $last->diffForHumans() }}<br>by {{ $who }}</div>
                    <div>
                        @if ($meta->priority)
                            <span class="pncs-badge pncs-b-{{ $meta->priority->color }}">{{ $meta->priority->name }}</span>
                        @endif
                    </div>
                    <div>
                        @if ($meta->status)
                            <span class="pncs-badge pncs-b-{{ $meta->status->color }}">{{ $meta->status->name }}</span>
                        @endif
                    </div>
                    <div class="pncs-small">@if ($unread)<b style="color:var(--p)">New reply</b>@endif</div>
                </a>
            @empty
                <div style="padding:32px;text-align:center" class="pncs-mu">
                    No tickets found. <a href="{{ route('pncsupport.create') }}" wire:navigate style="color:var(--p)">Open a new ticket</a>.
                </div>
            @endforelse
        </div>
    </div>

    <div style="margin-top:12px">{{ $tickets->links() }}</div>
</div>
