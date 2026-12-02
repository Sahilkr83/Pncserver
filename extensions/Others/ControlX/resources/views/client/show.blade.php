<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $vps->name }}</title>
@include('controlx::admin.partials.styles')
<style>
body { margin:0; background:#070c14; color:#e6edf6; font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; }
.cxp { max-width:1100px; margin:0 auto; padding:1.2rem; }
.cxp a { color:inherit; }
.cx-nav { display:flex; gap:.6rem; flex-wrap:wrap; }
[hidden] { display:none !important; }
dialog { background:#0e1521; color:#e6edf6; border:1px solid #1b2638; border-radius:1rem; padding:1.2rem; width:min(92vw,420px); }
dialog::backdrop { background:rgba(0,0,0,.6); }
dialog label { display:block; font-size:.75rem; color:#8a97a8; margin:.7rem 0 .25rem; }
dialog input { width:100%; background:#060b13; border:1px solid #1b2638; color:#e6edf6; border-radius:.6rem; padding:.55rem .7rem; font-size:.9rem; }
.cx-msg { font-size:.82rem; margin-top:.6rem; } .cx-msg.err { color:#f87171; } .cx-msg.ok { color:#4ade80; }
.cx-btn.danger { background:#7f1d1d; border-color:#7f1d1d; color:#fff; } .cx-btn:disabled { opacity:.5; cursor:not-allowed; }
</style>
</head>
<body>
@php
    $cfg = [
        'state' => route('controlx.my.state', ['vps' => $vps->id]),
        'restart' => route('controlx.my.restart', ['vps' => $vps->id]),
        'password' => route('controlx.my.password', ['vps' => $vps->id]),
        'rename' => route('controlx.my.rename', ['vps' => $vps->id]),
        'disconnect' => route('controlx.my.disconnect', ['vps' => $vps->id]),
        'connect' => route('controlx.my.connect', ['vps' => $vps->id]),
        'series' => route('controlx.admin.series', ['vps' => $vps->id]),
        'lib' => route('controlx.admin.chartjs'),
    ];
@endphp
<div class="cx cxp" id="app">
    <div class="cx-nav">
        <a class="cx-btn" href="{{ url('/') }}">&larr; Back to site</a>
        <a class="cx-btn" href="{{ route('controlx.my.index') }}">Dashboard</a>
    </div>

    <div class="cx-card cx-top">
        <div>
            <div class="cx-name" style="font-size:1.4rem" id="f-name">{{ $vps->name }}</div>
        </div>
        <div style="display:flex; align-items:center; gap:1.4rem; flex-wrap:wrap">
            <div class="cx-ipbox"><span>IP address</span><b id="f-ip">{{ $vps->ip_address ?: '-' }}</b></div>
            <span class="cx-badge cx-pending" id="f-badge">...</span>
        </div>
    </div>

    <div class="cx-layout">
        <div class="cx-card">
            <div class="cx-title">Server details</div>
            <div class="cx-rows">
                <div class="cx-row"><span>IP address</span><b id="d-ip">-</b></div>
                <div class="cx-row"><span>Operating system</span><b id="d-os">-</b></div>
                <div class="cx-row"><span>Architecture</span><b id="d-arch">-</b></div>
                <div class="cx-row"><span>CPU cores</span><b id="d-cores">-</b></div>
                <div class="cx-row"><span>Disk type</span><b id="d-disk">-</b></div>
                <div class="cx-row"><span>Uptime</span><b id="d-uptime">-</b></div>
            </div>
        </div>
        <div class="cx-main">
            <div class="cx-three">
                @foreach (['ram' => 'Memory', 'cpu' => 'CPU', 'disk' => 'Disk'] as $k => $label)
                    <div class="cx-card cx-res" id="r-{{ $k }}">
                        <div class="cx-res-head"><b>{{ $label }}</b><b data-pct>-</b></div>
                        <div class="cx-bar"><i data-bar style="width:0%"></i></div>
                        <div class="cx-res-sub"><span data-left></span><span data-right></span></div>
                    </div>
                @endforeach
            </div>
            <div class="cx-card cx-res" id="r-net">
                <div class="cx-res-head"><b>Network</b><span class="cx-muted">since boot &middot; speeds are live</span></div>
                <div class="cx-netwrap">
                    <div class="cx-donut">
                        <svg viewBox="0 0 36 36">
                            <circle cx="18" cy="18" r="15.9155" stroke="#060b13"></circle>
                            <circle id="n-in" cx="18" cy="18" r="15.9155" stroke="#1c74d9" stroke-dasharray="0 100"></circle>
                            <circle id="n-out" cx="18" cy="18" r="15.9155" stroke="#f59e0b" stroke-dasharray="0 100"></circle>
                        </svg>
                        <div class="val"><div><span style="color:#60a5fa" id="n-ip">0</span> / <span style="color:#f59e0b" id="n-op">0</span><br>%</div></div>
                    </div>
                    <div class="cx-legend">
                        <div style="--dot:#1c74d9"><span>Inbound</span><b id="n-rx">-</b></div>
                        <div style="--dot:#f59e0b"><span>Outbound</span><b id="n-tx">-</b></div>
                        <div style="--dot:#64748b"><span>Total</span><b id="n-tot">-</b></div>
                    </div>
                    <div class="cx-legend">
                        <div style="--dot:#1c74d9"><span>Inbound speed</span><b id="n-rxs">-</b></div>
                        <div style="--dot:#f59e0b"><span>Outbound speed</span><b id="n-txs">-</b></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="cx-card" id="actions" hidden>
        <div class="cx-title">Actions</div>
        <div style="display:flex; gap:.6rem; flex-wrap:wrap">
            <button type="button" class="cx-btn danger" id="btn-restart" hidden>Restart VPS</button>
            <button type="button" class="cx-btn" id="btn-pw" hidden>Change password</button>
            <button type="button" class="cx-btn" id="btn-rename" hidden>Rename</button>
            <button type="button" class="cx-btn" id="btn-disconnect" hidden>Disconnect</button>
            <button type="button" class="cx-btn primary" id="btn-connect" hidden>Connect</button>
        </div>
        <div class="cx-msg" id="cmd-status"></div>
    </div>

    <div class="cx-card">
        <div class="cx-head" style="margin-bottom:.9rem; align-items:center">
            <div class="cx-title" style="margin:0">Live graphs</div>
            <div class="cx-muted">Last 10 minutes, updated every 5 seconds</div>
        </div>
        <div class="cx-charts">
            <div class="cx-chart-card"><div class="cx-title">CPU usage</div><div class="cx-chart-box"><canvas id="c-cpu"></canvas></div></div>
            <div class="cx-chart-card"><div class="cx-title">RAM usage</div><div class="cx-chart-box"><canvas id="c-ram"></canvas></div></div>
            <div class="cx-chart-card"><div class="cx-title">Inbound traffic</div><div class="cx-chart-box"><canvas id="c-rx"></canvas></div></div>
            <div class="cx-chart-card"><div class="cx-title">Outbound traffic</div><div class="cx-chart-box"><canvas id="c-tx"></canvas></div></div>
        </div>
    </div>
</div>

<dialog id="cn">
    <div class="cx-title">Connect this server</div>
    <div class="cx-muted">Run this command as root on the server. It works once and expires <span id="cn-exp"></span>.</div>
    <pre id="cn-cmd" style="white-space:pre-wrap; word-break:break-all; font-size:.76rem; margin:.8rem 0; padding:.8rem; border-radius:.7rem; background:#060b13; user-select:all"></pre>
    <div style="display:flex; gap:.6rem; justify-content:flex-end"><button type="button" class="cx-btn" id="cn-copy">Copy</button><button type="button" class="cx-btn primary" id="cn-close">Close</button></div>
</dialog>

<dialog id="pw">
    <div class="cx-title">Change server password</div>
    <div class="cx-muted">Sets a new password for one login user on your server.</div>
    <label for="pw-user">Server user</label><input id="pw-user" value="root" autocomplete="off" spellcheck="false">
    <label for="pw-1">New password (at least 8 characters)</label><input id="pw-1" type="password" autocomplete="new-password">
    <label for="pw-2">Repeat the new password</label><input id="pw-2" type="password" autocomplete="new-password">
    <div class="cx-msg" id="pw-msg"></div>
    <div style="display:flex; gap:.6rem; justify-content:flex-end; margin-top:1rem">
        <button type="button" class="cx-btn" id="pw-cancel">Cancel</button>
        <button type="button" class="cx-btn primary" id="pw-save">Change password</button>
    </div>
</dialog>

<script>
(function () {
    const CFG = @json($cfg);
    const $ = (id) => document.getElementById(id);
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    const bytes = (b) => { if (b === null || b === undefined) return '-'; const u = ['B','KB','MB','GB','TB','PB']; let i = 0; while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; } return (i === 0 ? Math.round(b) : b.toFixed(1)) + ' ' + u[i]; };
    const speed = (bps) => { if (bps === null || bps === undefined) return '-'; let b = bps * 8; const u = ['bit/s','Kbit/s','Mbit/s','Gbit/s']; let i = 0; while (b >= 1000 && i < u.length - 1) { b /= 1000; i++; } return (i === 0 ? Math.round(b) : b.toFixed(2)) + ' ' + u[i]; };
    const dur = (t) => { t = Math.max(0, Math.floor(t)); const d = Math.floor(t / 86400), h = Math.floor(t % 86400 / 3600), m = Math.floor(t % 3600 / 60), s = t % 60; return d > 0 ? d+'d '+h+'h '+m+'m '+s+'s' : h > 0 ? h+'h '+m+'m '+s+'s' : m+'m '+s+'s'; };
    let uptimeBase = null, fetchedAt = 0, perms = {};

    function setRes(key, pct, left, right, stale) {
        const el = $('r-' + key);
        el.classList.toggle('stale', stale);
        el.querySelector('[data-pct]').textContent = pct === null ? '-' : pct.toFixed(1) + '%';
        const bar = el.querySelector('[data-bar]');
        bar.style.width = (pct === null ? 0 : Math.max(0, Math.min(100, pct))) + '%';
        bar.className = pct !== null && pct > 85 ? 'hi' : (pct !== null && pct > 65 ? 'mid' : '');
        el.querySelector('[data-left]').textContent = left || '';
        el.querySelector('[data-right]').textContent = right || '';
    }

    function render(s) {
        const stale = s.state !== 'online';
        $('f-name').textContent = s.name; $('f-ip').textContent = s.ip || '-'; $('d-ip').textContent = s.ip || '-';
        const badge = $('f-badge'); badge.textContent = s.label; badge.className = 'cx-badge cx-' + s.state;
        $('d-os').textContent = s.os || '-'; $('d-arch').textContent = s.arch || '-';
        $('d-cores').textContent = s.cores ?? '-'; $('d-disk').textContent = s.disk_type || 'Unknown';
        uptimeBase = s.uptime; fetchedAt = performance.now();
        const free = (t, u) => t === null ? '' : bytes(Math.max(0, t - (u || 0))) + ' free';
        setRes('ram', s.ram, s.ram_total === null ? '' : bytes(s.ram_used) + ' of ' + bytes(s.ram_total) + ' used', free(s.ram_total, s.ram_used), stale);
        setRes('cpu', s.cpu, '', (s.cores ?? '-') + ' cores', stale);
        setRes('disk', s.disk, s.disk_total === null ? '-' : bytes(s.disk_used) + ' of ' + bytes(s.disk_total) + ' used', free(s.disk_total, s.disk_used), stale);
        const rx = s.rx_bytes || 0, tx = s.tx_bytes || 0, tot = rx + tx;
        const ip = tot > 0 ? Math.round(rx / tot * 1000) / 10 : 0, op = tot > 0 ? Math.round((100 - ip) * 10) / 10 : 0;
        $('n-in').setAttribute('stroke-dasharray', ip + ' 100'); $('n-out').setAttribute('stroke-dasharray', op + ' 100'); $('n-out').setAttribute('stroke-dashoffset', '-' + ip);
        $('n-ip').textContent = Math.round(ip); $('n-op').textContent = Math.round(op);
        $('n-rx').textContent = bytes(s.rx_bytes); $('n-tx').textContent = bytes(s.tx_bytes); $('n-tot').textContent = bytes(tot);
        $('n-rxs').textContent = speed(s.rx_bps); $('n-txs').textContent = speed(s.tx_bps);
        $('r-net').classList.toggle('stale', stale);

        perms = s.perms || {};
        const active = s.status === 'active';
        $('btn-restart').hidden = !perms.restart; $('btn-pw').hidden = !perms.password; $('btn-rename').hidden = !perms.rename;
        $('btn-disconnect').hidden = !(perms.disconnect && active); $('btn-connect').hidden = !(perms.connect && !active);
        $('actions').hidden = !(perms.restart || perms.password || perms.rename || (perms.disconnect && active) || (perms.connect && !active));
        const busy = s.command && s.command.active;
        $('btn-restart').disabled = $('btn-pw').disabled = !!busy || s.state === 'revoked' || s.state === 'pending';
        const st = $('cmd-status');
        if (s.command) { st.className = 'cx-msg ' + (s.command.status === 'success' ? 'ok' : (s.command.status === 'failed' || s.command.status === 'timed_out' ? 'err' : '')); st.textContent = s.command.type + ': ' + s.command.label + (s.command.result ? ' - ' + s.command.result : (busy ? ' - waiting for the server ...' : '')); }
        else { st.textContent = ''; }
    }

    setInterval(() => { $('d-uptime').textContent = uptimeBase === null ? '-' : dur(uptimeBase + (performance.now() - fetchedAt) / 1000); }, 1000);

    async function poll() {
        if (document.hidden) return;
        try { const r = await fetch(CFG.state, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }); if (r.ok) render(await r.json()); } catch (e) {}
    }
    poll(); setInterval(poll, 5000);

    async function post(url, body) {
        const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body || {}) });
        let j = {}; try { j = await r.json(); } catch (e) {}
        if (!r.ok) throw new Error(j.error || (j.errors && Object.values(j.errors)[0][0]) || j.message || ('Request failed (' + r.status + ')'));
        return j;
    }
    $('btn-restart').addEventListener('click', async () => {
        if (!confirm('Restart this VPS? All running services will be interrupted for a short time.')) return;
        try { await post(CFG.restart); } catch (e) { alert(e.message); }
        poll();
    });
    $('btn-rename').addEventListener('click', async () => {
        const name = prompt('New name for this server:', $('f-name').textContent);
        if (!name || !name.trim()) return;
        try { await post(CFG.rename, { name: name.trim() }); } catch (e) { alert(e.message); }
        poll();
    });
    $('btn-disconnect').addEventListener('click', async () => {
        if (!confirm('Disconnect this server? Monitoring stops and restart requests no longer reach it. The server itself keeps running. You can connect it again later.')) return;
        try { await post(CFG.disconnect); } catch (e) { alert(e.message); }
        poll();
    });
    const cn = $('cn');
    $('btn-connect').addEventListener('click', async () => {
        try {
            const r = await post(CFG.connect);
            $('cn-cmd').textContent = r.command.trim(); $('cn-exp').textContent = r.expires_at ? 'on ' + r.expires_at : 'soon';
            cn.showModal();
        } catch (e) { alert(e.message); }
    });
    $('cn-close').addEventListener('click', () => { $('cn-cmd').textContent = ''; cn.close(); poll(); });
    $('cn-copy').addEventListener('click', () => { navigator.clipboard && navigator.clipboard.writeText($('cn-cmd').textContent); });
    const dlg = $('pw');
    $('btn-pw').addEventListener('click', () => { $('pw-msg').textContent = ''; $('pw-1').value = $('pw-2').value = ''; dlg.showModal(); });
    $('pw-cancel').addEventListener('click', () => dlg.close());
    $('pw-save').addEventListener('click', async () => {
        const m = $('pw-msg'); m.className = 'cx-msg';
        if ($('pw-1').value !== $('pw-2').value) { m.className = 'cx-msg err'; m.textContent = 'The two passwords do not match.'; return; }
        try {
            await post(CFG.password, { username: $('pw-user').value.trim(), password: $('pw-1').value, password_confirmation: $('pw-2').value });
            $('pw-1').value = $('pw-2').value = ''; dlg.close(); poll();
        } catch (e) { m.className = 'cx-msg err'; m.textContent = e.message; }
    });

    // ---- live graphs (plain JS, no framework) ----
    const COLORS = { cpu: '#3b9cff', ram: '#a78bfa', rx: '#22c55e', tx: '#f59e0b' };
    const charts = {};
    function draw(d) {
        const labels = d.labels.map(t => new Date(t * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }));
        const defs = { cpu: [d.cpu, 'CPU', true], ram: [d.ram, 'RAM', true], rx: [d.rx, 'Inbound', false], tx: [d.tx, 'Outbound', false] };
        for (const k of Object.keys(defs)) {
            const [data, name, pct] = defs[k];
            const ds = { label: name, data, borderColor: COLORS[k], backgroundColor: COLORS[k] + '26', fill: true, tension: .35, pointRadius: 0, pointHoverRadius: 3, borderWidth: 2, spanGaps: false };
            if (charts[k]) { charts[k].data.labels = labels; charts[k].data.datasets[0] = ds; charts[k].update('none'); continue; }
            charts[k] = new window.Chart($('c-' + k), { type: 'line', data: { labels, datasets: [ds] }, options: {
                responsive: true, maintainAspectRatio: false, animation: false, interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => c.parsed.y === null ? 'no data' : name + ': ' + (pct ? c.parsed.y.toFixed(1) + ' %' : speed(c.parsed.y)) } } },
                scales: { x: { ticks: { color: '#8a97a8', maxTicksLimit: 6, maxRotation: 0 }, grid: { color: '#1b2638' } },
                          y: Object.assign({ beginAtZero: true, grid: { color: '#1b2638' }, ticks: { color: '#8a97a8', callback: v => pct ? v + '%' : speed(v) } }, pct ? { min: 0, max: 100 } : { min: 0 }) } } });
        }
    }
    async function loadSeries() {
        if (document.hidden || !window.Chart) return;
        try { const r = await fetch(CFG.series + '?range=live', { headers: { Accept: 'application/json' }, credentials: 'same-origin' }); if (r.ok) draw(await r.json()); } catch (e) {}
    }
    const s = document.createElement('script'); s.src = CFG.lib;
    s.onload = () => { loadSeries(); setInterval(loadSeries, 5000); };
    document.head.appendChild(s);
})();
</script>
</body>
</html>
