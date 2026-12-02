<x-filament-panels::page>
    @php extract($this->pncData()); @endphp
    @include('pncsupport::partials.styles')

    <div class="pncs" x-data="{ lb: null }" @keydown.escape.window="lb = null">
        <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-bottom:12px">
            <h2 class="pncs-h1" style="word-break:break-word">{{ $ticket->subject }}</h2>
            @if ($meta->status)<span class="pncs-badge pncs-b-{{ $meta->status->color }}">{{ $meta->status->name }}</span>@endif
            @if ($meta->priority)<span class="pncs-badge pncs-b-{{ $meta->priority->color }}">{{ $meta->priority->name }}</span>@endif
            @if ($meta->is_locked)<span class="pncs-badge pncs-b-gray">Locked</span>@endif
            @if ($sla['overdue'] ?? false)<span class="pncs-badge pncs-b-red">SLA overdue</span>@endif
            @foreach ($meta->tags as $tag)<span class="pncs-badge pncs-b-{{ $tag->color }}">{{ $tag->name }}</span>@endforeach
        </div>

        <div class="pncs-grid">
            <div style="min-width:0;display:grid;gap:16px;align-content:start">
                <div class="pncs-msgs">
                    @foreach ($timeline as $row)
                        @if ($row['type'] === 'note')
                            @php $n = $row['item']; @endphp
                            <div class="pncs-msg pncs-int" style="align-self:stretch;max-width:100%" wire:key="n-{{ $n->id }}">
                                <div class="pncs-meta">
                                    <span class="pncs-badge pncs-b-amber">Internal note</span>
                                    <b>{{ $n->user?->name ?? 'Staff' }}</b>
                                    <span title="{{ $n->created_at }}">{{ $n->created_at->diffForHumans() }}</span>
                                    <span>· not visible to the customer</span>
                                </div>
                                <div class="pncs-md" style="white-space:pre-wrap">{{ $n->body }}</div>
                            </div>
                        @else
                            @php
                                $m = $row['item'];
                                $fromCustomer = $m->user_id === $ticket->user_id;
                            @endphp
                            <div class="pncs-msg {{ $fromCustomer ? 'staff' : 'me' }}" wire:key="m-{{ $m->id }}">
                                <div class="pncs-meta">
                                    <b>{{ $m->user?->name ?? 'Unknown' }}</b>
                                    <span class="pncs-badge {{ $fromCustomer ? 'pncs-b-gray' : 'pncs-b-blue' }}">{{ $fromCustomer ? 'Customer' : 'Staff' }}</span>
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
                                                <button type="button" @click="lb = { src: '{{ $url }}?inline=1', dl: '{{ $url }}', name: @js($a->filename) }" style="border:0;background:none;padding:0">
                                                    <img class="pncs-thumb" src="{{ $url }}?inline=1" alt="{{ $a->filename }}" loading="lazy">
                                                </button>
                                            @else
                                                <a class="pncs-chip" href="{{ $url }}">{{ $a->filename }} <span class="pncs-small">{{ number_format(((int) $a->filesize) / 1024, 0) }} KB ↓</span></a>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>

                @if ($canReply)
                    <form wire:submit="sendReply" class="pncs-card" style="display:grid;gap:12px">
                        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
                            <h3 class="pncs-h2" style="margin:0">Reply to customer</h3>
                            @if ($savedReplies->count())
                                <select class="pncs-in" style="width:auto;min-width:200px" wire:model.live="savedReplyId" aria-label="Insert saved reply">
                                    <option value="">Insert saved reply…</option>
                                    @foreach ($savedReplies as $category => $items)
                                        <optgroup label="{{ $category }}">
                                            @foreach ($items as $item)<option value="{{ $item->id }}">{{ $item->title }}</option>@endforeach
                                        </optgroup>
                                    @endforeach
                                </select>
                            @endif
                        </div>
                        <textarea class="pncs-in" wire:model="reply" placeholder="Write your reply. Markdown is supported." aria-label="Reply"></textarea>
                        @error('reply')<div class="pncs-err">{{ $message }}</div>@enderror

                        @include('pncsupport::partials.dropzone', ['target' => 'newUploads'])

                        <div style="display:flex;justify-content:flex-end">
                            <button type="submit" class="pncs-btn pncs-btn-primary" wire:loading.attr="disabled" wire:target="sendReply,newUploads">
                                <span wire:loading.remove wire:target="sendReply">Send reply</span>
                                <span wire:loading wire:target="sendReply">Sending…</span>
                            </button>
                        </div>
                    </form>
                @endif

                @if ($canNotes)
                    <form wire:submit="addNote" class="pncs-card pncs-int" style="display:grid;gap:10px">
                        <h3 class="pncs-h2" style="margin:0">Internal note <span class="pncs-small">(staff only, never shown or e-mailed to the customer)</span></h3>
                        <textarea class="pncs-in" style="min-height:90px" wire:model="note" placeholder="Add a note for your team" aria-label="Internal note"></textarea>
                        @error('note')<div class="pncs-err">{{ $message }}</div>@enderror
                        <div style="display:flex;justify-content:flex-end">
                            <button type="submit" class="pncs-btn" wire:loading.attr="disabled" wire:target="addNote">Add note</button>
                        </div>
                    </form>
                @endif
            </div>

            <aside style="display:grid;gap:16px;align-content:start" class="pncs-side">
                <div class="pncs-card">
                    <h3 class="pncs-h2">Customer</h3>
                    <dl>
                        <dt>Name</dt><dd>@if ($customerUrl)<a href="{{ $customerUrl }}" style="color:var(--p)">{{ $ticket->user?->name }}</a>@else{{ $ticket->user?->name }}@endif</dd>
                        <dt>E-mail</dt><dd>{{ $ticket->user?->email }}</dd>
                    </dl>
                </div>

                <div class="pncs-card">
                    <h3 class="pncs-h2">Ticket</h3>
                    <dl>
                        <dt>Department</dt><dd>{{ $meta->department?->name ?? '—' }}</dd>
                        <dt>Assigned</dt><dd>{{ $ticket->assignedTo?->name ?? 'Unassigned' }}</dd>
                        <dt>Created</dt><dd title="{{ $ticket->created_at }}">{{ $ticket->created_at->diffForHumans() }}</dd>
                        @if ($meta->first_response_at)
                            <dt>First response</dt><dd>{{ $ticket->created_at->diffForHumans($meta->first_response_at, true) }}</dd>
                        @endif
                        @if ($meta->sla_first_due_at)
                            <dt>First reply due</dt><dd @if (!$meta->first_response_at && $meta->sla_first_due_at->isPast()) style="color:var(--er)" @endif>{{ $meta->sla_first_due_at->format('M j, H:i') }}</dd>
                        @endif
                        @if ($meta->sla_resolution_due_at)
                            <dt>Resolution due</dt><dd @if ($meta->sla_resolution_due_at->isPast() && !in_array($meta->status?->behavior, ['resolved', 'closed'], true)) style="color:var(--er)" @endif>{{ $meta->sla_resolution_due_at->format('M j, H:i') }}</dd>
                        @endif
                    </dl>
                </div>

                @if ($ticket->service)
                    <div class="pncs-card">
                        <h3 class="pncs-h2">Related service</h3>
                        <dl>
                            <dt>Product</dt><dd>{{ $ticket->service->product?->name ?? 'Service' }}</dd>
                            <dt>Service ID</dt><dd>@if ($serviceUrl)<a href="{{ $serviceUrl }}" style="color:var(--p)">#{{ $ticket->service->id }}</a>@else #{{ $ticket->service->id }}@endif</dd>
                            <dt>Status</dt><dd>{{ ucfirst((string) $ticket->service->status) }}</dd>
                            @if ($ticket->service->order_id)<dt>Order</dt><dd>#{{ $ticket->service->order_id }}</dd>@endif
                            @if ($ticket->service->expires_at)<dt>Renews</dt><dd>{{ \Carbon\Carbon::parse($ticket->service->expires_at)->toFormattedDateString() }}</dd>@endif
                        </dl>
                        <p class="pncs-small" style="margin:8px 0 0">Credentials and private server settings are never shown here.</p>
                    </div>
                @endif

                @if ($invoices->count())
                    <div class="pncs-card">
                        <h3 class="pncs-h2">Recent invoices</h3>
                        <ul class="pncs-hist">
                            @foreach ($invoices as $inv)
                                <li class="pncs-small"><b style="color:var(--tx)">#{{ $inv->number ?? $inv->id }}</b> · {{ ucfirst((string) $inv->status) }} · {{ $inv->created_at?->toFormattedDateString() }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($meta->rating)
                    <div class="pncs-card">
                        <h3 class="pncs-h2">Customer rating</h3>
                        <div style="font-size:20px;color:var(--wa)">{{ str_repeat('★', $meta->rating->rating) }}<span style="color:var(--bd)">{{ str_repeat('★', 5 - $meta->rating->rating) }}</span></div>
                        @if ($meta->rating->feedback)<p class="pncs-small" style="margin:6px 0 0;white-space:pre-wrap">{{ $meta->rating->feedback }}</p>@endif
                    </div>
                @endif

                <div class="pncs-card">
                    <h3 class="pncs-h2">History</h3>
                    <ul class="pncs-hist">
                        @foreach ($history as $h)
                            <li class="pncs-small" wire:key="h-{{ $h->id }}">
                                <b style="color:var(--tx)">{{ $statusNames[$h->to_status_id] ?? 'Updated' }}</b>
                                · {{ \Carbon\Carbon::parse($h->created_at)->diffForHumans() }}
                                @if ($h->user_id && ($staffNames[$h->user_id] ?? false)) · {{ $staffNames[$h->user_id] }}@endif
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
</x-filament-panels::page>
