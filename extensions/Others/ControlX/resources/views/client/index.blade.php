<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard</title>
@include('controlx::admin.partials.styles')
@php
    use Paymenter\Extensions\Others\ControlX\Support\Format;
    $first = explode(' ', trim((string) $user->name))[0] ?: 'there';
    $total = $rx + $tx;
@endphp
<style>
[hidden] { display:none !important; }
body { margin:0; background:#070c14; color:#e6edf6; font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; }
.cxp { max-width:1180px; margin:0 auto; padding:2rem 1.2rem 3rem; gap:1.4rem; }
.cxp a { color:inherit; text-decoration:none; }
.dash-top { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; flex-wrap:wrap; }
.dash-top h1 { margin:0; font-size:1.9rem; font-weight:300; letter-spacing:-.01em; } .dash-top h1 b { font-weight:800; }
.dash-top .sub { margin-top:.2rem; font-size:.95rem; }
.dash-links { display:flex; gap:1.4rem; font-weight:700; font-size:.9rem; padding-top:.6rem; }
.dash-links a:hover { color:#60a5fa; }
.dash-cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(300px,1fr)); gap:1.1rem; }
.dash-card { background:#0b121c; border:1px solid #131c2a; border-radius:.9rem; padding:1.3rem 1.4rem; min-height:12.5rem; }
.dash-card h2 { margin:0 0 1rem; font-size:1.15rem; font-weight:800; display:flex; justify-content:space-between; align-items:center; }
.dash-card h2 span { font-size:.85rem; font-weight:700; background:#0b3b46; color:#5eead4; border-radius:.4rem; padding:.3rem .6rem; }
.kv { display:flex; justify-content:space-between; align-items:center; gap:.8rem; padding:.45rem 0; font-size:.85rem; }
.kv em { font-style:normal; background:#1a2331; color:#cbd5e1; font-size:.68rem; font-weight:800; padding:.38rem .7rem; border-radius:.4rem; letter-spacing:.03em; text-transform:uppercase; max-width:60%; word-break:break-all; text-align:right; }
.dash-card .mail { color:#3b82f6; font-size:.82rem; font-weight:500; }
.notif-empty { text-align:center; color:#cbd5e1; font-size:.85rem; padding-top:.6rem; }
.notif-empty svg { width:3.4rem; height:3.4rem; color:#145a68; display:block; margin:0 auto .7rem; }
.notif-item { font-size:.82rem; padding:.45rem 0; border-bottom:1px solid #131c2a; color:#fca5a5; }
.traffic { display:grid; grid-template-columns:auto 1fr 1fr 1fr; gap:.55rem .5rem; align-items:center; font-size:.62rem; color:#cbd5e1; text-align:center; font-weight:700; letter-spacing:.04em; }
.traffic .pill { border-radius:.35rem; padding:.55rem .4rem; font-size:.74rem; font-weight:800; }
.traffic .in { background:#0c2d57; color:#3b9cff; } .traffic .out { background:#3b2410; color:#fb923c; } .traffic .tot { background:#161d29; color:#fff; }
.sec-head { display:flex; justify-content:space-between; align-items:center; gap:1rem; margin-top:.4rem; }
.sec-head h3 { margin:0; font-size:1rem; font-weight:800; }
.btn-blue { display:inline-flex; align-items:center; justify-content:center; background:#0f56a8; color:#fff !important; font-weight:800; font-size:.88rem; padding:.85rem 1.5rem; border-radius:.5rem; border:1px solid #1c74d9; }
.btn-blue:hover { background:#1263c0; }
.srv-head { display:grid; grid-template-columns:1fr 9rem 11rem 8.5rem; gap:1rem; padding:0 1.6rem; font-size:.62rem; font-weight:800; letter-spacing:.06em; color:#9aa7b8; text-transform:uppercase; }
.srv-list { background:#0b121c; border:1px solid #131c2a; border-radius:.9rem; overflow:hidden; }
.srv { display:grid; grid-template-columns:1fr 9rem 11rem 8.5rem; gap:1rem; align-items:center; padding:1.5rem 1.6rem 1.1rem; border-bottom:1px solid #111a27; }
.srv:last-child { border-bottom:0; }
.srv-name { font-size:1.2rem; font-weight:800; }
.srv-status span { display:inline-block; font-size:.66rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; padding:.55rem 1.6rem; border-radius:.35rem; }
.st-online { background:#062a2d; color:#14b8a6; } .st-offline { background:#3b0d12; color:#f87171; }
.st-pending { background:#3a2606; color:#fbbf24; } .st-revoked { background:#232b38; color:#cbd5e1; }
.srv-created { font-size:.88rem; font-weight:500; }
.srv-chips { grid-column:1 / 4; display:flex; flex-wrap:wrap; gap:.55rem; margin-top:.2rem; }
.srv-chips span { background:#141c28; color:#cbd5e1; font-size:.64rem; font-weight:700; letter-spacing:.03em; text-transform:uppercase; padding:.5rem .75rem; border-radius:.3rem; }
.srv-chips span.arch { border:1px solid #c2610c; color:#fb923c; background:#1a1410; }
.srv-ip { display:flex; justify-content:flex-end; align-items:center; gap:.7rem; }
.srv-ip span { background:#141c28; color:#cbd5e1; font-size:.7rem; font-weight:700; padding:.5rem .75rem; border-radius:.3rem; }
.empty { padding:3rem 1rem; text-align:center; color:#9aa7b8; }
@media (max-width:860px){ .srv-head{display:none;} .srv{grid-template-columns:1fr 1fr;} .srv-chips{grid-column:1 / 3;} .srv-ip{justify-content:flex-start; grid-column:1 / 3;} }
</style>
</head>
<body>
<div class="cx cxp">
    <div class="dash-top">
        <div>
            <h1><b>Greetings,</b> {{ $first }}</h1>
            <div class="sub">Dashboard</div>
        </div>
        <div class="dash-links">
            <a href="{{ url('/') }}">Back to site</a>
            <a href="{{ url('/account') }}">Account</a>
        </div>
    </div>

    <div class="dash-cards">
        <div class="dash-card">
            <h2>Account <span class="mail" style="background:none;color:#3b82f6;font-weight:500;padding:0">{{ $user->email }}</span></h2>
            <div class="kv"><span>Servers</span><em>{{ $grants->count() }}</em></div>
            <div class="kv"><span>Online</span><em>{{ $grants->filter(fn ($g) => $g->vps->connectionState() === 'online')->count() }}</em></div>
            <div class="kv"><span>Timezone</span><em>{{ config('app.timezone') }}</em></div>
        </div>

        <div class="dash-card">
            <h2>Notifications <span>{{ count($offline) }}</span></h2>
            @if (count($offline) === 0)
                <div class="notif-empty">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M2 13l4 4 8-9"/><path d="M10 17l1 1 10-12"/></svg>
                    All servers are running normally
                </div>
            @else
                @foreach ($offline as $name)
                    <div class="notif-item">{{ $name }} is offline</div>
                @endforeach
            @endif
        </div>

        <div class="dash-card">
            <h2>Traffic Consumption</h2>
            <div class="traffic">
                <span></span><span>IN</span><span>OUT</span><span>TOTAL</span>
                <span>Boot</span>
                <span class="pill in">{{ Format::bytes($rx) }}</span>
                <span class="pill out">{{ Format::bytes($tx) }}</span>
                <span class="pill tot">{{ Format::bytes($total) }}</span>
            </div>
            <div class="cx-muted" style="margin-top:1rem">Total since the last boot of your servers.</div>
        </div>
    </div>

    <div class="sec-head">
        <h3>Your servers</h3>
        <span class="btn-blue" style="pointer-events:none">All Servers</span>
    </div>

    @if ($grants->isEmpty())
        <div class="srv-list"><div class="empty">No server has been shared with your account yet.</div></div>
    @else
        <div>
            <div class="srv-head"><span>Server</span><span>Status</span><span>Created</span><span></span></div>
            <div class="srv-list" style="margin-top:.7rem">
                @foreach ($grants as $g)
                    @php $v = $g->vps; $l = $v->latest ?? []; $state = $v->connectionState(); @endphp
                    <div class="srv">
                        <div class="srv-name">{{ $v->name }}</div>
                        <div class="srv-status"><span class="st-{{ $state }}">{{ $v->stateLabel() }}</span></div>
                        <div class="srv-created">{{ ($v->registered_at ?? $v->created_at)?->timezone(config('app.timezone'))->format('M d, Y g:i A') ?? '-' }}</div>
                        <div><a class="btn-blue" style="width:100%" href="{{ route('controlx.my.show', ['vps' => $v->id]) }}">Manage</a></div>
                        <div class="srv-chips">
                            @if ($v->arch)<span class="arch">{{ $v->arch }}</span>@endif
                            @if ($v->os)<span>{{ $v->os }}</span>@endif
                            @if (isset($l['ram_total']))<span>{{ Format::bytes($l['ram_total'], 0) }} memory</span>@endif
                            @if (isset($l['cpu_cores']))<span>{{ $l['cpu_cores'] }} CPU cores</span>@endif
                            @if (isset($l['disk_total']))<span>{{ Format::bytes($l['disk_total'], 0) }} storage</span>@endif
                            @if ($v->disk_type && $v->disk_type !== 'Unknown')<span>{{ $v->disk_type }}</span>@endif
                        </div>
                        <div class="srv-ip"><span>{{ $v->ip_address ?: '-' }}</span></div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
</body>
</html>
