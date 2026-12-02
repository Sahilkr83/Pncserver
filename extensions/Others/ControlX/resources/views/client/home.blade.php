@if ($grants->isNotEmpty())
@php
    $fmt = \Paymenter\Extensions\Others\ControlX\Support\Format::class;
    $tone = fn ($p) => $p === null ? '' : ($p > 85 ? 'hi' : ($p > 65 ? 'mid' : ''));
@endphp
<style>
.cxh { max-width:1180px; margin:0 auto; padding:1.5rem 1rem 2rem; color:#e6edf6; font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; }
.cxh * { box-sizing:border-box; }
.cxh a { text-decoration:none; color:inherit; }
.cxh-box { background:#0b121c; border:1px solid #131c2a; border-radius:.9rem; padding:1.3rem 1.4rem; }
.cxh-top { display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.cxh-top h2 { margin:0; font-size:1.25rem; font-weight:800; color:#e6edf6; }
.cxh-top p { margin:.15rem 0 0; color:#9aa7b8; font-size:.85rem; }
.cxh-btn { display:inline-flex; align-items:center; justify-content:center; background:#0f56a8; color:#fff !important; font-weight:800; font-size:.85rem; padding:.7rem 1.3rem; border-radius:.5rem; border:1px solid #1c74d9; }
.cxh-btn:hover { background:#1263c0; }
.cxh-srv { display:grid; grid-template-columns:1fr auto auto; gap:.8rem 1.2rem; align-items:center; padding:1.2rem 0; border-bottom:1px solid #111a27; }
.cxh-srv:first-child { padding-top:0; } .cxh-srv:last-child { border-bottom:0; padding-bottom:0; }
.cxh-name { font-size:1.1rem; font-weight:800; color:#e6edf6; } .cxh-name:hover { color:#60a5fa; }
.cxh-pill { display:inline-block; font-size:.66rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; padding:.5rem 1.3rem; border-radius:.35rem; }
.cxh-online { background:#062a2d; color:#14b8a6; } .cxh-offline { background:#3b0d12; color:#f87171; }
.cxh-pending { background:#3a2606; color:#fbbf24; } .cxh-revoked { background:#232b38; color:#cbd5e1; }
.cxh-chips { grid-column:1 / -1; display:flex; flex-wrap:wrap; gap:.5rem; }
.cxh-chips span { background:#141c28; color:#cbd5e1; font-size:.64rem; font-weight:700; letter-spacing:.03em; text-transform:uppercase; padding:.45rem .7rem; border-radius:.3rem; }
.cxh-chips span.arch { border:1px solid #c2610c; color:#fb923c; background:#1a1410; }
.cxh-use { grid-column:1 / -1; display:grid; grid-template-columns:repeat(3,1fr); gap:1.1rem; }
.cxh-use.stale { opacity:.5; }
.cxh-m .t { display:flex; justify-content:space-between; font-size:.7rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:#cbd5e1; margin-bottom:.35rem; }
.cxh-m .b { height:.4rem; border-radius:999px; background:#060b13; overflow:hidden; }
.cxh-m .b i { display:block; height:100%; min-width:.4rem; border-radius:999px; background:linear-gradient(90deg,#0f56a8,#1c74d9); }
.cxh-m .b i.mid { background:linear-gradient(90deg,#b45309,#f59e0b); } .cxh-m .b i.hi { background:linear-gradient(90deg,#b91c1c,#ef4444); }
@media (max-width:700px){ .cxh-srv{grid-template-columns:1fr 1fr;} .cxh-use{grid-template-columns:1fr;} }
</style>
<section class="cxh">
    <div class="cxh-top">
        <div>
            <h2>Your servers</h2>
            <p>{{ $grants->count() }} server{{ $grants->count() === 1 ? '' : 's' }} shared with your account</p>
        </div>
        <a class="cxh-btn" href="{{ route('controlx.my.index') }}">Open dashboard</a>
    </div>
    <div class="cxh-box">
        @foreach ($grants as $g)
            @php
                $v = $g->vps; $l = $v->latest ?? []; $state = $v->connectionState();
                $stale = $state !== 'online';
                $cpu = isset($l['cpu_percent']) ? max(0, min(100, (float) $l['cpu_percent'])) : null;
                $ram = $fmt::percent($l['ram_used'] ?? null, $l['ram_total'] ?? null);
                $disk = $fmt::percent($l['disk_used'] ?? null, $l['disk_total'] ?? null);
            @endphp
            <div class="cxh-srv">
                <a class="cxh-name" href="{{ route('controlx.my.show', ['vps' => $v->id]) }}">{{ $v->name }}</a>
                <span class="cxh-pill cxh-{{ $state }}">{{ $v->stateLabel() }}</span>
                <a class="cxh-btn" href="{{ route('controlx.my.show', ['vps' => $v->id]) }}">Manage</a>
                <div class="cxh-chips">
                    @if ($v->arch)<span class="arch">{{ $v->arch }}</span>@endif
                    @if ($v->os)<span>{{ $v->os }}</span>@endif
                    @if (isset($l['ram_total']))<span>{{ $fmt::bytes($l['ram_total'], 0) }} memory</span>@endif
                    @if (isset($l['cpu_cores']))<span>{{ $l['cpu_cores'] }} CPU cores</span>@endif
                    @if (isset($l['disk_total']))<span>{{ $fmt::bytes($l['disk_total'], 0) }} storage</span>@endif
                    @if ($v->ip_address)<span>{{ $v->ip_address }}</span>@endif
                </div>
                @if ($l)
                    <div class="cxh-use {{ $stale ? 'stale' : '' }}">
                        <div class="cxh-m"><div class="t"><span>CPU</span><span>{{ $cpu === null ? '-' : round($cpu).'%' }}</span></div><div class="b"><i class="{{ $tone($cpu) }}" style="width:{{ $cpu ?? 0 }}%"></i></div></div>
                        <div class="cxh-m"><div class="t"><span>Memory</span><span>{{ $ram === null ? '-' : round($ram).'%' }}</span></div><div class="b"><i class="{{ $tone($ram) }}" style="width:{{ $ram ?? 0 }}%"></i></div></div>
                        <div class="cxh-m"><div class="t"><span>Disk</span><span>{{ $disk === null ? '-' : round($disk).'%' }}</span></div><div class="b"><i class="{{ $tone($disk) }}" style="width:{{ $disk ?? 0 }}%"></i></div></div>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</section>
@endif
