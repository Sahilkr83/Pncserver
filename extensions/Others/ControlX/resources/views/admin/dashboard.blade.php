@php
    use Paymenter\Extensions\Others\ControlX\Support\Format;
    use Paymenter\Extensions\Others\ControlX\Admin\Pages\ViewVpsPage;

    $list = $this->vpsList();
    $count = fn (string $s) => $list->filter(fn ($v) => $v->connectionState() === $s)->count();

    $rx = 0.0; $tx = 0.0; $offlineNames = [];
    foreach ($list as $v) {
        $lt = $v->latest ?? [];
        $rx += (float) ($lt['rx_bytes'] ?? 0);
        $tx += (float) ($lt['tx_bytes'] ?? 0);
        if ($v->connectionState() === 'offline') { $offlineNames[] = $v->name; }
    }
    $first = explode(' ', trim((string) auth()->user()?->name))[0] ?: 'there';
    $accessMap = $this->accessByVps();
    $canAccess = \Paymenter\Extensions\Others\ControlX\ControlX::can('admin.controlx.access');
    $tone = fn ($p) => $p === null ? '' : ($p > 85 ? 'hi' : ($p > 65 ? 'mid' : ''));
@endphp
<x-filament-panels::page>
    @include('controlx::admin.partials.styles')
    @include('controlx::admin.partials.vf')

    @include('controlx::admin.partials.uptime')
    <div class="vf" @if ($issued) wire:poll.5s @else wire:poll.5s.visible @endif>
        <div class="vf-top">
            <div>
                <h1><b>Greetings,</b> {{ $first }}</h1>
                <div class="sub">ControlX Dashboard</div>
            </div>
        </div>

        @include('controlx::admin.partials.issued')

        <div class="vf-cards">
            <div class="vf-card">
                <h2>Fleet <span class="mail">{{ $list->count() }} server{{ $list->count() === 1 ? '' : 's' }}</span></h2>
                <div class="vf-kv"><span>Registered VPS</span><em>{{ $list->count() }}</em></div>
                <div class="vf-kv"><span>Online</span><em>{{ $count('online') }}</em></div>
                <div class="vf-kv"><span>Offline</span><em>{{ $count('offline') }}</em></div>
                <div class="vf-kv"><span>Waiting for agent</span><em>{{ $count('pending') }}</em></div>
            </div>

            <div class="vf-card">
                <h2>Notifications <span>{{ count($offlineNames) }}</span></h2>
                @if (count($offlineNames) === 0)
                    <div class="vf-notif-empty">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M2 13l4 4 8-9"/><path d="M10 17l1 1 10-12"/></svg>
                        All servers are running normally
                    </div>
                @else
                    @foreach ($offlineNames as $name)
                        <div class="vf-notif-item">{{ $name }} is offline</div>
                    @endforeach
                @endif
            </div>

            <div class="vf-card">
                <h2>Traffic Consumption</h2>
                <div class="vf-traffic">
                    <span></span><span>IN</span><span>OUT</span><span>TOTAL</span>
                    <span>Boot</span>
                    <span class="pill in">{{ Format::bytes($rx) }}</span>
                    <span class="pill out">{{ Format::bytes($tx) }}</span>
                    <span class="pill tot">{{ Format::bytes($rx + $tx) }}</span>
                </div>
                <div class="vf-muted" style="margin-top:1rem">Total since the last boot of your servers.</div>
            </div>
        </div>

        <div class="vf-sec">
            <h3>Servers</h3>
        </div>

        @if ($list->isEmpty())
            <div class="vf-list">
                <div class="vf-empty">
                    <h3>No servers yet</h3>
                    <div>Connect your first VPS in three steps:</div>
                    <div class="vf-steps">
                        <div class="vf-step"><i>1</i><b>Add VPS</b>Click the button at the top right and give the server a name.</div>
                        <div class="vf-step"><i>2</i><b>Paste the command</b>Copy the install command into the terminal of your Ubuntu 22.04 / 24.04 server.</div>
                        <div class="vf-step"><i>3</i><b>Watch it live</b>The server appears here within seconds, with graphs and a restart button.</div>
                    </div>
                </div>
            </div>
        @else
            <div>
                <div class="vf-head"><span>Server</span><span>Status</span><span>Created</span><span></span></div>
                <div class="vf-list">
                    @foreach ($list as $v)
                        @php
                            $state = $v->connectionState();
                            $l = $v->latest ?? [];
                            $stale = $state !== 'online';
                            $cpu = isset($l['cpu_percent']) ? max(0, min(100, (float) $l['cpu_percent'])) : null;
                            $ram = Format::percent($l['ram_used'] ?? null, $l['ram_total'] ?? null);
                            $disk = Format::percent($l['disk_used'] ?? null, $l['disk_total'] ?? null);
                            $url = ViewVpsPage::getUrl(['vps' => $v->id]);
                        @endphp
                        <div class="vf-srv" wire:key="vps-{{ $v->id }}">
                            <div>
                                <a class="vf-name" href="{{ $url }}">{{ $v->name }}</a>
                                <div class="vf-host">{{ $v->hostname ?: 'not connected yet' }}</div>
                            </div>
                            <div class="vf-status"><span class="vf-st-{{ $state }}">{{ $v->stateLabel() }}</span></div>
                            <div class="vf-created">{{ ($v->registered_at ?? $v->created_at)?->timezone(config('app.timezone'))->format('M d, Y g:i A') ?? '-' }}</div>
                            <div><a class="vf-btn" href="{{ $url }}">Manage</a></div>

                            <div class="vf-chips">
                                @if ($v->arch)<span class="arch">{{ $v->arch }}</span>@endif
                                @if ($v->os)<span>{{ $v->os }}</span>@endif
                                @if (isset($l['ram_total']))<span>{{ Format::bytes($l['ram_total'], 0) }} memory</span>@endif
                                @if (isset($l['cpu_cores']))<span>{{ $l['cpu_cores'] }} CPU cores</span>@endif
                                @if (isset($l['disk_total']))<span>{{ Format::bytes($l['disk_total'], 0) }} storage</span>@endif
                                @if ($v->disk_type && $v->disk_type !== 'Unknown')<span>{{ $v->disk_type }}</span>@endif
                                @if ($v->agent_version)<span>Agent v{{ $v->agent_version }}</span>@endif
                            </div>
                            <div class="vf-ip"><span>{{ $v->ip_address ?: '-' }}</span></div>

                            @if ($state === 'pending')
                                <div class="vf-note">Waiting for the agent. Use <b>Install command</b> below and run it on the server.</div>
                            @elseif ($state === 'revoked')
                                <div class="vf-note">Disconnected. Monitoring is stopped for this server. Use <b>Install command</b> to connect it again.</div>
                            @elseif (! $l)
                                <div class="vf-note">Connected. Waiting for the first measurements ...</div>
                            @else
                                <div class="vf-usage {{ $stale ? 'stale' : '' }}">
                                    <div class="vf-meter">
                                        <div class="top"><span>CPU</span><span>{{ $cpu === null ? '-' : round($cpu).'%' }}</span></div>
                                        <div class="bar"><i class="{{ $tone($cpu) }}" style="width:{{ $cpu ?? 0 }}%"></i></div>
                                        <div class="sub">{{ $l['cpu_cores'] ?? '-' }} cores</div>
                                    </div>
                                    <div class="vf-meter">
                                        <div class="top"><span>Memory</span><span>{{ $ram === null ? '-' : round($ram).'%' }}</span></div>
                                        <div class="bar"><i class="{{ $tone($ram) }}" style="width:{{ $ram ?? 0 }}%"></i></div>
                                        <div class="sub">{{ Format::bytes($l['ram_used'] ?? null) }} / {{ Format::bytes($l['ram_total'] ?? null) }}</div>
                                    </div>
                                    <div class="vf-meter">
                                        <div class="top"><span>Disk</span><span>{{ $disk === null ? '-' : round($disk).'%' }}</span></div>
                                        <div class="bar"><i class="{{ $tone($disk) }}" style="width:{{ $disk ?? 0 }}%"></i></div>
                                        <div class="sub">{{ isset($l['disk_total']) ? Format::bytes($l['disk_used']).' / '.Format::bytes($l['disk_total']) : '-' }}</div>
                                    </div>
                                    <div class="vf-net in"><div class="top">&darr; Inbound</div><b>{{ Format::speed($l['rx_bps'] ?? null) }}</b></div>
                                    <div class="vf-net out"><div class="top">&uarr; Outbound</div><b>{{ Format::speed($l['tx_bps'] ?? null) }}</b></div>
                                </div>
                                <div class="vf-foot">
                                    <span>Uptime {!! Format::liveUptime($l, $v->last_heartbeat_at, ! $stale) !!}</span>
                                    <span>Last seen <b>{{ $v->last_heartbeat_at?->diffForHumans() ?? '-' }}</b></span>
                                </div>
                            @endif

                            @if ($canAccess)
                                @php $grantsHere = $accessMap->get($v->id, collect()); @endphp
                                <div class="vf-access">
                                    <span class="lbl">Access</span>
                                    @forelse ($grantsHere as $a)
                                        <span class="vf-user" wire:key="acc-{{ $a->id }}">
                                            <span>{{ $a->user?->name ?? ('#'.$a->user_id) }} <small>{{ $a->user?->email }}</small></span>
                                            <button type="button" title="Remove access" wire:click="removeAccess({{ $a->id }})" wire:confirm="Remove {{ $a->user?->email ?? 'this user' }}'s access to {{ $v->name }}?">&times;</button>
                                        </span>
                                    @empty
                                        <span class="vf-muted">No customer has access. Open <a href="{{ $url }}" style="text-decoration:underline">Manage</a> and use <b>Give access</b>.</span>
                                    @endforelse
                                </div>
                            @endif

                            <div class="vf-actions">
                                {{ ($this->generateCommandAction)(['vps' => $v->id]) }}
                                {{ ($this->renameAction)(['vps' => $v->id]) }}
                                @if ($v->status === 'active') {{ ($this->revokeAction)(['vps' => $v->id]) }} @endif
                                {{ ($this->removeAction)(['vps' => $v->id]) }}
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @php $audit = $this->recentAudit(); @endphp
        @if ($audit->isNotEmpty())
            <div class="vf-sec"><h3>Recent activity</h3></div>
            <div class="vf-list" style="padding:.6rem 1.4rem; overflow-x:auto">
                <table class="vf-table">
                    <thead><tr><th>When</th><th>Event</th><th>VPS</th><th>By</th></tr></thead>
                    <tbody>
                    @foreach ($audit as $a)
                        <tr>
                            <td>{{ $a->created_at?->timezone(config('app.timezone'))->format('d M H:i') }}</td>
                            <td>{{ str_replace(['_', 'credentials revoked'], [' ', 'disconnected'], $a->action) }}</td>
                            <td>{{ $a->vps_name ?? '-' }}</td>
                            <td>{{ $a->user_name ?? 'agent / system' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
