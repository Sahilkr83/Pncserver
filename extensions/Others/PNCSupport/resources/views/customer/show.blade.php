<div class="pncs" x-data="{ lb: null, d: false, ...{!! trim(view('pncsupport::partials.editor-data')->render()) !!} }"
     @keydown.escape.window="lb = null"
     x-on:pncs-sent.window="$nextTick(() => { const el = document.getElementById('pncs-end'); el && el.scrollIntoView({ behavior: 'smooth', block: 'end' }) })">
    @include('pncsupport::partials.styles')

    @php
        $behavior = $meta->status?->behavior;
        $closed = $behavior === 'closed';
        $staffName = fn ($m) => $m->user?->first_name ?: 'Support';
    @endphp

    <div class="pncs-head">
        <div style="min-width:0">
            <a href="{{ route('pncsupport.index') }}" wire:navigate class="pncs-small">← All tickets</a>
            <h1 class="pncs-h1" style="word-break:break-word"><span class="pncs-mu">#{{ $ticket->id }}</span> {{ $ticket->subject }}</h1>
            <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;align-items:center">
                @if ($meta->status)<span class="pncs-badge pncs-b-{{ $meta->status->color }}">{{ $meta->status->name }}</span>@endif
                @if ($meta->priority)<span class="pncs-badge pncs-b-{{ $meta->priority->color }}">{{ $meta->priority->name }} priority</span>@endif
                @if ($meta->is_locked)<span class="pncs-badge pncs-b-gray">Locked</span>@endif
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="pncs-btn pncs-only-m" @click="d = !d" x-text="d ? 'Hide details' : 'Details'"></button>
            @if (!$closed && $canClose)
                <button type="button" class="pncs-btn pncs-btn-danger" wire:click="closeTicket" wire:confirm="Close this ticket?" wire:loading.attr="disabled">Close ticket</button>
            @endif
            @if ($closed && $canReopen)
                <button type="button" class="pncs-btn pncs-btn-primary" wire:click="reopenTicket" wire:loading.attr="disabled">Reopen ticket</button>
            @endif
        </div>
    </div>

    <div class="pncs-grid">
        <div style="min-width:0;display:grid;gap:16px;align-content:start">
            <div class="pncs-msgs">
                @foreach ($messages as $m)
                    @php
                        $mine = $m->user_id === $ticket->user_id;
                    @endphp
                    <div class="pncs-msg {{ $mine ? 'me' : 'staff' }}" wire:key="m-{{ $m->id }}">
                        <div class="pncs-meta">
                            <b>{{ $mine ? 'You' : $staffName($m) }}</b>
                            @unless ($mine)<span class="pncs-badge pncs-b-blue">Staff</span>@endunless
                            <span title="{{ $m->created_at }}">{{ $m->created_at->diffForHumans() }}</span>
                        </div>
                        <div class="pncs-md">{!! \Paymenter\Extensions\Others\PNCSupport\Services\Markdown::render($m->message) !!}</div>

                        @if ($m->attachments->count())
                            <div class="pncs-att">
                                @foreach ($m->attachments as $a)
                                    @php
                                        $url = route('pncsupport.attachments.show', $a->uuid);
                                        $img = \Paymenter\Extensions\Others\PNCSupport\Services\Attachments::isRasterImage($a->filename) && str_starts_with((string) $a->mime_type, 'image/');
                                    @endphp
                                    @if ($img)
                                        <button type="button" @click="lb = { src: '{{ $url }}?inline=1', dl: '{{ $url }}', name: @js($a->filename) }" style="border:0;background:none;padding:0" aria-label="Preview {{ $a->filename }}">
                                            <img class="pncs-thumb" src="{{ $url }}?inline=1" alt="{{ $a->filename }}" loading="lazy">
                                        </button>
                                    @else
                                        <a class="pncs-chip" href="{{ $url }}">
                                            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:220px">{{ $a->filename }}</span>
                                            <span class="pncs-small">{{ number_format(((int) $a->filesize) / 1024, 0) }} KB ↓</span>
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
                <div id="pncs-end"></div>
            </div>

            @if (in_array($behavior, ['resolved', 'closed'], true) && (!$rating || $canRerate))
                <form wire:submit="rate" class="pncs-card" style="display:grid;gap:10px">
                    <h2 class="pncs-h2" style="margin:0">How was our support?</h2>
                    @if ($rating)<div class="pncs-small">Your current rating: {{ $rating->rating }}/5. You can change it below.</div>@endif
                    <div role="radiogroup" aria-label="Rating">
                        @for ($i = 1; $i <= 5; $i++)
                            <button type="button" class="pncs-star {{ $stars >= $i ? 'on' : '' }}" wire:click="$set('stars', {{ $i }})" aria-label="{{ $i }} star{{ $i > 1 ? 's' : '' }}" role="radio" aria-checked="{{ $stars === $i ? 'true' : 'false' }}">★</button>
                        @endfor
                    </div>
                    @error('stars')<div class="pncs-err">{{ $message }}</div>@enderror
                    <textarea class="pncs-in" style="min-height:80px" wire:model="feedback" maxlength="1000" placeholder="Optional: tell us more" aria-label="Feedback"></textarea>
                    @error('feedback')<div class="pncs-err">{{ $message }}</div>@enderror
                    <div><button type="submit" class="pncs-btn pncs-btn-primary" wire:loading.attr="disabled" wire:target="rate">Submit rating</button></div>
                </form>
            @elseif ($rating)
                <div class="pncs-note">Thanks for rating this ticket {{ $rating->rating }}/5.</div>
            @endif

            @if ($closed)
                <div class="pncs-note">
                    This ticket is closed.
                    @if ($canReopen) Use “Reopen ticket” to continue the conversation. @else Please open a new ticket if you still need help. @endif
                </div>
            @elseif ($meta->is_locked)
                <div class="pncs-note">This ticket is locked by our staff. Replies are disabled.</div>
            @else
                <form wire:submit="reply" class="pncs-card" style="display:grid;gap:12px">
                    <h2 class="pncs-h2" style="margin:0">Reply</h2>
                    @include('pncsupport::partials.toolbar')
                    <textarea x-ref="ta" class="pncs-in" wire:model="message" placeholder="Write your reply. Markdown is supported." aria-label="Reply"></textarea>
                    @error('message')<div class="pncs-err">{{ $message }}</div>@enderror

                    @include('pncsupport::partials.dropzone', ['target' => 'newUploads'])

                    <div style="display:flex;justify-content:flex-end">
                        <button type="submit" class="pncs-btn pncs-btn-primary" wire:loading.attr="disabled" wire:target="reply,newUploads">
                            <span wire:loading.remove wire:target="reply">Send reply</span>
                            <span wire:loading wire:target="reply">Sending…</span>
                        </button>
                    </div>
                </form>
            @endif
        </div>

        <aside class="pncs-side pncs-hide-m" :class="{ 'pncs-hide-m': !d }" style="display:grid;gap:16px;align-content:start">
            <div class="pncs-card">
                <h2 class="pncs-h2">Ticket details</h2>
                <dl>
                    <dt>Ticket</dt><dd>#{{ $ticket->id }}</dd>
                    <dt>Department</dt><dd>{{ $meta->department?->name ?? ($ticket->department ?: 'General') }}</dd>
                    <dt>Priority</dt><dd>{{ $meta->priority?->name ?? '—' }}</dd>
                    <dt>Status</dt><dd>{{ $meta->status?->name ?? '—' }}</dd>
                    <dt>Created</dt><dd title="{{ $ticket->created_at }}">{{ $ticket->created_at->diffForHumans() }}</dd>
                    @if ($meta->last_staff_reply_at)
                        <dt>Last staff reply</dt><dd>{{ $meta->last_staff_reply_at->diffForHumans() }}</dd>
                    @endif
                </dl>
            </div>

            @if ($service)
                <div class="pncs-card">
                    <h2 class="pncs-h2">Related service</h2>
                    <dl>
                        <dt>Product</dt><dd>{{ $service->product?->name ?? 'Service' }}</dd>
                        <dt>Service</dt><dd>#{{ $service->id }}</dd>
                        <dt>Status</dt><dd>{{ ucfirst((string) $service->status) }}</dd>
                        @if ($service->expires_at)
                            <dt>Renews</dt><dd>{{ \Carbon\Carbon::parse($service->expires_at)->toFormattedDateString() }}</dd>
                        @endif
                    </dl>
                    <a href="{{ route('services.show', $service) }}" wire:navigate class="pncs-btn pncs-btn-sm" style="margin-top:10px">Open service</a>
                </div>
            @endif

            <div class="pncs-card">
                <h2 class="pncs-h2">History</h2>
                <ul class="pncs-hist">
                    @foreach ($history as $h)
                        <li class="pncs-small" wire:key="h-{{ $h->id }}">
                            <b style="color:var(--tx)">{{ $statusNames[$h->to_status_id] ?? 'Updated' }}</b>
                            · {{ \Carbon\Carbon::parse($h->created_at)->diffForHumans() }}
                            @if ($h->note)<br>{{ $h->note }}@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </aside>
    </div>

    <template x-if="lb">
        <div class="pncs-lb" @click.self="lb = null" role="dialog" aria-modal="true">
            <img :src="lb.src" :alt="lb.name">
            <div style="display:flex;gap:8px">
                <a class="pncs-btn" :href="lb.dl">Download</a>
                <button type="button" class="pncs-btn" @click="lb = null">Close</button>
            </div>
        </div>
    </template>
</div>
