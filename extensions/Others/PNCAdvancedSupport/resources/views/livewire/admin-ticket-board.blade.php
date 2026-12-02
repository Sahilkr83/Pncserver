<div class="pncadv-wrap">
<style>
.pncadv-wrap{--p:#06f;--bg:#f7f9fc;--card:#fff;--ink:#172033;--muted:#64748b;--line:#e5eaf2;color:var(--ink)}
.dark .pncadv-wrap{--bg:#0b1220;--card:#111b2b;--ink:#e8eef8;--muted:#9aa9bf;--line:#243247}
.pncadv-wrap .panel{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:16px}
.pncadv-wrap input,.pncadv-wrap select,.pncadv-wrap textarea{background:var(--card);color:var(--ink);border:1px solid var(--line);border-radius:9px;padding:9px;width:100%}
.pncadv-wrap button{background:var(--p);color:white;border:0;border-radius:9px;padding:9px 13px;font-weight:600}
.pncadv-wrap .muted{color:var(--muted)}.pncadv-wrap .ticket-row{border-bottom:1px solid var(--line);padding:12px;cursor:pointer}.pncadv-wrap .ticket-row:hover{background:var(--bg)}
.pncadv-wrap .grid2{display:grid;grid-template-columns: minmax(260px, .85fr) minmax(0,1.5fr);gap:16px}
@media(max-width:850px){.pncadv-wrap .grid2{grid-template-columns:1fr}}
</style>
<div class="mb-5 flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-2xl font-bold">Support Desk</h1><p class="muted">Manage customer tickets and conversations</p></div><span class="rounded-full bg-blue-100 px-3 py-1 text-sm text-blue-700">PNC Advanced Support</span></div>
@if(session('pncadv_success'))<div class="panel mb-3">{{session('pncadv_success')}}</div>@endif
<div class="grid2">
 <section class="panel">
  <div class="grid grid-cols-2 gap-2 mb-3"><input wire:model.live.debounce.300ms="search" placeholder="Search tickets…"><select wire:model.live="status"><option value="all">All statuses</option>@foreach(['open','in_progress','waiting_customer','waiting_staff','on_hold','resolved','closed'] as $s)<option value="{{$s}}">{{ucwords(str_replace('_',' ',$s))}}</option>@endforeach</select></div>
  <select wire:model.live="priority" class="mb-3"><option value="all">All priorities</option>@foreach(['low','medium','high','urgent'] as $p)<option value="{{$p}}">{{ucfirst($p)}}</option>@endforeach</select>
  @forelse($tickets as $t)
   <div class="ticket-row" wire:click="openTicket({{$t->id}})"><div class="flex justify-between gap-2"><strong>#{{$t->id}} · {{$t->subject}}</strong><span class="text-xs muted">{{strtoupper($t->priority)}}</span></div><div class="text-sm muted mt-1">{{$t->user?->name??'Customer'}} · {{$t->created_at?->diffForHumans()}}</div></div>
  @empty<p class="muted py-5 text-center">No tickets found.</p>@endforelse
  <div class="mt-3">{{$tickets->links()}}</div>
 </section>
 <section class="panel">
 @if($ticket)
  <div class="mb-4 border-b pb-3" style="border-color:var(--line)"><h2 class="text-xl font-bold">#{{$ticket->id}} — {{$ticket->subject}}</h2><p class="muted text-sm">{{$ticket->user?->email}}</p></div>
  <div class="grid grid-cols-2 md:grid-cols-4 gap-2 mb-4">
   <select wire:model="newStatus">@foreach(['open','in_progress','waiting_customer','waiting_staff','on_hold','resolved','closed'] as $s)<option value="{{$s}}">{{ucwords(str_replace('_',' ',$s))}}</option>@endforeach</select>
   <select wire:model="newPriority">@foreach(['low','medium','high','urgent'] as $p)<option value="{{$p}}">{{ucfirst($p)}}</option>@endforeach</select>
   <input wire:model="department" placeholder="Department"><select wire:model="assignee"><option value="">Unassigned</option>@foreach($users as $u)<option value="{{$u->id}}">{{$u->name}}</option>@endforeach</select>
  </div><button wire:click="updateTicket" class="mb-4">Save ticket</button>
  <div class="space-y-3 max-h-80 overflow-y-auto mb-4">
   @foreach($ticket->messages as $m)<div class="rounded-xl p-3" style="background:var(--bg)"><div class="text-sm font-semibold">{{$m->user?->name??'User'}} <span class="muted font-normal">· {{$m->created_at?->format('d M, H:i')}}</span></div><div class="mt-2 whitespace-pre-wrap">{{$m->message}}</div></div>@endforeach
  </div>
  <textarea wire:model="reply" rows="3" placeholder="Reply to customer…"></textarea><button wire:click="sendReply" class="mt-2">Send reply</button>
  <hr class="my-5" style="border-color:var(--line)">
  <h3 class="font-bold mb-2">Internal notes <span class="muted text-xs">(customer cannot see)</span></h3>
  @foreach($notes as $n)<div class="rounded-lg p-2 mb-2 text-sm" style="background:var(--bg)">{{$n->note}} <span class="muted">· {{$n->created_at}}</span></div>@endforeach
  <textarea wire:model="note" rows="2" placeholder="Add private note…"></textarea><button wire:click="addNote" class="mt-2">Add internal note</button>
 @else <div class="muted flex min-h-64 items-center justify-center text-center">Select a ticket from the list to manage it.</div>@endif
 </section>
</div>
</div>
