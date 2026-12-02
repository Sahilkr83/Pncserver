@php
    use Paymenter\Extensions\Others\ControlX\Support\Format;
    use Paymenter\Extensions\Others\ControlX\Admin\Pages\ControlXDashboardPage;

    $v = $this->record();
    $state = $v->connectionState();
    $l = $v->latest ?? [];
    $stale = $state !== 'online';
    $cpu = $l['cpu_percent'] ?? null;
    $ram = Format::percent($l['ram_used'] ?? null, $l['ram_total'] ?? null);
    $disk = Format::percent($l['disk_used'] ?? null, $l['disk_total'] ?? null);
    $history = $this->commandHistory();
    $audit = $this->auditLog();
@endphp
<x-filament-panels::page>
    @include('controlx::admin.partials.styles')

    <div class="cx">
        <div><a class="cx-btn" href="{{ ControlXDashboardPage::getUrl() }}">&larr; All servers</a></div>

        @include('controlx::admin.partials.issued')
        @include('controlx::admin.partials.uptime')

        <div wire:poll.5s.visible class="cx" style="gap:1rem">
            <div class="cx-card cx-top s-{{ $state }}">
                <div>
                    <div class="cx-name" style="font-size:1.4rem">{{ $v->name }}</div>
                    <div class="cx-muted" style="margin-top:.2rem">{{ $v->hostname ?: 'not connected yet' }}</div>
                </div>
                <div style="display:flex; align-items:center; gap:1.4rem; flex-wrap:wrap">
                    <div class="cx-ipbox"><span>IP address</span><b>{{ $v->ip_address ?: '-' }}</b></div>
                    <span class="cx-badge cx-{{ $state }}">{{ $v->stateLabel() }}</span>
                </div>
            </div>
            @if ($state === 'pending')
                <div class="cx-wait">Waiting for the agent. Use <b>Install command</b> (top right) and run it on the server.</div>
            @elseif ($state === 'revoked')
                <div class="cx-wait">Disconnected. Monitoring is stopped. Use <b>Install command</b> to connect this server again.</div>
            @endif

            @if ($v->status === 'active')
                @php
                    $rxT = (float) ($l['rx_bytes'] ?? 0);
                    $txT = (float) ($l['tx_bytes'] ?? 0);
                    $totT = $rxT + $txT;
                    $inPct = $totT > 0 ? round($rxT / $totT * 100, 1) : 0;
                    $outPct = $totT > 0 ? round(100 - $inPct, 1) : 0;
                    $ramFree = isset($l['ram_total']) ? Format::bytes(max(0, $l['ram_total'] - ($l['ram_used'] ?? 0))).' free' : '';
                    $diskFree = isset($l['disk_total']) ? Format::bytes(max(0, $l['disk_total'] - ($l['disk_used'] ?? 0))).' free' : '';
                @endphp
                <div class="cx-layout">
                    <div class="cx-card">
                        <div class="cx-title">Server details</div>
                        <div class="cx-rows">
                            <div class="cx-row"><span>IP address</span><b>{{ $v->ip_address ?: '-' }}</b></div>
                            <div class="cx-row"><span>Operating system</span><b>{{ $v->os ?: '-' }}</b></div>
                            <div class="cx-row"><span>Architecture</span><b>{{ $v->arch ?: '-' }}</b></div>
                            <div class="cx-row"><span>CPU cores</span><b>{{ $l['cpu_cores'] ?? '-' }}</b></div>
                            <div class="cx-row"><span>Disk type</span><b>{{ $v->disk_type ?: 'Unknown' }}</b></div>
                            <div class="cx-row"><span>Uptime</span><b>{!! Format::liveUptime($l, $v->last_heartbeat_at, ! $stale) !!}</b></div>
                        </div>
                    </div>
                    <div class="cx-main">
                        @if ($l)
                            <div class="cx-three">
                                @include('controlx::admin.partials.bar', ['label' => 'Memory', 'pct' => $ram, 'left' => Format::bytes($l['ram_used'] ?? null).' of '.Format::bytes($l['ram_total'] ?? null).' used', 'right' => $ramFree, 'stale' => $stale])
                                @include('controlx::admin.partials.bar', ['label' => 'CPU', 'pct' => $cpu, 'left' => '', 'right' => ($l['cpu_cores'] ?? '-').' cores', 'stale' => $stale])
                                @include('controlx::admin.partials.bar', ['label' => 'Disk', 'pct' => $disk, 'left' => isset($l['disk_total']) ? Format::bytes($l['disk_used']).' of '.Format::bytes($l['disk_total']).' used' : '-', 'right' => $diskFree, 'stale' => $stale])
                            </div>
                            <div class="cx-card cx-res {{ $stale ? 'stale' : '' }}">
                                <div class="cx-res-head"><b>Network</b><span class="cx-muted">since boot &middot; speeds are live</span></div>
                                <div class="cx-netwrap">
                                    <div class="cx-donut">
                                        <svg viewBox="0 0 36 36">
                                            <circle cx="18" cy="18" r="15.9155" stroke="#060b13"></circle>
                                            <circle cx="18" cy="18" r="15.9155" stroke="#1c74d9" stroke-dasharray="{{ $inPct }} 100"></circle>
                                            <circle cx="18" cy="18" r="15.9155" stroke="#f59e0b" stroke-dasharray="{{ $outPct }} 100" stroke-dashoffset="-{{ $inPct }}"></circle>
                                        </svg>
                                        <div class="val"><div><span style="color:#60a5fa">{{ round($inPct) }}</span> / <span style="color:#f59e0b">{{ round($outPct) }}</span><br>%</div></div>
                                    </div>
                                    <div class="cx-legend">
                                        <div style="--dot:#1c74d9"><span>Inbound</span><b>{{ Format::bytes($l['rx_bytes'] ?? null) }}</b></div>
                                        <div style="--dot:#f59e0b"><span>Outbound</span><b>{{ Format::bytes($l['tx_bytes'] ?? null) }}</b></div>
                                        <div style="--dot:#64748b"><span>Total</span><b>{{ Format::bytes($totT) }}</b></div>
                                    </div>
                                    <div class="cx-legend">
                                        <div style="--dot:#1c74d9"><span>Inbound speed</span><b>{{ Format::speed($l['rx_bps'] ?? null) }}</b></div>
                                        <div style="--dot:#f59e0b"><span>Outbound speed</span><b>{{ Format::speed($l['tx_bps'] ?? null) }}</b></div>
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="cx-card"><div class="cx-wait">Connected. Waiting for the first measurements ...</div></div>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        {{-- Graphs: real stored samples, loaded as JSON; wire:ignore keeps Livewire from redrawing them. --}}
        <div class="cx-card" wire:ignore
             x-data="cxCharts(@js(['url' => route('controlx.admin.series', ['vps' => $v->id]), 'lib' => route('controlx.admin.chartjs')]))"
             x-init="start()">
            <div class="cx-head" style="margin-bottom:.9rem; align-items:center">
                <div class="cx-title" style="margin:0">History</div>
                <div class="cx-seg">
                    <button type="button" :class="{ on: range === 'live' }" x-on:click="setRange('live')">Live</button>
                    <button type="button" :class="{ on: range === '1h' }" x-on:click="setRange('1h')">1 hour</button>
                    <button type="button" :class="{ on: range === '24h' }" x-on:click="setRange('24h')">24 hours</button>
                    <button type="button" :class="{ on: range === '7d' }" x-on:click="setRange('7d')">7 days</button>
                </div>
            </div>
            <div x-show="error" x-cloak class="cx-muted" style="color:#dc2626" x-text="error"></div>
            <div class="cx-charts">
                <div class="cx-chart-card"><div class="cx-title">CPU usage</div><div class="cx-chart-box"><canvas x-ref="cpu"></canvas></div></div>
                <div class="cx-chart-card"><div class="cx-title">RAM usage</div><div class="cx-chart-box"><canvas x-ref="ram"></canvas></div></div>
                <div class="cx-chart-card"><div class="cx-title">Inbound traffic</div><div class="cx-chart-box"><canvas x-ref="rx"></canvas></div></div>
                <div class="cx-chart-card"><div class="cx-title">Outbound traffic</div><div class="cx-chart-box"><canvas x-ref="tx"></canvas></div></div>
            </div>
            <div class="cx-muted" style="margin-top:.5rem">Live shows the last 10 minutes and updates every 5 seconds. Gaps in a line mean no data was received (for example while the VPS was offline or rebooting).</div>
        </div>

        <div class="cx-card" wire:poll.5s.visible>
            <div class="cx-title">Command history</div>
            @if ($history->isEmpty())
                <div class="cx-muted">Nothing requested yet.</div>
            @else
                <div class="cx-scroll">
                    <table class="cx-table">
                        <thead><tr><th>Requested</th><th>Type</th><th>By</th><th>Status</th><th>Completed</th><th>Details</th></tr></thead>
                        <tbody>
                        @foreach ($history as $c)
                            <tr wire:key="cmd-{{ $c->id }}">
                                <td>{{ $c->created_at->timezone(config('app.timezone'))->format('d M Y H:i:s') }}</td>
                                <td>{{ $c->typeLabel() }}</td>
                                <td>{{ $c->requested_by_name ?? '-' }}</td>
                                <td><span class="cx-badge cx-{{ $c->status }}">{{ $c->statusLabel() }}</span></td>
                                <td>{{ $c->completed_at?->timezone(config('app.timezone'))->format('d M H:i:s') ?? '-' }}</td>
                                <td>{{ $c->result ?? ($c->isActive() ? 'Waiting for the VPS ...' : '-') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if (\Paymenter\Extensions\Others\ControlX\ControlX::can('admin.controlx.access'))
            @php $grants = $this->accessList(); @endphp
            <div class="cx-card">
                <div class="cx-title">User access</div>
                @if ($grants->isEmpty())
                    <div class="cx-muted">No user has access yet. Use <b>Give access</b> (top right). The user opens <b>/controlx/my</b> after logging in.</div>
                @else
                    <div class="cx-scroll">
                        <table class="cx-table">
                            <thead><tr><th>User</th><th>Permissions</th><th>Since</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($grants as $a)
                                <tr wire:key="acc-{{ $a->id }}">
                                    <td>{{ $a->user?->name ?? ('#'.$a->user_id) }}<div class="cx-muted">{{ $a->user?->email }}</div></td>
                                    <td>
                                        <span class="cx-tag">View</span>
                                        @foreach (['can_restart' => 'Restart', 'can_password' => 'Password', 'can_rename' => 'Rename', 'can_disconnect' => 'Disconnect', 'can_connect' => 'Connect'] as $col => $lbl)
                                            @if ($a->{$col})<span class="cx-tag">{{ $lbl }}</span>@endif
                                        @endforeach
                                    </td>
                                    <td>{{ $a->created_at?->timezone(config('app.timezone'))->format('d M Y') }}</td>
                                    <td><button type="button" class="cx-btn" wire:click="revokeAccess({{ $a->id }})" wire:confirm="Remove this user's access to the VPS?">Remove</button></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif

        <div class="cx-card">
            <div class="cx-title">Audit log</div>
            @if ($audit->isEmpty())
                <div class="cx-muted">Nothing recorded yet.</div>
            @else
                <div class="cx-scroll">
                    <table class="cx-table">
                        <thead><tr><th>When</th><th>Event</th><th>By</th><th>IP</th></tr></thead>
                        <tbody>
                        @foreach ($audit as $a)
                            <tr>
                                <td>{{ $a->created_at?->timezone(config('app.timezone'))->format('d M Y H:i:s') }}</td>
                                <td>{{ str_replace(['_', 'credentials revoked'], [' ', 'disconnected'], $a->action) }}</td>
                                <td>{{ $a->user_name ?? 'agent / system' }}</td>
                                <td>{{ $a->ip ?? '-' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <x-filament-actions::modals />

    <script>
        (function () {
            function factory(cfg) {
                const COLORS = { cpu: '#3b9cff', ram: '#a78bfa', rx: '#22c55e', tx: '#f59e0b' };
                const fmtSpeed = (bytesPerSec) => {
                    if (bytesPerSec === null || bytesPerSec === undefined) return '-';
                    let bits = bytesPerSec * 8, units = ['bit/s', 'Kbit/s', 'Mbit/s', 'Gbit/s'], i = 0;
                    while (bits >= 1000 && i < units.length - 1) { bits /= 1000; i++; }
                    return (i === 0 ? Math.round(bits) : bits.toFixed(2)) + ' ' + units[i];
                };
                const loadLib = () => {
                    if (window.Chart) return Promise.resolve();
                    if (!window.__cxChartLib) {
                        window.__cxChartLib = new Promise((resolve, reject) => {
                            const s = document.createElement('script');
                            s.src = cfg.lib; s.onload = resolve; s.onerror = () => reject(new Error('Could not load the chart library'));
                            document.head.appendChild(s);
                        });
                    }
                    return window.__cxChartLib;
                };
                const charts = {}; // plain object: Alpine must not wrap Chart.js instances in a Proxy (that caused the 'fullSize' error)
                return {
                    range: 'live', timer: null, error: null, busy: false,
                    async start() {
                        try { await loadLib(); await this.load(); }
                        catch (e) { this.error = e.message; }
                        this.schedule();
                    },
                    schedule() {
                        // Live refreshes every 5 s, 1 hour every 10 s, longer ranges every 30 s; paused while the tab is hidden.
                        const every = this.range === 'live' ? 5000 : (this.range === '1h' ? 10000 : 30000);
                        this.timer = setTimeout(async () => {
                            if (!document.hidden) { try { await this.load(); } catch (e) {} }
                            this.schedule();
                        }, every);
                    },
                    setRange(r) { this.range = r; this.load().catch(e => this.error = e.message); clearTimeout(this.timer); this.schedule(); },
                    async load() {
                        if (this.busy) return;
                        this.busy = true;
                        try { await this.fetchAndDraw(); } finally { this.busy = false; }
                    },
                    async fetchAndDraw() {
                        const res = await fetch(cfg.url + '?range=' + this.range, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                        if (!res.ok) throw new Error('Could not load graph data (HTTP ' + res.status + ')');
                        this.error = null;
                        this.draw(await res.json());
                    },
                    draw(d) {
                        const text = '#8a97a8', grid = '#1b2638';
                        const labels = d.labels.map(t => {
                            const dt = new Date(t * 1000);
                            if (d.range === 'live') return dt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                            return d.range === '7d'
                                ? dt.toLocaleString([], { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
                                : dt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                        });
                        const cfgs = {
                            cpu: { data: d.cpu, name: 'CPU', y: { min: 0, max: 100, ticks: { callback: v => v + '%' } }, tip: v => v.toFixed(1) + ' %' },
                            ram: { data: d.ram, name: 'RAM', y: { min: 0, max: 100, ticks: { callback: v => v + '%' } }, tip: v => v.toFixed(1) + ' %' },
                            rx: { data: d.rx, name: 'Inbound', y: { min: 0, ticks: { callback: v => fmtSpeed(v) } }, tip: fmtSpeed },
                            tx: { data: d.tx, name: 'Outbound', y: { min: 0, ticks: { callback: v => fmtSpeed(v) } }, tip: fmtSpeed },
                        };
                        for (const key of Object.keys(cfgs)) {
                            const c = cfgs[key];
                            const dataset = {
                                label: c.name, data: c.data, borderColor: COLORS[key], backgroundColor: COLORS[key] + '26',
                                fill: true, tension: 0.35, pointRadius: 0, pointHoverRadius: 3, borderWidth: 2, spanGaps: false,
                            };
                            if (charts[key]) {
                                const ch = charts[key];
                                ch.data.labels = labels; ch.data.datasets[0] = dataset; ch.update('none');
                                continue;
                            }
                            charts[key] = new window.Chart(this.$refs[key], {
                                type: 'line',
                                data: { labels, datasets: [dataset] },
                                options: {
                                    responsive: true, maintainAspectRatio: false, animation: false,
                                    interaction: { mode: 'index', intersect: false },
                                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: ctx => ctx.parsed.y === null ? 'no data' : c.name + ': ' + c.tip(ctx.parsed.y) } } },
                                    scales: {
                                        x: { ticks: { color: text, maxTicksLimit: 8, maxRotation: 0 }, grid: { color: grid } },
                                        y: Object.assign({ beginAtZero: true, grid: { color: grid } }, c.y, { ticks: Object.assign({ color: text }, c.y.ticks) }),
                                    },
                                },
                            });
                        }
                    },
                    destroy() { clearTimeout(this.timer); Object.values(charts).forEach(c => c.destroy()); },
                };
            }
            const register = () => window.Alpine.data('cxCharts', factory);
            if (window.Alpine && window.Alpine.data) { register(); } else { document.addEventListener('alpine:init', register); }
        })();
    </script>
</x-filament-panels::page>
