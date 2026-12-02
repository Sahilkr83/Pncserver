<x-filament-panels::page>
    <style>
        .vpd { display: grid; gap: 1.25rem; }
        .vpd * { box-sizing: border-box; }
        .vpd-muted { color: rgba(100, 116, 139, 1); }
        .dark .vpd-muted { color: rgba(148, 163, 184, 1); }
        .vpd-box { border: 1px solid rgba(15, 23, 42, .09); border-radius: .75rem; background: rgba(15, 23, 42, .015); }
        .dark .vpd-box { border-color: rgba(255, 255, 255, .07); background: rgba(255, 255, 255, .025); }
        .vpd-div { border-top: 1px solid rgba(15, 23, 42, .08); }
        .dark .vpd-div { border-top-color: rgba(255, 255, 255, .06); }
        .vpd-btn { display: inline-flex; align-items: center; justify-content: center; gap: .25rem; border: 1px solid rgba(15, 23, 42, .12); border-radius: .5rem; background: transparent; color: inherit; cursor: pointer; font-size: .75rem; padding: .25rem .625rem; text-decoration: none; }
        .vpd-btn:hover { background: rgba(15, 23, 42, .05); }
        .dark .vpd-btn { border-color: rgba(255, 255, 255, .10); }
        .dark .vpd-btn:hover { background: rgba(255, 255, 255, .06); }
        .vpd-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr)); gap: .625rem; }
        .vpd-stat { padding: .75rem .875rem; }
        .vpd-stat b { display: block; font-size: 1.5rem; line-height: 1.2; font-weight: 600; margin-top: .125rem; }
        .vpd-label { font-size: .6875rem; text-transform: uppercase; letter-spacing: .04em; }
        .vpd-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(19rem, 1fr)); gap: .75rem; align-items: start; }
        .vpd-card { padding: .875rem 1rem; }
        .vpd-card h3 { font-size: .8125rem; font-weight: 600; margin: 0 0 .5rem; }
        .vpd-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .375rem 0; font-size: .8125rem; }
        .vpd-row + .vpd-row { border-top: 1px solid rgba(15, 23, 42, .06); }
        .dark .vpd-row + .vpd-row { border-top-color: rgba(255, 255, 255, .05); }
        .vpd-row > :first-child { min-width: 0; overflow-wrap: anywhere; }
        .vpd-badge { display: inline-flex; align-items: center; border-radius: .375rem; padding: .0625rem .4375rem; font-size: .6875rem; font-weight: 500; border: 1px solid transparent; white-space: nowrap; }
        .vpd-b-success { color: #15803d; background: rgba(34, 197, 94, .12); border-color: rgba(34, 197, 94, .25); }
        .vpd-b-warning { color: #b45309; background: rgba(245, 158, 11, .14); border-color: rgba(245, 158, 11, .3); }
        .vpd-b-danger { color: #b91c1c; background: rgba(239, 68, 68, .12); border-color: rgba(239, 68, 68, .28); }
        .vpd-b-info { color: #1d4ed8; background: rgba(59, 130, 246, .12); border-color: rgba(59, 130, 246, .25); }
        .vpd-b-gray { color: #475569; background: rgba(100, 116, 139, .12); border-color: rgba(100, 116, 139, .22); }
        .dark .vpd-b-success { color: #4ade80; }
        .dark .vpd-b-warning { color: #fbbf24; }
        .dark .vpd-b-danger { color: #f87171; }
        .dark .vpd-b-info { color: #60a5fa; }
        .dark .vpd-b-gray { color: #cbd5e1; }
        .vpd-t-danger { color: #dc2626; } .dark .vpd-t-danger { color: #f87171; }
        .vpd-t-warning { color: #d97706; } .dark .vpd-t-warning { color: #fbbf24; }
        .vpd-t-success { color: #16a34a; } .dark .vpd-t-success { color: #4ade80; }
        .vpd-bar { height: .375rem; border-radius: 999px; background: rgba(100, 116, 139, .2); overflow: hidden; }
        .vpd-bar > i { display: block; height: 100%; border-radius: 999px; background: #3b82f6; }
        .vpd-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .vpd-bar-wrap { display: flex; align-items: center; gap: .5rem; }
        .vpd-tools { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; }
        .vpd-search { flex: 1 1 14rem; max-width: 24rem; border: 1px solid rgba(15, 23, 42, .15); border-radius: .5rem; background: transparent; color: inherit; padding: .4375rem .75rem; font-size: .8125rem; }
        .dark .vpd-search { border-color: rgba(255, 255, 255, .12); }
        .vpd-pills { display: flex; flex-wrap: wrap; gap: .375rem; }
        .vpd-pill { border: 1px solid rgba(15, 23, 42, .12); border-radius: 999px; background: transparent; color: inherit; cursor: pointer; font-size: .75rem; padding: .25rem .75rem; }
        .dark .vpd-pill { border-color: rgba(255, 255, 255, .10); }
        .vpd-pill.on { background: rgba(59, 130, 246, .14); border-color: rgba(59, 130, 246, .4); color: #2563eb; }
        .dark .vpd-pill.on { color: #93c5fd; }
        .vpd-cust { overflow: hidden; }
        .vpd-cust-head { display: flex; align-items: center; gap: .75rem; width: 100%; padding: .625rem .875rem; background: none; border: 0; color: inherit; cursor: pointer; text-align: left; }
        .vpd-avatar { flex: none; width: 2.25rem; height: 2.25rem; border-radius: 999px; display: flex; align-items: center; justify-content: center; font-weight: 600; background: rgba(59, 130, 246, .15); color: #2563eb; }
        .dark .vpd-avatar { color: #93c5fd; }
        .vpd-cust-main { flex: 1 1 auto; min-width: 0; }
        .vpd-cust-name { font-weight: 600; font-size: .875rem; overflow-wrap: anywhere; }
        .vpd-cust-tags { display: flex; flex-wrap: wrap; gap: .375rem; margin-top: .25rem; }
        .vpd-chev { flex: none; width: 1.75rem; height: 1.75rem; display: flex; align-items: center; justify-content: center; border: 1px solid rgba(15, 23, 42, .12); border-radius: .5rem; transition: transform .15s; }
        .dark .vpd-chev { border-color: rgba(255, 255, 255, .10); }
        .vpd-vms { padding: 0 .875rem .875rem; display: grid; gap: .625rem; }
        .vpd-vm { padding: .75rem .875rem; background: rgba(15, 23, 42, .02); }
        .dark .vpd-vm { background: rgba(255, 255, 255, .03); }
        .vpd-vm-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .625rem; }
        .vpd-vm-name { font-weight: 600; font-size: .875rem; overflow-wrap: anywhere; }
        .vpd-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(9.5rem, 1fr)); gap: .625rem 1rem; }
        .vpd-grid > div { min-width: 0; }
        .vpd-val { font-size: .8125rem; overflow-wrap: anywhere; margin-top: .125rem; }
        .vpd-copy { background: none; border: 0; padding: 0; color: inherit; cursor: pointer; text-align: left; font-size: .8125rem; }
        .vpd-actions { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .75rem; padding-top: .625rem; }
        .vpd-empty { padding: 1.5rem; text-align: center; font-size: .875rem; }
        .vpd a.vpd-link { color: inherit; text-decoration: underline; text-decoration-color: rgba(100, 116, 139, .5); }
    </style>

    @php
        $money = fn (int|float $mb) => $mb >= 1024 ? rtrim(rtrim(number_format($mb / 1024, 1), '0'), '.') . ' GB' : $mb . ' MB';
        $statusTone = fn (?string $s) => match ($s) {
            'active' => 'success',
            'suspended' => 'warning',
            'orphan' => 'danger',
            'admin' => 'info',
            default => 'gray',
        };
        $expiryTone = fn (?int $d) => $d === null ? 'gray' : ($d < 0 ? 'danger' : ($d <= \Paymenter\Extensions\Servers\VirtPanel\Admin\Pages\Dashboard::SOON_DAYS ? 'warning' : 'success'));
        $expiryText = fn (?int $d) => $d === null ? 'No expiry date' : ($d < 0 ? 'expired ' . abs($d) . ' day' . (abs($d) === 1 ? '' : 's') . ' ago' : ($d === 0 ? 'expires today' : 'in ' . $d . ' day' . ($d === 1 ? '' : 's')));
        $specs = fn (array $v) => collect([
            $v['cores'] > 0 ? $v['cores'] . ' vCPU' : null,
            $v['memory_mb'] > 0 ? $money($v['memory_mb']) . ' RAM' : null,
            $v['disk_gb'] > 0 ? $v['disk_gb'] . ' GB disk' : null,
        ])->filter()->implode(' · ') ?: '—';
    @endphp

    <div class="vpd"
         x-data="{
            copied: null,
            copy(text, key) {
                if (! text) return;
                const done = () => { this.copied = key; setTimeout(() => { if (this.copied === key) this.copied = null }, 1500) };
                const fallback = () => {
                    const el = document.createElement('textarea');
                    el.value = text; el.setAttribute('readonly', ''); el.style.position = 'fixed'; el.style.opacity = '0';
                    document.body.appendChild(el); el.select();
                    try { document.execCommand('copy'); done(); } catch (e) {}
                    document.body.removeChild(el);
                };
                if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done).catch(fallback); } else { fallback(); }
            },
         }">

        @if ($error)
            <div class="vpd-box vpd-card">
                <h3>The dashboard could not load</h3>
                <div class="vpd-muted" style="font-size:.8125rem;">{{ $error }}</div>
            </div>
        @else

            {{-- Numbers --}}
            <div class="vpd-stats">
                @foreach ($stats as $stat)
                    <div class="vpd-box vpd-stat">
                        <div class="vpd-label vpd-muted">{{ $stat['label'] }}</div>
                        <b class="{{ $stat['tone'] === 'danger' ? 'vpd-t-danger' : ($stat['tone'] === 'warning' ? 'vpd-t-warning' : '') }}">{{ $stat['value'] }}</b>
                        <div class="vpd-muted" style="font-size:.6875rem;min-height:1rem;">{{ $stat['hint'] }}</div>
                    </div>
                @endforeach
            </div>

            {{-- Overview cards --}}
            <div class="vpd-cards">
                <div class="vpd-box vpd-card">
                    <h3>Expiring soon</h3>
                    @forelse ($soon as $vm)
                        <div class="vpd-row">
                            <div>
                                <a href="{{ $vm['url'] }}" class="vpd-link" style="font-weight:500;">{{ $vm['hostname'] }}</a>
                                <div class="vpd-muted" style="font-size:.6875rem;">{{ $vm['user_name'] ?: $vm['user_email'] }} · {{ $vm['plan'] ?: ($vm['product'] ?: '—') }}</div>
                            </div>
                            <div style="text-align:right;flex:none;">
                                <span class="vpd-badge vpd-b-{{ $expiryTone($vm['days']) }}">{{ $expiryText($vm['days']) }}</span>
                                <div class="vpd-muted" style="font-size:.6875rem;margin-top:.125rem;">{{ $vm['expires_text'] }}</div>
                            </div>
                        </div>
                    @empty
                        <div class="vpd-muted" style="font-size:.8125rem;">Nothing expires in the next 30 days.</div>
                    @endforelse
                </div>

                <div class="vpd-box vpd-card">
                    <h3>Clusters &amp; nodes</h3>
                    @forelse ($clusters as $cluster)
                        <div class="vpd-row" style="align-items:flex-start;">
                            <div>
                                <span style="font-weight:500;">{{ $cluster['name'] }}</span>
                                @unless ($cluster['active'])<span class="vpd-badge vpd-b-gray">inactive</span>@endunless
                                <div class="vpd-muted" style="font-size:.6875rem;">
                                    @foreach ($cluster['nodes'] as $node){{ $node['name'] }} ({{ $node['vms'] }}){{ ! $loop->last ? ' · ' : '' }}@endforeach
                                </div>
                            </div>
                            <div style="text-align:right;flex:none;">
                                <div>{{ $cluster['vms'] }} VM{{ $cluster['vms'] === 1 ? '' : 's' }}</div>
                                <div class="vpd-muted" style="font-size:.6875rem;">{{ $cluster['cores'] }} vCPU · {{ $money($cluster['memory_mb']) }} · {{ $cluster['disk_gb'] }} GB</div>
                            </div>
                        </div>
                    @empty
                        <div class="vpd-muted" style="font-size:.8125rem;">No clusters yet.</div>
                    @endforelse
                </div>

                <div class="vpd-box vpd-card">
                    <h3>IP addresses</h3>
                    @if ($ips)
                        <div class="vpd-bar-wrap">
                            <div class="vpd-bar" style="flex:1;"><i style="width: {{ $ips['percent'] }}%;"></i></div>
                            <span class="vpd-muted" style="font-size:.75rem;">{{ $ips['percent'] }}% used</span>
                        </div>
                        <div class="vpd-grid" style="margin-top:.625rem;grid-template-columns:repeat(auto-fit,minmax(5rem,1fr));">
                            <div><div class="vpd-label vpd-muted">Total</div><div class="vpd-val">{{ $ips['total'] }}</div></div>
                            <div><div class="vpd-label vpd-muted">Used</div><div class="vpd-val">{{ $ips['used'] }}</div></div>
                            <div><div class="vpd-label vpd-muted">Free</div><div class="vpd-val vpd-t-success">{{ $ips['free'] }}</div></div>
                            <div><div class="vpd-label vpd-muted">Reserved</div><div class="vpd-val">{{ $ips['reserved'] }}</div></div>
                        </div>
                        <div style="margin-top:.75rem;"><a class="vpd-btn" href="{{ $ips['url'] }}">Open IP Storage</a></div>
                    @else
                        <div class="vpd-muted" style="font-size:.8125rem;">IP numbers are not available.</div>
                    @endif
                </div>

                <div class="vpd-box vpd-card">
                    <h3>Top traffic this cycle</h3>
                    @forelse ($topTraffic as $vm)
                        <div class="vpd-row">
                            <div>
                                <a href="{{ $vm['url'] }}" class="vpd-link" style="font-weight:500;">{{ $vm['hostname'] }}</a>
                                <div class="vpd-muted" style="font-size:.6875rem;">{{ $vm['user_name'] ?: '—' }}</div>
                            </div>
                            <div style="text-align:right;flex:none;">
                                {{ $vm['traffic_used'] }} <span class="vpd-muted">/ {{ $vm['traffic_limit'] }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="vpd-muted" style="font-size:.8125rem;">No traffic measured yet.</div>
                    @endforelse
                </div>

                <div class="vpd-box vpd-card">
                    <h3>Recent tasks</h3>
                    @forelse ($tasks as $task)
                        <div class="vpd-row">
                            <div>
                                <span style="font-weight:500;">{{ $task['type'] }}</span>
                                <span class="vpd-muted">· {{ $task['server'] ?? '—' }}</span>
                            </div>
                            <div style="text-align:right;flex:none;">
                                <span class="vpd-badge vpd-b-{{ in_array($task['status'], ['ok', 'completed', 'success', 'done'], true) ? 'success' : (in_array($task['status'], ['failed', 'error'], true) ? 'danger' : 'gray') }}">{{ $task['status'] }}</span>
                                <div class="vpd-muted" style="font-size:.6875rem;margin-top:.125rem;">{{ $task['when'] }}</div>
                            </div>
                        </div>
                    @empty
                        <div class="vpd-muted" style="font-size:.8125rem;">No tasks yet.</div>
                    @endforelse
                </div>
            </div>

            {{-- Customers --}}
            <div style="display:grid;gap:.75rem;">
                <div class="vpd-tools">
                    <div style="font-size:1rem;font-weight:600;">Customers <span class="vpd-muted" style="font-size:.8125rem;font-weight:400;">({{ $totalCustomers }})</span></div>
                    <input type="search" class="vpd-search" wire:model.live.debounce.400ms="search" placeholder="Search name, email, VM, IP, plan, VMID…">
                </div>

                <div class="vpd-pills">
                    @foreach (['all' => 'All', 'active' => 'Active', 'suspended' => 'Suspended', 'soon' => 'Expiring soon', 'expired' => 'Expired'] as $key => $label)
                        <button type="button" wire:click="setFilter('{{ $key }}')" class="vpd-pill {{ $filter === $key ? 'on' : '' }}">{{ $label }} ({{ $filters[$key] ?? 0 }})</button>
                    @endforeach
                </div>

                @forelse ($customers as $customer)
                    <div class="vpd-box vpd-cust" x-data="{ open: false }" wire:key="vpd-cust-{{ $customer['id'] }}">
                        <button type="button" class="vpd-cust-head" x-on:click="open = ! open">
                            <span class="vpd-avatar">{{ $customer['initial'] }}</span>
                            <span class="vpd-cust-main">
                                <span class="vpd-cust-name">{{ $customer['name'] }}</span>
                                @if ($customer['email'])<span class="vpd-muted" style="display:block;font-size:.75rem;overflow-wrap:anywhere;">{{ $customer['email'] }}</span>@endif
                                <span class="vpd-cust-tags">
                                    <span class="vpd-badge vpd-b-info">{{ $customer['count'] }} VM{{ $customer['count'] === 1 ? '' : 's' }}</span>
                                    @if ($customer['active'] > 0)<span class="vpd-badge vpd-b-success">{{ $customer['active'] }} active</span>@endif
                                    @if ($customer['suspended'] > 0)<span class="vpd-badge vpd-b-warning">{{ $customer['suspended'] }} suspended</span>@endif
                                    @if ($customer['soonest_days'] !== null)
                                        <span class="vpd-badge vpd-b-{{ $expiryTone($customer['soonest_days']) }}">next expiry {{ $customer['soonest_text'] }}</span>
                                    @endif
                                    @if ($customer['cores'] > 0 || $customer['memory_mb'] > 0)
                                        <span class="vpd-badge vpd-b-gray">{{ $customer['cores'] }} vCPU · {{ $money($customer['memory_mb']) }} · {{ $customer['disk_gb'] }} GB</span>
                                    @endif
                                </span>
                            </span>
                            <span class="vpd-chev" x-bind:style="open ? 'transform: rotate(180deg)' : ''">
                                <x-filament::icon icon="heroicon-m-chevron-down" class="size-5" />
                            </span>
                        </button>

                        <div x-show="open" x-cloak class="vpd-vms vpd-div" style="padding-top:.75rem;">
                            @if ($customer['url'])
                                <div><a class="vpd-btn" href="{{ $customer['url'] }}">Open customer</a></div>
                            @endif

                            @foreach ($customer['vms'] as $vm)
                                <div class="vpd-box vpd-vm">
                                    <div class="vpd-vm-head">
                                        <span class="vpd-vm-name">{{ $vm['hostname'] }}</span>
                                        <span style="display:flex;flex-wrap:wrap;gap:.375rem;">
                                            <span class="vpd-badge vpd-b-{{ $statusTone($vm['status']) }}">{{ ucfirst((string) $vm['status']) }}</span>
                                            @if ($vm['ddos'])<span class="vpd-badge vpd-b-danger">DDoS: {{ $vm['ddos'] }}</span>@endif
                                            @if ($vm['traffic_state'] && $vm['traffic_state'] !== 'ok')<span class="vpd-badge vpd-b-warning">Traffic: {{ $vm['traffic_state'] }}</span>@endif
                                        </span>
                                    </div>

                                    <div class="vpd-grid">
                                        <div>
                                            <div class="vpd-label vpd-muted">Plan</div>
                                            <div class="vpd-val">{{ $vm['plan'] ?: '—' }}</div>
                                        </div>
                                        <div>
                                            <div class="vpd-label vpd-muted">Product</div>
                                            <div class="vpd-val">{{ $vm['product'] ?: '—' }}</div>
                                        </div>
                                        <div>
                                            <div class="vpd-label vpd-muted">Expires</div>
                                            <div class="vpd-val">
                                                {{ $vm['expires_text'] ?: '—' }}
                                                @if ($vm['days'] !== null)<div class="vpd-t-{{ $expiryTone($vm['days']) }}" style="font-size:.6875rem;">{{ $expiryText($vm['days']) }}</div>@endif
                                            </div>
                                        </div>
                                        <div>
                                            <div class="vpd-label vpd-muted">Price</div>
                                            <div class="vpd-val">{{ $vm['price'] ?: '—' }}</div>
                                        </div>
                                        <div>
                                            <div class="vpd-label vpd-muted">IP address</div>
                                            <div class="vpd-val">
                                                @forelse ($vm['ips'] as $address)
                                                    <button type="button" class="vpd-copy vpd-mono" style="display:block;" x-on:click="copy('{{ $address }}', 'ip-{{ $vm['id'] }}-{{ $loop->index }}')" title="Click to copy">
                                                        {{ $address }}
                                                        <span x-show="copied === 'ip-{{ $vm['id'] }}-{{ $loop->index }}'" x-cloak class="vpd-t-success" style="font-size:.6875rem;">Copied</span>
                                                    </button>
                                                @empty
                                                    —
                                                @endforelse
                                            </div>
                                        </div>
                                        <div>
                                            <div class="vpd-label vpd-muted">Location</div>
                                            <div class="vpd-val">{{ $vm['cluster'] ?: '—' }}@if ($vm['node']) · {{ $vm['node'] }}@endif<div class="vpd-muted" style="font-size:.6875rem;">VMID {{ $vm['vmid'] }}</div></div>
                                        </div>
                                        <div>
                                            <div class="vpd-label vpd-muted">Resources</div>
                                            <div class="vpd-val">{{ $specs($vm) }}</div>
                                        </div>
                                        <div>
                                            <div class="vpd-label vpd-muted">Traffic</div>
                                            <div class="vpd-val">
                                                {{ $vm['traffic_used'] }} <span class="vpd-muted">/ {{ $vm['traffic_limit'] }}</span>
                                                @if ($vm['traffic_percent'] !== null)
                                                    <div class="vpd-bar" style="margin-top:.25rem;"><i style="width: {{ $vm['traffic_percent'] }}%;"></i></div>
                                                @endif
                                            </div>
                                        </div>
                                        <div>
                                            <div class="vpd-label vpd-muted">Service</div>
                                            <div class="vpd-val">
                                                @if ($vm['service_id']) #{{ $vm['service_id'] }}@if ($vm['service_status']) <span class="vpd-muted">· {{ $vm['service_status'] }}</span>@endif @else — @endif
                                                @if ($vm['provisioned'])<div class="vpd-muted" style="font-size:.6875rem;">since {{ $vm['provisioned'] }}</div>@endif
                                            </div>
                                        </div>
                                    </div>

                                    <div class="vpd-div vpd-actions">
                                        <a class="vpd-btn" href="{{ $vm['url'] }}">Open VM</a>
                                        @if ($canUpdate && $vm['service_id'])
                                            <button type="button" class="vpd-btn" wire:click="mountAction('editService', { id: {{ $vm['service_id'] }} })">Edit expiry &amp; price</button>
                                        @endif
                                        @if ($vm['service_url'])<a class="vpd-btn" href="{{ $vm['service_url'] }}">Open service</a>@endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <div class="vpd-box vpd-empty vpd-muted">No customers match.</div>
                @endforelse

                @if ($moreCustomers)
                    <div style="text-align:center;"><button type="button" class="vpd-btn" wire:click="loadMore" style="padding:.4375rem 1rem;">Show more customers</button></div>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>
